<script setup lang="ts">
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { isActiveUrl } from '@/composables/useNavigation';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps<{
    label: string;
    items: NavItem[];
}>();

const page = usePage();

/**
 * An item is the current page on its own URL and below it, unless a sub-item or
 * another item of the group with a longer, matching URL is a better match.
 */
const isActive = (item: NavItem): boolean => {
    if (!isActiveUrl(page.url, item.href)) {
        return false;
    }

    // The parent of a sub-menu is not highlighted when one of its sub-items is the current page.
    if (item.children?.some((child) => isActiveUrl(page.url, child.match ?? child.href))) {
        return false;
    }

    const others = [...props.items, ...props.items.flatMap((other) => other.children ?? [])];

    return !others.some((other) => other !== item && other.href.length > item.href.length && isActiveUrl(page.url, other.href));
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ label }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.href">
                <SidebarMenuButton as-child :is-active="isActive(item)" :tooltip="item.title">
                    <Link :href="item.href" :aria-current="isActive(item) ? 'page' : undefined">
                        <component :is="item.icon" v-if="item.icon" aria-hidden="true" />
                        <span>{{ item.title }}</span>
                        <span
                            v-if="item.badge && item.badge > 0"
                            class="ml-auto rounded-full bg-primary px-1.5 text-xs font-medium tabular-nums text-primary-foreground group-data-[collapsible=icon]:hidden"
                            data-nav-badge
                        >
                            {{ item.badge > 99 ? '99+' : item.badge }}
                            <span class="sr-only">{{ item.badge_label ?? $t('ui.nav.badge_label') }}</span>
                        </span>
                    </Link>
                </SidebarMenuButton>
                <SidebarMenuSub v-if="item.children && item.children.length > 0">
                    <SidebarMenuSubItem v-for="child in item.children" :key="child.href">
                        <SidebarMenuSubButton as-child :is-active="isActiveUrl(page.url, child.match ?? child.href)">
                            <Link :href="child.href" :aria-current="isActiveUrl(page.url, child.match ?? child.href) ? 'page' : undefined">
                                <component :is="child.icon" v-if="child.icon" aria-hidden="true" />
                                <span>{{ child.title }}</span>
                            </Link>
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                </SidebarMenuSub>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
