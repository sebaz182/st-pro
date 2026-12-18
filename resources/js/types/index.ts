import type { LucideIcon } from 'lucide-vue-next';

export * from './business';
export * from './clients';
export * from './devices';
export * from './pagination';
export * from './quotes';
export * from './security';
export * from './work-orders';

/** Authenticated user as shared by HandleInertiaRequests (minimum data). */
export interface AuthUser {
    id: number;
    name: string;
    email: string;
    avatar?: string;
}

export interface Auth {
    user: AuthUser | null;
    /** Permission names, only to show or hide UI elements: the server always authorizes again. */
    permissions: string[];
}

export interface Flash {
    success: string | null;
    error: string | null;
    /** Non blocking warning. */
    warning?: string | null;
}

/** Variables of app.css as "H S% L%" strings, keyed by "--name". */
export type ThemeVariables = Record<string, string>;

export type UserTheme = 'light' | 'dark' | 'system' | 'brand';

/** Public brand data (shared prop "brand"; it also reaches guests). */
export interface Brand {
    name: string;
    logo_url: string | null;
    favicon_url: string | null;
    /** Variables of the brand color for light and dark mode (null without a color). */
    light: ThemeVariables | null;
    dark: ThemeVariables | null;
    /** Variables of the company theme, only when it is active. */
    company: ThemeVariables | null;
    company_base: 'light' | 'dark' | null;
    theme_enabled: boolean;
}

export interface SharedData {
    /** Name of the business. */
    name: string;
    brand: Brand;
    /** Keys of the modules that are switched on. */
    modules: string[];
    /** Effective theme of the user. */
    theme: UserTheme;
    app: { version: string };
    auth: Auth;
    flash: Flash;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
    /** URL prefix that marks the item as current when its own URL is only the first of several screens. */
    match?: string;
    /** Stable key to remember whether a sub-menu is open (the title when missing). */
    key?: string;
    /** Permission(s) required to show the item; all of them when it is a list (UI convenience only). */
    permission?: string | string[];
    /** At least one of these permissions is also required (UI convenience only). */
    anyPermission?: string[];
    /** Number shown next to the title. */
    badge?: number;
    /** Hidden text read by screen readers next to the badge. */
    badge_label?: string;
    /** Sub-items shown under this one (same filters as the items; hidden when the parent is). */
    children?: NavItem[];
}

export interface NavGroup {
    label: string;
    items: NavItem[];
}

export interface Option<T = string> {
    value: T;
    label: string;
}

/** Kept for backwards compatibility with the starter kit components. */
export type User = AuthUser;

export type BreadcrumbItemType = BreadcrumbItem;
