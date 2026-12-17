#!/usr/bin/env node
/**
 * Browser smoke test of the base of ST Pro: logs in with a real Chrome
 * (headless) and goes through the screens of the Security module (users,
 * roles, activity) and the own settings, in light and dark mode.
 *
 *   npm run test:browser
 *
 * It fails (exit code 1) on any uncaught page error, console error, HTTP
 * response >= 400 of a page or Inertia request, failed request, or a
 * translation key shown as text (for example "users.index.title").
 *
 * It reads, except in the Clientes steps (they create clients with a unique
 * timestamp suffix and deactivate them at the end) and in three steps that change a setting and put it back as it
 * was: the business name (Configuración > Negocio), the Agenda module (off and
 * on again) and the theme of the user (each theme, then the original one).
 * The login and logout leave their entries in the "auth" activity log.
 *
 * Environment variables:
 * - BROWSER_BASE_URL   default http://st-pro.test
 * - BROWSER_USER       default qa@local.test (local test user, role
 *                      Administrador, created by BrowserTestUserSeeder)
 * - BROWSER_PASSWORD   required: the BROWSER_TEST_USER_PASSWORD the seeder used
 * - CHROME_PATH        default C:/Program Files/Google/Chrome/Application/chrome.exe
 *                      (Windows), /usr/bin/google-chrome (Linux)
 * - BROWSER_HEADLESS   "false" to watch the browser
 * - BROWSER_TIMEOUT    milliseconds per wait, default 15000
 * - BROWSER_SCREENSHOTS folder for screenshots of failed steps,
 *                      default storage/logs/browser-smoke
 */
import { existsSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const BASE_URL = (process.env.BROWSER_BASE_URL || 'http://st-pro.test').replace(/\/+$/, '');
const USER = process.env.BROWSER_USER || 'qa@local.test';
const PASSWORD = process.env.BROWSER_PASSWORD || '';
const CHROME_PATH = process.env.CHROME_PATH || defaultChromePath();
const HEADLESS = process.env.BROWSER_HEADLESS !== 'false';
const TIMEOUT = Number(process.env.BROWSER_TIMEOUT || 15000);
const SCREENSHOTS = process.env.BROWSER_SCREENSHOTS || join('storage', 'logs', 'browser-smoke');

function defaultChromePath() {
    if (process.platform === 'win32') {
        return 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    }

    if (process.platform === 'darwin') {
        return '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
    }

    return '/usr/bin/google-chrome';
}

/** @type {{ name: string, ok: boolean, ms: number, error?: string }[]} */
const steps = [];
/** @type {{ step: string, kind: string, detail: string }[]} */
const problems = [];
let currentStep = 'inicio';

function problem(kind, detail) {
    problems.push({ step: currentStep, kind, detail });
}

if (PASSWORD === '') {
    console.error('Falta BROWSER_PASSWORD (la contraseña de BROWSER_TEST_USER_PASSWORD con la que corrió BrowserTestUserSeeder).');
    process.exit(2);
}

if (!existsSync(CHROME_PATH)) {
    console.error(`No se encontró Chrome en "${CHROME_PATH}". Definí CHROME_PATH con la ruta del navegador.`);
    process.exit(2);
}

const browser = await puppeteer.launch({
    executablePath: CHROME_PATH,
    headless: HEADLESS,
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--window-size=1366,900'],
    defaultViewport: { width: 1366, height: 900 },
});

const page = await browser.newPage();
page.setDefaultTimeout(TIMEOUT);

const baseOrigin = new URL(BASE_URL).origin;

page.on('pageerror', (error) => problem('error de JavaScript', error.message));

page.on('console', (message) => {
    if (message.type() === 'error') {
        const location = message.location()?.url ? ` (${message.location().url})` : '';
        problem('error de consola', `${message.text()}${location}`);
    }
});

page.on('response', (response) => {
    const status = response.status();
    const request = response.request();
    const url = response.url();
    const isApp = url.startsWith(baseOrigin);
    const isPageOrXhr = ['document', 'xhr', 'fetch'].includes(request.resourceType());

    if (status >= 500 || (isApp && isPageOrXhr && status >= 400)) {
        problem(`HTTP ${status}`, `${request.method()} ${url}`);
    }
});

page.on('requestfailed', (request) => {
    problem('pedido fallido', `${request.method()} ${request.url()}: ${request.failure()?.errorText ?? 'sin detalle'}`);
});

async function step(name, fn) {
    currentStep = name;
    const started = Date.now();

    try {
        await fn();
        steps.push({ name, ok: true, ms: Date.now() - started });
    } catch (error) {
        steps.push({ name, ok: false, ms: Date.now() - started, error: error instanceof Error ? error.message : String(error) });

        try {
            mkdirSync(SCREENSHOTS, { recursive: true });
            await page.screenshot({ path: join(SCREENSHOTS, `${name.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}.png`), fullPage: true });
        } catch {
            // The screenshot is only a help.
        }
    }
}

/** Waits until Inertia finished rendering a page whose component matches. */
async function waitForComponent(component) {
    // Inertia keeps the current page in the history state once it mounted.
    await page.waitForFunction(
        (expected) => {
            const current = window.history.state?.page?.component;

            return document.querySelector('#app')?.childElementCount > 0 && current === expected;
        },
        {},
        component,
    );
}

/** Text of the page that looks like a raw translation key ("users.index.title"). */
async function assertNoRawKeys() {
    const raw = await page.evaluate(() => {
        const text = document.body.innerText;
        const matches = text.match(
            /\b(?:ui|clients|users|roles|activity|permissions|auth|invitations|passwords|validation|settings|business|modules)\.[a-z_]+(?:\.[a-z_]+)*\b/g,
        );

        return matches ?? [];
    });

    if (raw.length > 0) {
        throw new Error(`Claves de traducción sin texto: ${[...new Set(raw)].join(', ')}`);
    }
}

async function visit(path, component) {
    await page.goto(`${BASE_URL}${path}`, { waitUntil: 'networkidle0' });
    await waitForComponent(component);
    await assertNoRawKeys();
}

async function clickLink(href) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }).catch(() => undefined), page.click(`a[href$="${href}"]`)]);
}

