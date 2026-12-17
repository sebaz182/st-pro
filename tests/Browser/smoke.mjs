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
 * It only reads: forms and dialogs are opened, never submitted. The login
 * and logout leave their entries in the "auth" activity log, as any login.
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
        const matches = text.match(/\b(?:ui|users|roles|activity|permissions|auth|invitations|passwords|validation)\.[a-z_]+(?:\.[a-z_]+)*\b/g);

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

await step('menú lateral: Inicio y Administración', async () => {
    const items = await page.$$eval('nav a', (links) => links.map((link) => link.getAttribute('href')));

    for (const href of ['/dashboard', '/users', '/roles', '/activity']) {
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

await step('modo oscuro', async () => {
    await page.evaluate(() => {
        localStorage.setItem('appearance', 'dark');
    });
    await visit('/users', 'users/Index');

    const dark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
    if (!dark) {
        throw new Error('No se aplicó el modo oscuro');
    }

    await page.evaluate(() => {
        localStorage.setItem('appearance', 'light');
    });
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
