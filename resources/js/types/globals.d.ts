import type { SharedData } from '@/types';

declare global {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
    }
}

// Props shared by HandleInertiaRequests are available on every page.
declare module '@inertiajs/core' {
    // eslint-disable-next-line @typescript-eslint/no-empty-object-type
    interface PageProps extends SharedData {}
}