await step('login', async () => {
    await visit('/login', 'auth/Login');
    await page.type('#email', USER);
    await page.type('#password', PASSWORD);
    await page.click('button[type="submit"]');

    // Inertia posts the form with XHR and swaps the page: Dashboard on success,
    // the login again with a validation message otherwise.
    await page.waitForFunction(
        () =>
            window.history.state?.page?.component === 'Dashboard' ||
            [...document.querySelectorAll('[id$="-error"]')].some((element) => (element.textContent ?? '').trim() !== ''),
    );

    if (!page.url().endsWith('/dashboard')) {
        const message = await page.evaluate(() =>
            [...document.querySelectorAll('[id$="-error"]')]
                .map((element) => (element.textContent ?? '').trim())
                .filter((text) => text !== '')
                .join(' '),
        );
        throw new Error(
            `No se pudo ingresar como ${USER}: ${message || page.url()}. Definí BROWSER_USER y BROWSER_PASSWORD (BrowserTestUserSeeder).`,
        );
    }

    await assertNoRawKeys();
});

if (!steps.at(-1)?.ok) {
    await browser.close();
    console.log(`FAIL login\n     ${steps.at(-1)?.error}`);
    process.exit(1);
}

await step('menú lateral: Inicio, Clientes y Administración', async () => {
    const items = await page.$$eval('nav a', (links) => links.map((link) => link.getAttribute('href')));

    for (const href of ['/dashboard', '/clients', '/users', '/roles', '/activity']) {
        if (!items.some((item) => item?.endsWith(href))) {
            throw new Error(`Falta el ítem ${href} en el menú`);
        }
    }

    await clickLink('/users');
    await waitForComponent('users/Index');
});

await step('usuarios: listado, búsqueda y formulario nuevo', async () => {
    await visit('/users', 'users/Index');
    await visit(`/users?search=${encodeURIComponent(USER)}`, 'users/Index');
    await visit('/users/create', 'users/Create');

    if ((await page.$('#is_technician')) === null) {
        throw new Error('El formulario no tiene el campo "Puede ser asignado como técnico"');
    }
});

