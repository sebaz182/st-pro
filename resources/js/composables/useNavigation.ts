import { usePermissions } from '@/composables/usePermissions';
import type { NavGroup, NavItem } from '@/types';
import { trans } from 'laravel-vue-i18n';
import {
    Activity,
    Blocks,
    Building2,
    CirclePlus,
    ClipboardList,
    LayoutGrid,
    MonitorSmartphone,
    Settings,
    ShieldCheck,
    Smartphone,
    Users,
    UsersRound,
    Wrench,
} from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Navigation groups of the main menu, filtered by the user's permissions
 * (UI convenience only: the backend authorizes every route). Each module adds
 * its items here.
 */
export function useNavigation() {
    const { can } = usePermissions();

    // Items of Configuración. Agenda is added here when that module exists.
    const settingsChildren = (): NavItem[] => [
        { title: trans('ui.nav.business'), href: route('business.edit', undefined, false), icon: Building2, permission: 'settings.business' },
        {
            title: trans('ui.nav.devices'),
            href: route('catalog.types.index', undefined, false),
            match: '/settings/devices',
            icon: MonitorSmartphone,
            permission: 'settings.workshop',
        },
        {
            title: trans('ui.nav.workshop'),
            href: route('workshop-settings.edit', undefined, false),
            icon: Wrench,
            permission: 'settings.workshop',
        },
        { title: trans('ui.nav.modules'), href: route('modules.index', undefined, false), icon: Blocks, permission: 'settings.modules' },
    ];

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
                // Main operation: Agenda, etc. are added here when those modules exist.
                label: trans('ui.nav.operation'),
                items: visible([
                    {
                        title: trans('ui.nav.work_orders'),
                        href: route('work-orders.index', undefined, false),
                        icon: ClipboardList,
                        permission: 'work_orders.view',
                    },
                    {
                        title: trans('ui.nav.new_intake'),
                        href: route('work-orders.create', undefined, false),
                        icon: CirclePlus,
                        permission: 'work_orders.create',
                    },
                    { title: trans('ui.nav.clients'), href: route('clients.index', undefined, false), icon: UsersRound, permission: 'clients.view' },
                    {
                        title: trans('ui.nav.devices'),
                        href: route('devices.index', undefined, false),
                        icon: Smartphone,
                        permission: 'work_orders.view',
                    },
                ]),
            },
            {
                label: trans('ui.nav.administration'),
                items: visible([
                    { title: trans('ui.nav.users'), href: route('users.index', undefined, false), icon: Users, permission: 'users.view' },
                    { title: trans('ui.nav.roles'), href: route('roles.index', undefined, false), icon: ShieldCheck, permission: 'roles.view' },
                    {
                        key: 'settings',
                        title: trans('ui.nav.settings'),
                        // The entry points to the first screen the user may open.
                        href: settingsChildren().find((child) => allowed(child.permission))?.href ?? '',
                        icon: Settings,
                        anyPermission: settingsChildren().flatMap((child) => child.permission ?? []) as string[],
                        children: settingsChildren(),
                    },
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
