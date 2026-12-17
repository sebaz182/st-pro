import type { SharedData, UserTheme } from '@/types';
import type { PageProps } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const COOKIE = 'theme';

const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

let current: UserTheme = 'system';
let companyBase: 'light' | 'dark' | null = null;

/**
 * Paints the theme on <html>: "dark" for dark mode, "theme-brand" for the
 * company theme (plus "dark" when its base is dark). "system" follows the
 * operating system.
 */
export function applyTheme(theme: UserTheme, base: 'light' | 'dark' | null = null): void {
    const root = document.documentElement;
    const dark = theme === 'dark' || (theme === 'system' && mediaQuery.matches) || (theme === 'brand' && base === 'dark');

    root.classList.toggle('theme-brand', theme === 'brand');
    root.classList.toggle('dark', dark);
}

function sync(props: Partial<SharedData> | PageProps): void {
    const shared = props as Partial<SharedData>;

    current = shared.theme ?? current;
    companyBase = shared.brand?.company_base ?? null;
    applyTheme(current, companyBase);
}

/**
 * Keeps <html> in line with the effective theme of the user after every
 * navigation (the first load is painted by app.blade.php) and follows the
 * system when the theme is "Según el sistema".
 */
export function initializeTheme(initialProps?: PageProps): void {
    if (initialProps) {
        sync(initialProps);
    }

    router.on('navigate', (event) => sync(event.detail.page.props));

    mediaQuery.addEventListener('change', () => {
        if (current === 'system') {
            applyTheme('system');
        }
    });
}

/** Writes the cookie that paints the first load (the server also sends it on save). */
function writeCookie(theme: UserTheme): void {
    document.cookie = `${COOKIE}=${theme}; path=/; max-age=${60 * 60 * 24 * 365}; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
}

export function useAppearance() {
    const page = usePage();
    const theme = computed(() => page.props.theme as UserTheme);

    /** Applies the theme right away and saves it for the user. */
    function setTheme(value: UserTheme, onFinish?: () => void): void {
        current = value;
        applyTheme(value, page.props.brand?.company_base ?? null);
        writeCookie(value);

        router.put(
            route('appearance.update'),
            { theme: value },
            { preserveScroll: true, preserveState: true, onFinish },
        );
    }

    return { theme, setTheme };
}