await step('roles: listado y formulario nuevo', async () => {
    await visit('/roles', 'roles/Index');
    await visit('/roles/create', 'roles/Create');
});

await step('actividad: listado y filtro de registro', async () => {
    await visit('/activity', 'activity/Index');
    await visit('/activity?log=auth', 'activity/Index');
});

await step('configuración propia: perfil, contraseña y apariencia', async () => {
    await visit('/settings/profile', 'settings/Profile');
    await visit('/settings/password', 'settings/Password');
    await visit('/settings/appearance', 'settings/Appearance');
});

/** Text of the header of the sidebar (logo and business name). */
const sidebarHeaderText = () => page.$eval('[data-sidebar="header"]', (element) => element.innerText);

async function saveBusinessName(name) {
    // Empty the field for real (a triple click does not always select all of
    // it, and the typed text was appended to the old name run after run).
    await page.click('#business-name');
    await page.keyboard.down('Control');
    await page.keyboard.press('KeyA');
    await page.keyboard.up('Control');
    await page.keyboard.press('Backspace');

    if ((await page.$eval('#business-name', (element) => element.value)) !== '') {
        throw new Error('No se pudo vaciar el campo del nombre del negocio');
    }

    await page.keyboard.type(name);
    await page.click('form button[type="submit"]');
    await page.waitForFunction((expected) => document.querySelector('[data-sidebar="header"]')?.innerText.includes(expected), {}, name);
    await page.waitForNetworkIdle({ idleTime: 500 });
}

await step('negocio: guardar el nombre y verlo en el menú', async () => {
    await visit('/settings/business', 'settings/Business');

    for (const id of ['#business-name', '#business-brand_color', '#business-timezone', '#business-theme_enabled']) {
        if ((await page.$(id)) === null) {
            throw new Error(`Falta el campo ${id} en Negocio`);
        }
    }

    const original = await page.$eval('#business-name', (element) => element.value);
    const changed = `${original || 'Servicio técnico'} QA`;

    await saveBusinessName(changed);

    if (!(await sidebarHeaderText()).includes(changed)) {
        throw new Error('El nombre guardado no aparece en el menú');
    }

    if (!(await page.title()).includes(changed)) {
        throw new Error(`El título de la pestaña no tiene el nombre del negocio: ${await page.title()}`);
    }

    // Back to how it was.
    await saveBusinessName(original || 'Servicio técnico');
});

/** Clicks the switch of a module and waits for its new state. */
async function setModule(key, enabled) {
    const selector = `#module-${key}`;
    const state = () => page.$eval(selector, (element) => element.getAttribute('aria-checked') === 'true');

    if ((await state()) === enabled) {
        return;
    }

    if (await page.$eval(selector, (element) => element.hasAttribute('disabled'))) {
        throw new Error(`El interruptor del módulo ${key} está deshabilitado`);
    }

    await page.click(selector);

    if (!enabled) {
        // Switching off asks first and says that the data stays.
        await page.waitForSelector('[role="alertdialog"]');
        const text = await page.$eval('[role="alertdialog"]', (element) => element.innerText);

        if (!text.includes('no se borran')) {
            throw new Error('La confirmación no aclara que los datos no se borran');
        }

        const [confirm] = await page.$$('xpath/.//*[@role="alertdialog"]//button[contains(normalize-space(.), "Apagar módulo")]');
        await confirm.click();
    }

    await page.waitForFunction(
        (id, expected) => document.querySelector(id)?.getAttribute('aria-checked') === String(expected),
        {},
        selector,
        enabled,
    );
    await page.waitForNetworkIdle({ idleTime: 500 });
}

await step('módulos: apagar y prender Agenda', async () => {
    await visit('/settings/modules', 'settings/Modules');

    const wasOn = await page.$eval('#module-agenda', (element) => element.getAttribute('aria-checked') === 'true');

    await setModule('agenda', !wasOn);
    await setModule('agenda', wasOn);
});

