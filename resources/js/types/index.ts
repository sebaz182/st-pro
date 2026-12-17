import type { LucideIcon } from 'lucide-vue-next';

export * from './pagination';
export * from './security';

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

export interface SharedData {
    name: string;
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
