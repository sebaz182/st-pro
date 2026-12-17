import type { Flash } from '@/types';
import type { PageProps } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { nextTick } from 'vue';
import { toast } from 'vue-sonner';

let lastShown: Flash | null = null;

function showFlash(flash: Flash | null | undefined): void {
    // A partial reload (only: [...]) keeps the previous flash object in the
    // merged props: the same object must not be shown twice.
    if (!flash || flash === lastShown) {
        return;
    }

    lastShown = flash;

    if (flash.success) {
        toast.success(flash.success);
    }

    if (flash.error) {
        toast.error(flash.error);
    }

    // Non blocking warnings: they stay longer.
    if (flash.warning) {
        toast.warning(flash.warning, { duration: 10000 });
    }
}

let initialized = false;

/**
 * Shows the session flash messages (flash.success / flash.error shared by
 * HandleInertiaRequests) as toasts. Only responses coming from the server are
 * considered, so going back in the browser history does not repeat them.
 */
export function initializeFlashToasts(initialProps: PageProps): void {
    if (initialized) {
        return;
    }

    initialized = true;

    // The Toaster is mounted together with the app: wait for it on first load.
    nextTick(() => showFlash(initialProps.flash as Flash | undefined));

    router.on('success', (event) => {
        showFlash(event.detail.page.props.flash as Flash | undefined);
    });

    // Responses that are not Inertia pages (403, 404, 419, 429, 5xx) would open
    // a modal with the raw error page: show a clear message instead.
    router.on('invalid', (event) => {
        const key = errorKey(event.detail.response.status);

        if (key) {
            event.preventDefault();
            toast.error(trans(key));
        }
    });
}

function errorKey(status: number): string | null {
    switch (status) {
        case 403:
            return 'ui.errors.forbidden';
        case 404:
            return 'ui.errors.not_found';
        case 419:
            return 'ui.errors.expired';
        case 429:
            return 'ui.errors.throttled';
        default:
            // In development keep Laravel's error page, which helps debugging.
            return status >= 500 && !import.meta.env.DEV ? 'ui.errors.server' : null;
    }
}
