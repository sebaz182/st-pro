import type { Brand, ThemeVariables } from '@/types';
import type { PageProps } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';

const THEME_STYLE_ID = 'brand-theme';

function block(variables: ThemeVariables): string {
    return Object.entries(variables)
        .map(([name, value]) => `${name}:${value};`)
        .join('');
}

/**
 * Same three blocks as app.blade.php. The "html" prefix beats the ":root" and
 * ".dark" of app.css, which would win a tie because it loads later.
 */
export function brandCss(brand: Brand): string {
    return [
        ['html:root', brand.light],
        ['html.dark', brand.dark],
        ['html.theme-brand', brand.company],
    ]
        .map(([selector, variables]) => (variables ? `${selector}{${block(variables as ThemeVariables)}}` : ''))
        .join('');
}

function applyStyle(brand: Brand): void {
    let style = document.getElementById(THEME_STYLE_ID);

    if (!style) {
        style = document.createElement('style');
        style.id = THEME_STYLE_ID;
        document.head.appendChild(style);
    }

    // textContent, never innerHTML: the values come from the server but are only CSS text.
    const css = brandCss(brand);

    if (style.textContent !== css) {
        style.textContent = css;
    }
}

/** Neutral icon used while the business has no logo. */
const DEFAULT_FAVICON = '/favicon.svg';

function applyFavicon(logoUrl: string | null): void {
    const url = logoUrl ?? DEFAULT_FAVICON;
    let link = document.querySelector<HTMLLinkElement>('link[rel="icon"]');

    if (!link) {
        link = document.createElement('link');
        link.rel = 'icon';
        document.head.appendChild(link);
    }

    if (link.getAttribute('href') !== url) {
        link.setAttribute('href', url);
    }
}

let businessName = '';

/** Tab title: "<page> - <business name>". The name of the product is never shown. */
export function brandTitle(title: string): string {
    const name = (usePage().props.brand as Brand | undefined)?.name || businessName;

    if (!title) {
        return name;
    }

    return name ? `${title} - ${name}` : title;
}

export function applyBrand(props: PageProps): void {
    const brand = props.brand as Brand | undefined;

    if (!brand) {
        return;
    }

    businessName = brand.name;
    applyStyle(brand);
    applyFavicon(brand.favicon_url);
}

/**
 * Keeps the brand variables, the favicon and the title in sync after every
 * Inertia navigation (the first load is already rendered by app.blade.php).
 */
export function initializeBrandTheme(initialProps: PageProps): void {
    applyBrand(initialProps);

    router.on('navigate', (event) => applyBrand(event.detail.page.props));
}
