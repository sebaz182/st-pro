import { computed, ref } from 'vue';

/** Event of Chromium browsers that lets the page offer the installation. */
interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const deferredPrompt = ref<BeforeInstallPromptEvent | null>(null);
const installed = ref(false);
const iosDialogOpen = ref(false);
let listening = false;

const isStandalone = (): boolean =>
    typeof window !== 'undefined' &&
    (window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true);

const isIos = (): boolean =>
    typeof navigator !== 'undefined' &&
    (/iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1));

/**
 * Starts listening for the install prompt. It has to run when the app starts
 * because the browser fires the event only once, before any menu is open.
 */
export function initializePwaInstall(): void {
    if (listening || typeof window === 'undefined') {
        return;
    }

    listening = true;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt.value = event as BeforeInstallPromptEvent;
    });

    window.addEventListener('appinstalled', () => {
        installed.value = true;
        deferredPrompt.value = null;
    });
}

/**
 * Registers the service worker (docs: PWA, minimum scope). Only in the
 * production build and on HTTPS or localhost: on http://st-pro.test it is not
 * registered, so it never gets in the way of development.
 */
export function registerServiceWorker(): void {
    const secure = window.location.protocol === 'https:' || window.location.hostname === 'localhost';

    if (!import.meta.env.PROD || !secure || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {
            // Without a service worker the app works the same, just not installable.
        });
    });
}

/** "Instalar en este equipo": the native prompt where there is one and the steps for iPhone and iPad. */
export function usePwaInstall() {
    const canInstall = computed(() => !installed.value && !isStandalone() && (deferredPrompt.value !== null || isIos()));

    async function install(): Promise<void> {
        if (deferredPrompt.value) {
            const prompt = deferredPrompt.value;
            deferredPrompt.value = null;
            await prompt.prompt();
            const choice = await prompt.userChoice;
            installed.value = choice.outcome === 'accepted';

            return;
        }

        if (isIos()) {
            iosDialogOpen.value = true;
        }
    }

    return { canInstall, install, iosDialogOpen };
}
