import { Config, RouteParams } from 'ziggy-js';

declare global {
    /** Without arguments, Ziggy returns its Router: it can tell if a route exists. */
    function route(): Config & { has(name: string): boolean; current(): string | undefined };
    function route(name: string, params?: RouteParams<typeof name> | string | number | (string | number)[], absolute?: boolean): string;
}

declare module 'vue' {
    interface ComponentCustomProperties {
        route: typeof route;
    }
}
