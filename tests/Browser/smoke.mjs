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
 * It reads, except in the Clientes, Equipos and Órdenes de trabajo steps (the last one creates a client, a device and one
 * work order, which stays in the database as "Lista para retirar": orders are never deleted) (they create clients, a phone, a brand and a type with a unique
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
/** URLs a step loads on purpose to check an error response: not reported as problems. */
const expectedErrorUrls = new Set();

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
        if (expectedErrorUrls.has(message.location()?.url)) {
            return;
        }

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

    if (expectedErrorUrls.has(url)) {
        return;
    }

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
            /\b(?:ui|clients|devices|catalog|users|roles|activity|permissions|auth|invitations|passwords|validation|settings|business|modules|work_orders)\.[a-z_]+(?:\.[a-z_]+)*\b/g,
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

await step('menú: Configuración se despliega y se pliega', async () => {
    await visit('/dashboard', 'Dashboard');
    await page.evaluate(() => window.localStorage.removeItem('st-pro.nav.settings'));
    await visit('/dashboard', 'Dashboard');

    const toggle = '[data-nav-group="settings"]';
    const expanded = () => page.$eval(toggle, (element) => element.getAttribute('aria-expanded'));
    const childVisible = () =>
        page.evaluate(() =>
            [...document.querySelectorAll('nav a')].some(
                (link) => link.getAttribute('href')?.endsWith('/settings/business') && link.offsetParent !== null,
            ),
        );

    if ((await expanded()) !== 'false' || (await childVisible())) {
        throw new Error('Configuración debería empezar plegado en el inicio');
    }

    await page.click(toggle);
    await page.waitForFunction((selector) => document.querySelector(selector)?.getAttribute('aria-expanded') === 'true', {}, toggle);

    if (!(await childVisible())) {
        throw new Error('Al desplegar Configuración no se ven sus ítems (Negocio)');
    }

    await page.click(toggle);
    await page.waitForFunction((selector) => document.querySelector(selector)?.getAttribute('aria-expanded') === 'false', {}, toggle);

    if (await childVisible()) {
        throw new Error('Al plegar Configuración siguen visibles sus ítems');
    }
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
/** Path of the client created by the first Clientes step (the Equipos steps add devices to it). */
let clientPath = null;

/** Waits until the visible text of the page includes the given text. */
async function waitForText(text, selector = 'body') {
    await page.waitForFunction((sel, expected) => document.querySelector(sel)?.innerText.includes(expected), {}, selector, text);
}

/** Waits for a dialog to open and says which one failed. */
async function waitForDialog(label) {
    try {
        await page.waitForSelector('[role="dialog"]', { timeout: 8000 });
    } catch {
        const state = await page.evaluate(() => ({
            url: location.pathname + location.search,
            pointer: document.body.style.pointerEvents,
            toasts: [...document.querySelectorAll('[data-sonner-toast]')].map((t) => t.textContent.trim()),
        }));
        throw new Error(`No se abrió el diálogo ${label} (${JSON.stringify(state)})`);
    }
}

/**
 * Waits until the dialog is gone and the page takes clicks again: while the
 * closing animation runs, its dark backdrop still covers the page and the
 * dialog library leaves pointer-events: none on <body>, so a click right then
 * lands on the backdrop and is lost.
 */
async function waitForDialogClosed() {
    await page.waitForFunction(
        () =>
            document.querySelector('[role="dialog"]') === null &&
            // The dark backdrop outlives the dialog while it fades out and covers the whole page.
            document.querySelector('div.fixed.inset-0.z-50') === null &&
            document.body.style.pointerEvents !== 'none',
    );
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
    clientPath = new URL(page.url()).pathname;
});

await step('clientes: buscar por celular en otro formato', async () => {
    await visit(`/clients?q=${encodeURIComponent(clientMobileOther)}`, 'clients/Index');

    if (!(await page.evaluate(() => document.body.innerText)).includes(clientName)) {
        throw new Error('La búsqueda por celular en otro formato no encontró al cliente');
    }

    const href = await page.$$eval(
        'a[href*="/clients/"]',
        (links) => links.map((link) => link.getAttribute('href')).find((value) => /\/clients\/\d+$/.test(value ?? '')) ?? null,
    );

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

// ---------------------------------------------------------------------------
// Equipos. The client of the first Clientes step gets a phone with a brand
// created on the fly. The test type and brand are removed after the clients.
// ---------------------------------------------------------------------------
const brandName = `QA Marca ${stamp}`;
const typeName = `QA Tipo ${stamp}`;

/** A valid IMEI (15 digits, Luhn) that is different on every run. */
function makeImei(seed) {
    const body = `35${seed.padStart(12, '0').slice(-12)}`;
    let sum = 0;

    for (let index = 0; index < 14; index++) {
        let digit = Number(body[13 - index]);

        if (index % 2 === 0) {
            digit *= 2;
            digit = digit > 9 ? digit - 9 : digit;
        }

        sum += digit;
    }

    return `${body}${(10 - (sum % 10)) % 10}`;
}

const imei = makeImei(stamp);
const imeiSpaced = `${imei.slice(0, 6)} ${imei.slice(6, 12)} ${imei.slice(12)}`;

/** Opens a catalog selector (combobox) of the device form and chooses an option by its text. */
async function pickOption(id, text) {
    await page.click(`#${id}`);
    await page.waitForSelector('[role="listbox"]');
    const [option] = await page.$$(`xpath/.//*[@role="option"][contains(normalize-space(.), "${text}")]`);

    if (!option) {
        throw new Error(`No aparece la opción "${text}" en ${id}`);
    }

    await option.click();
    await page.waitForFunction(() => document.querySelector('[role="listbox"]') === null);
}

async function addDevicePhone(withNewBrand) {
    await visit(clientPath, 'clients/Show');
    const [add] = await page.$$('xpath/.//a[contains(normalize-space(.), "Agregar equipo")]');

    if (!add) {
        throw new Error('No aparece "Agregar equipo" en la ficha del cliente');
    }

    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }).catch(() => undefined), add.click()]);
    await waitForComponent('devices/Create');
    await assertNoRawKeys();
    await pickOption('device-type', 'Celular');

    if (withNewBrand) {
        // A brand that does not exist: the list offers to add it.
        await page.click('#device-brand');
        await page.waitForSelector('input[role="combobox"]');
        await page.type('input[role="combobox"]', brandName);
        const [create] = await page.$$(`xpath/.//*[@role="option"][contains(normalize-space(.), "Agregar «${brandName}»")]`);

        if (!create) {
            throw new Error('La lista no ofrece "+ Agregar" para una marca nueva');
        }

        await create.click();
        await page.waitForFunction((expected) => document.getElementById('device-brand')?.innerText.includes(expected), {}, brandName);
    } else {
        await pickOption('device-brand', brandName);
    }

    await page.type('#device-serial', imei);
    await page.click('form button[type="submit"]');
}

