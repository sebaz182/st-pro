import { usePermissions } from '@/composables/usePermissions';
import type { NavGroup, NavItem } from '@/types';
import { trans } from 'laravel-vue-i18n';
import { Activity, LayoutGrid, ShieldCheck, Users } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Navigation groups of the main menu, filtered by the user's permissions
 * (UI convenience only: the backend authorizes every route). Each module adds
 * its items here.
 */
export function useNavigation() {
    const { can } = usePermissions();

    const groups = computed<NavGroup[]>(() => {
        const allowed = (permission: NavItem['permission']) => !permission || [permission].flat().every((name) => can(name));
        const visible = (items: NavItem[]): NavItem[] =>
            items
                .filter((item) => allowed(item.permission) && (!item.anyPermission || item.anyPermission.some((name) => can(name))))
                .map((item) => (item.children ? { ...item, children: visible(item.children) } : item));

        return [
            {
                label: trans('ui.nav.platform'),
                items: visible([{ title: trans('ui.nav.dashboard'), href: route('dashboard', undefined, false), icon: LayoutGrid }]),
            },
            {
                label: trans('ui.nav.administration'),
                items: visible([
                    { title: trans('ui.nav.users'), href: route('users.index', undefined, false), icon: Users, permission: 'users.view' },
                    { title: trans('ui.nav.roles'), href: route('roles.index', undefined, false), icon: ShieldCheck, permission: 'roles.view' },
                    { title: trans('ui.nav.activity'), href: route('activity.index', undefined, false), icon: Activity, permission: 'activity.view' },
                ]),
            },
        ].filter((group) => group.items.length > 0);
    });

    return { groups };
}

/** An item is active on its own URL and on any URL below it (/users/5/edit). */
export function isActiveUrl(currentUrl: string, href: string): boolean {
    const path = currentUrl.split('?')[0];

    return path === href || path.startsWith(`${href}/`);
}