await step('apariencia: elegir cada tema', async () => {
    await visit('/settings/appearance', 'settings/Appearance');

    const original = await page.$eval('input[name="theme"]:checked', (element) => element.value);
    const values = await page.$$eval('input[name="theme"]', (inputs) => inputs.filter((input) => !input.disabled).map((input) => input.value));

    const expectations = {
        light: (cls) => !cls.includes('dark') && !cls.includes('theme-brand'),
        dark: (cls) => cls.includes('dark'),
        system: (cls) => !cls.includes('theme-brand'),
        brand: (cls) => cls.includes('theme-brand'),
    };

    for (const value of [...values, original]) {
        await page.$eval(`input[name="theme"][value="${value}"]`, (element) => element.closest('label').click());
        await page.waitForNetworkIdle({ idleTime: 500 });

        const classes = await page.evaluate(() => [...document.documentElement.classList]);

        if (!expectations[value](classes)) {
            throw new Error(`El tema "${value}" no se aplicó (clases de <html>: ${classes.join(' ') || 'ninguna'})`);
        }

        // The class is not enough: the business colors must win over the
        // defaults of app.css. Compare the --primary the browser computes with
        // the one of the business block for this theme (when there is one).
        const selector = { light: 'html:root', dark: 'html.dark', brand: 'html.theme-brand' }[value];
        const colors = await page.evaluate((blockSelector) => {
            const css = document.getElementById('brand-theme')?.textContent ?? '';
            const block = css.split('}').find((part) => part.startsWith(`${blockSelector}{`));
            const expected = block?.match(/--primary:([^;]+)/)?.[1]?.trim() ?? null;
            const computed = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();

            return { expected, computed };
        }, selector);

        if (selector && colors.expected !== null && colors.expected !== colors.computed) {
            throw new Error(
                `El tema "${value}" no usa los colores del negocio: --primary es "${colors.computed}" y debería ser "${colors.expected}"`,
            );
        }
    }
});

// ---------------------------------------------------------------------------
// Clientes. Everything created here carries a unique suffix and is removed
// ("dado de baja") in the last Clientes step, even when an earlier one failed.
// ---------------------------------------------------------------------------
const stamp = String(Date.now());
const tail = stamp.slice(-7);
const clientName = `QA Cliente ${stamp}`;
const clientMobile = `11 5${tail.slice(0, 3)}-${tail.slice(3)}`;
// The same number in another format (international, with the 9 of mobiles).
const clientMobileOther = `+54 9 11 5${tail}`;
const quickName = `QA Rápido ${stamp}`;
const quickMobile = `11 6${tail.slice(0, 3)}-${tail.slice(3)}`;

/** Waits until the visible text of the page includes the given text. */
async function waitForText(text, selector = 'body') {
    await page.waitForFunction((sel, expected) => document.querySelector(sel)?.innerText.includes(expected), {}, selector, text);
}

async function clickButton(text, scope = 'body') {
    const [button] = await page.$$(`xpath/.//${scope === 'body' ? 'body' : `*[@role="${scope}"]`}//button[contains(normalize-space(.), "${text}")]`);

    if (!button) {
        throw new Error(`No aparece el botón "${text}"`);
    }

    await button.click();
}

async function fillClientForm(name, mobile) {
    await page.type('#name', name);
    await page.type('#mobile_phone', mobile);
    await page.click('form button[type="submit"]');
}

await step('clientes: crear un cliente y ver su ficha', async () => {
    await visit('/clients', 'clients/Index');
    await visit('/clients/create', 'clients/Create');
    await fillClientForm(clientName, clientMobile);
    await waitForComponent('clients/Show');
    await assertNoRawKeys();

    if (!(await page.$eval('h1', (element) => element.innerText)).includes(clientName)) {
        throw new Error('La ficha no muestra el nombre del cliente');
    }

    await waitForText('Todavía no hay equipos registrados');
});