await step('equipos: agregar un celular con IMEI y una marca nueva', async () => {
    await addDevicePhone(true);
    await waitForComponent('clients/Show');
    await waitForText(brandName);
    await assertNoRawKeys();
    await waitForText(imei);
});

await step('equipos: ver la ficha y buscar por el IMEI con espacios', async () => {
    const href = await page.$$eval(
        'a[href*="/devices/"]',
        (links) => links.map((link) => link.getAttribute('href')).find((value) => /\/devices\/\d+$/.test(value ?? '')) ?? null,
    );

    if (href === null) {
        throw new Error('La pestaña Equipos del cliente no enlaza a la ficha del equipo');
    }

    await visit(href.replace(/^https?:\/\/[^/]+/, ''), 'devices/Show');
    const text = await page.evaluate(() => document.body.innerText);

    if (!text.includes(brandName) || !text.includes(imei) || !text.includes(clientName)) {
        throw new Error('La ficha del equipo no muestra la marca, el IMEI y el cliente');
    }

    await visit(`/devices?q=${encodeURIComponent(imeiSpaced)}`, 'devices/Index');

    if (!(await page.evaluate(() => document.body.innerText)).includes(brandName)) {
        throw new Error('La búsqueda por IMEI con espacios no encontró el equipo');
    }
});

await step('equipos: aviso al cargar otro equipo con el mismo IMEI', async () => {
    await addDevicePhone(false);
    await page.waitForSelector('[data-duplicates-alert]');

    const text = await page.$eval('[data-duplicates-alert]', (element) => element.innerText);

    if (!text.includes('Este cliente ya tiene un equipo con esa serie') || !text.includes('Cargar igual')) {
        throw new Error(`El aviso de serie repetida no es el esperado: ${text}`);
    }

    // Not loaded: the person reviews and leaves.
    await clickButton('Revisar');
});

await step('configuración de equipos: crear un tipo de prueba y editar su checklist', async () => {
    await visit('/settings/devices/types', 'settings/catalog/Types');
    await clickButton('Nuevo tipo');
    await waitForDialog('al abrir "Nuevo tipo"');
    await page.type('#type-name', typeName);
    await clickButton('Agregar ítem', 'dialog');
    await page.keyboard.type('Enciende');
    await clickButton('Crear', 'dialog');
    await waitForDialogClosed();
    await waitForText(typeName);

    await page.click(`button[aria-label="Editar ${typeName}"]`);
    await waitForDialog('al abrir "Editar" (primera vez)');
    await clickButton('Agregar ítem', 'dialog');
    await page.keyboard.type('Pantalla');
    // The new item goes first.
    await page.click('button[aria-label="Subir el ítem 2"]');
    await clickButton('Guardar', 'dialog');
    await waitForDialogClosed();

    await page.click(`button[aria-label="Editar ${typeName}"]`);
    await waitForDialog('al abrir "Editar" (para verificar el orden)');
    const labels = await page.$$eval('[role="dialog"] ol input', (inputs) => inputs.map((input) => input.value));

    if (labels.join('|') !== 'Pantalla|Enciende') {
        throw new Error(`La checklist guardada no tiene el orden esperado: ${labels.join('|')}`);
    }

    await clickButton('Cancelar', 'dialog');
});

// ---------------------------------------------------------------------------
// Órdenes de trabajo. One full circuit with a new client and a new device,
// all created through the screens. The client carries the unique suffix, so the
// last Clientes step deactivates it; the work order itself stays (orders are
// never deleted: they are only cancelled) and shows up as "Lista para retirar".
// ---------------------------------------------------------------------------
const orderClientName = `QA OT Cliente ${stamp}`;
const orderClientMobile = `11 7${tail.slice(0, 3)}-${tail.slice(3)}`;
const orderImei = makeImei(String(Number(stamp) + 7));
let orderPath = null;
let orderNumber = null;

/** dd/mm/aaaa of a day some days from now (the date fields read that format). */
function dateInDays(days) {
    const date = new Date(Date.now() + days * 86400000);

    return `${String(date.getDate()).padStart(2, '0')}/${String(date.getMonth() + 1).padStart(2, '0')}/${date.getFullYear()}`;
}

/** Opens a selector of the device form and chooses its first option. */
async function pickFirstOption(id) {
    await page.click(`#${id}`);
    await page.waitForSelector('[role="listbox"]');
    const [option] = await page.$$('xpath/.//*[@role="option"]');

    if (!option) {
        throw new Error(`No hay opciones en ${id}`);
    }

    await option.click();
    await page.waitForFunction(() => document.querySelector('[role="listbox"]') === null);
}

/** Clicks an action of the order card (desktop toolbar) and waits for the dialog it opens. */
async function clickOrderAction(text) {
    const [button] = await page.$$(`xpath/.//*[@role="toolbar"]//*[self::button or self::a][contains(normalize-space(.), "${text}")]`);

    if (!button) {
        throw new Error(`La barra de acciones no ofrece "${text}"`);
    }

    await button.click();
}

/** Fetches a URL of the app with the session of the page; returns its status, content type and start of the body. */
async function fetchInPage(url) {
    return page.evaluate(async (target) => {
        const response = await fetch(target, { credentials: 'include' });
        const body = await response.text();

        return { status: response.status, type: response.headers.get('content-type') ?? '', body: body.slice(0, 200000) };
    }, url);
}