await step('clientes: buscar por celular en otro formato', async () => {
    await visit(`/clients?q=${encodeURIComponent(clientMobileOther)}`, 'clients/Index');

    if (!(await page.evaluate(() => document.body.innerText)).includes(clientName)) {
        throw new Error('La búsqueda por celular en otro formato no encontró al cliente');
    }

    const href = await page.$$eval('a[href*="/clients/"]', (links) => links.map((link) => link.getAttribute('href')).find((value) => /\/clients\/\d+$/.test(value ?? '')) ?? null);

    await visit(href.replace(/^https?:\/\/[^/]+/, ''), 'clients/Show');
});

await step('clientes: aviso de duplicado y cancelar', async () => {
    await visit('/clients/create', 'clients/Create');
    await fillClientForm(`${clientName} duplicado`, clientMobile);
    await page.waitForSelector('[role="alertdialog"]');

    const text = await page.$eval('[role="alertdialog"]', (element) => element.innerText);

    if (!text.includes(clientName) || !text.includes('Cargar igual')) {
        throw new Error('El aviso de duplicado no lista al cliente existente ni ofrece "Cargar igual"');
    }

    await clickButton('Revisar', 'alertdialog');
    await page.waitForFunction(() => document.querySelector('[role="alertdialog"]') === null);

    if (!page.url().endsWith('/clients/create')) {
        throw new Error(`Al revisar se salió del formulario: ${page.url()}`);
    }
});

await step('clientes: alta rápida', async () => {
    await visit('/clients', 'clients/Index');
    await clickButton('Alta rápida');
    await page.waitForSelector('[role="dialog"]');
    await page.type('#quick-name', quickName);
    await page.type('#quick-mobile', quickMobile);
    await clickButton('Crear cliente', 'dialog');
    await waitForComponent('clients/Show');

    if (!(await page.$eval('h1', (element) => element.innerText)).includes(quickName)) {
        throw new Error('El alta rápida no llevó a la ficha del cliente nuevo');
    }
});

await step('clientes: dar de baja los creados por la prueba', async () => {
    for (let attempt = 0; attempt < 5; attempt++) {
        await visit(`/clients?q=${encodeURIComponent(stamp)}`, 'clients/Index');

        const href = await page.$$eval('a[href*="/clients/"]', (links) => links.map((link) => link.getAttribute('href')).find((value) => /\/clients\/\d+$/.test(value ?? '')) ?? null);

        if (href === null) {
            return;
        }

        await visit(href.replace(/^https?:\/\/[^/]+/, ''), 'clients/Show');
        await clickButton('Dar de baja');
        await page.waitForSelector('[role="alertdialog"]');
        await clickButton('Dar de baja', 'alertdialog');
        await waitForComponent('clients/Index');
    }

    throw new Error('Quedaron clientes de la prueba sin dar de baja');
});

await step('cerrar sesión', async () => {
    // Like a person does it: user menu in the sidebar, then "Cerrar sesión".
    await visit('/dashboard', 'Dashboard');
    await page.click('button[aria-label="Menú de usuario"]');
    await page.waitForSelector('[role="menu"]');
    const [logout] = await page.$$('xpath/.//*[@role="menu"]//button[contains(normalize-space(.), "Cerrar sesión")]');

    if (!logout) {
        throw new Error('No aparece "Cerrar sesión" en el menú de usuario');
    }

    await logout.click();
    await page.waitForFunction(() => ['/', '/login'].includes(window.location.pathname));

    // Without a session, the dashboard sends back to the login.
    await page.goto(`${BASE_URL}/dashboard`, { waitUntil: 'networkidle0' });

    if (!page.url().endsWith('/login')) {
        throw new Error(`Después de cerrar sesión la página es ${page.url()}`);
    }
});

await browser.close();

for (const item of steps) {
    console.log(`${item.ok ? 'OK  ' : 'FAIL'} ${item.name} (${item.ms} ms)${item.error ? `\n     ${item.error}` : ''}`);
}

for (const item of problems) {
    console.log(`PROBLEMA [${item.step}] ${item.kind}: ${item.detail}`);
}

const failed = steps.filter((item) => !item.ok).length;
console.log(`\n${steps.length - failed} de ${steps.length} pasos bien, ${problems.length} problemas.`);

process.exit(failed > 0 || problems.length > 0 ? 1 : 0);