await step('órdenes: ingreso completo con cliente y equipo nuevos', async () => {
    await visit('/work-orders', 'work-orders/Index');
    await visit('/work-orders/create', 'work-orders/Create');

    // New client from the dialog of the form.
    await clickButton('Cliente nuevo');
    await waitForDialog('de cliente nuevo');
    await page.type('#quick-name', orderClientName);
    await page.type('#quick-mobile', orderClientMobile);
    await clickButton('Crear cliente', 'dialog');
    await waitForDialogClosed();
    await waitForText(orderClientName);

    // With no devices the form goes straight to "Equipo nuevo".
    await page.waitForSelector('#intake-device-type');
    await pickOption('intake-device-type', 'Celular');
    await pickFirstOption('intake-device-brand');
    await page.type('#intake-device-serial', orderImei);

    await page.type('textarea[id$="-problem"]', 'No enciende (prueba de navegador)');
    await page.type('textarea[id$="-condition"]', 'Rayones leves en la tapa');
    await assertNoRawKeys();
    await page.click('form button[type="submit"]');

    // Straight to the card, with the print dialog open.
    await waitForComponent('work-orders/Show');
    await waitForDialog('de impresión tras el ingreso');
    orderPath = new URL(page.url()).pathname;
    orderNumber = decodeURIComponent(orderPath.split('/').pop() ?? '');

    if (!page.url().includes('print=intake') && !(await page.evaluate(() => document.body.innerText.includes('Abrir comprobante')))) {
        throw new Error('Después del ingreso no se abrió el diálogo de impresión');
    }
});

await step('órdenes: diálogo de impresión, comprobante A4 y etiqueta única', async () => {
    const dialogText = await page.$eval('[role="dialog"]', (element) => element.innerText);

    for (const expected of [
        'Comprobante de ingreso (A4)',
        'Dos copias',
        'Etiqueta del equipo',
        'Una etiqueta',
        'Abrir comprobante',
        'Abrir etiqueta',
    ]) {
        if (!dialogText.includes(expected)) {
            throw new Error(`El diálogo de impresión no muestra "${expected}"`);
        }
    }

    if (/t[eé]rmic[oa] del comprobante|ticket/i.test(dialogText)) {
        throw new Error('El diálogo ofrece un ticket térmico del comprobante (el diseño no lo tiene)');
    }

    const links = await page.$$eval('[role="dialog"] a', (anchors) =>
        anchors.map((a) => ({ text: a.innerText.trim(), href: a.href, target: a.target })),
    );
    const receipt = links.find((link) => link.text.includes('Abrir comprobante'));
    const label = links.find((link) => link.text.includes('Abrir etiqueta'));

    if (!receipt || !label || receipt.target !== '_blank' || label.target !== '_blank') {
        throw new Error('Faltan los links del comprobante y la etiqueta, o no abren en una pestaña nueva');
    }

    const pdf = await fetchInPage(receipt.href);

    if (pdf.status !== 200 || !pdf.type.includes('pdf') || !pdf.body.startsWith('%PDF')) {
        throw new Error(`El comprobante no es un PDF (HTTP ${pdf.status}, ${pdf.type})`);
    }

    const html = await fetchInPage(label.href);

    if (html.status !== 200 || !html.type.includes('html') || !html.body.includes('@page')) {
        throw new Error(`La etiqueta HTML no trae @page (HTTP ${html.status}, ${html.type})`);
    }

    if ((html.body.match(/class="page"/g) ?? []).length > 1) {
        throw new Error('La etiqueta sale más de una vez en la hoja');
    }

    const labelPdf = links.find((link) => link.text.includes('Etiqueta en PDF'));
    const labelFile = labelPdf ? await fetchInPage(labelPdf.href) : null;

    if (!labelFile || labelFile.status !== 200 || !labelFile.body.startsWith('%PDF')) {
        throw new Error('La etiqueta en PDF no se sirve');
    }

    await clickButton('Listo', 'dialog');
    await waitForDialogClosed();
});

await step('órdenes: tomar, diagnosticar y marcar lista sin reparación', async () => {
    await clickOrderAction('Tomar');
    await waitForText('En diagnóstico');

    await clickOrderAction('Diagnóstico');
    await waitForDialog('de diagnóstico');
    await page.type('[role="dialog"] textarea', 'Placa base sin respuesta (prueba de navegador)');
    await page.type('[role="dialog"] [data-date-input] input', dateInDays(3));
    await clickButton('Guardar diagnóstico', 'dialog');
    await waitForDialogClosed();
    await waitForText('Placa base sin respuesta');

    await clickOrderAction('Marcar lista');
    await waitForDialog('de marcar lista');
    await page.click('[role="dialog"] [role="combobox"]');
    await page.waitForSelector('[role="listbox"]');
    const [outcome] = await page.$$('xpath/.//*[@role="option"][contains(normalize-space(.), "No tiene reparación")]');

    if (!outcome) {
        throw new Error('El diálogo no ofrece "No tiene reparación" desde el diagnóstico');
    }

    await outcome.click();
    await page.type('[role="dialog"] textarea', 'Sin arreglo posible');
    await clickButton('Marcar lista', 'dialog');
    await waitForDialogClosed();
    await waitForText('Lista para retirar');
    await assertNoRawKeys();
});

await step('órdenes: /ot/{número}, listado y página pública', async () => {
    // The internal QR: it lands on the card.
    await page.goto(`${BASE_URL}/ot/${encodeURIComponent(orderNumber)}`, { waitUntil: 'networkidle0' });
    await waitForComponent('work-orders/Show');

    if (new URL(page.url()).pathname !== orderPath) {
        throw new Error(`/ot/${orderNumber} no llevó a la ficha: ${page.url()}`);
    }

    // The list finds it by the client.
    await visit(`/work-orders?tab=all&q=${encodeURIComponent(orderClientName)}`, 'work-orders/Index');
    await waitForText(orderClientName);

    // The public page (the one the QR of the client copy opens).
    await visit(orderPath, 'work-orders/Show');
    const publicUrl = await page.$$eval('a[href*="/r/"]', (anchors) => anchors[0]?.href ?? null);

    if (publicUrl === null) {
        throw new Error('La ficha no muestra el link público');
    }

    const response = await page.goto(publicUrl, { waitUntil: 'networkidle0' });
    const text = await page.evaluate(() => document.body.innerText);

    if (response?.status() !== 200 || !text.includes('Lista para retirar')) {
        throw new Error(`La página pública no muestra el estado (HTTP ${response?.status()})`);
    }

    for (const forbidden of [orderClientName, orderClientMobile, orderImei, 'Placa base', 'Sin arreglo']) {
        if (text.includes(forbidden)) {
            throw new Error(`La página pública muestra un dato privado: ${forbidden}`);
        }
    }

    // Any other token is a uniform 404.
    const missingUrl = `${BASE_URL}/r/${'A'.repeat(43)}`;
    expectedErrorUrls.add(missingUrl);
    const missing = await page.goto(missingUrl, { waitUntil: 'networkidle0' });

    if (missing?.status() !== 404) {
        throw new Error(`Un token inexistente no da 404 (HTTP ${missing?.status()})`);
    }
});

await step('órdenes: Configuración > Taller y PWA', async () => {
    await visit('/settings/workshop', 'settings/Workshop');

    const manifest = await fetchInPage('/manifest.webmanifest');

    if (manifest.status !== 200 || !manifest.body.includes('"name"')) {
        throw new Error('El manifest de la PWA no se sirve');
    }

    for (const path of ['/pwa/icon-192.png', '/sw.js']) {
        if ((await fetchInPage(path)).status !== 200) {
            throw new Error(`${path} no se sirve`);
        }
    }
});

await step('clientes: dar de baja los creados por la prueba', async () => {
    for (let attempt = 0; attempt < 5; attempt++) {
        await visit(`/clients?q=${encodeURIComponent(stamp)}`, 'clients/Index');

        const href = await page.$$eval(
            'a[href*="/clients/"]',
            (links) => links.map((link) => link.getAttribute('href')).find((value) => /\/clients\/\d+$/.test(value ?? '')) ?? null,
        );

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

/** Deletes (or, when it is in use, deactivates) a catalog item of the test through the list. */
async function removeCatalogItem(path, component, name) {
    await visit(`${path}?q=${encodeURIComponent(name)}`, component);

    if ((await page.$(`button[aria-label="Eliminar ${name}"]`)) === null) {
        return;
    }

    await page.click(`button[aria-label="Eliminar ${name}"]`);
    await page.waitForSelector('[role="alertdialog"]');
    await clickButton('Eliminar', 'alertdialog');
    await page.waitForFunction(() => document.querySelector('[role="alertdialog"]') === null);
    await page.waitForNetworkIdle({ idleTime: 500 });
}

await step('configuración de equipos: borrar el tipo y la marca de prueba', async () => {
    await removeCatalogItem('/settings/devices/types', 'settings/catalog/Types', typeName);
    // The brand is used by the device of the test: it is deactivated instead of deleted.
    await removeCatalogItem('/settings/devices/brands', 'settings/catalog/Brands', brandName);

    await visit('/settings/devices/brands', 'settings/catalog/Brands');
    await visit('/settings/devices/models', 'settings/catalog/Models');
    await visit('/settings/devices/faults', 'settings/catalog/Faults');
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
