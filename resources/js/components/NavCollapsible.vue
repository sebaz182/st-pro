<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarMenuButton, SidebarMenuItem, SidebarMenuSub, SidebarMenuSubButton, SidebarMenuSubItem, useSidebar } from '@/components/ui/sidebar';
import { isActiveUrl } from '@/composables/useNavigation';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    item: NavItem;
}>();

const page = usePage();
const { state, isMobile } = useSidebar();

const children = computed(() => props.item.children ?? []);
const key = computed(() => props.item.key ?? props.item.title);
const storageKey = computed(() => `st-pro.nav.${key.value}`);
const contentId = computed(() => `nav-sub-${key.value.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`);

const isChildActive = (child: NavItem): boolean => isActiveUrl(page.url, child.match ?? child.href);
const hasActiveChild = computed(() => children.value.some(isChildActive));

const remembered = (): boolean => {
    try {
        return window.localStorage.getItem(storageKey.value) === '1';
    } catch {
        return false;
    }
};

// Closed by default; open when it was left open or when the current page is one of its items.
const open = ref(remembered() || hasActiveChild.value);

watch(open, (value) => {
    try {
        window.localStorage.setItem(storageKey.value, value ? '1' : '0');
    } catch {
        // Remembering the state is a convenience only.
    }
});

watch(hasActiveChild, (value) => {
    if (value) {
        open.value = true;
    }
});

// With the sidebar collapsed to icons the items go in a floating menu.
const floating = computed(() => state.value === 'collapsed' && !isMobile.value);
</script>

<template>
    <SidebarMenuItem>
        <DropdownMenu v-if="floating">
            <DropdownMenuTrigger as-child>
                <SidebarMenuButton :is-active="hasActiveChild" :tooltip="item.title" :data-nav-group="key">
                    <component :is="item.icon" v-if="item.icon" aria-hidden="true" />
                    <span>{{ item.title }}</span>
                </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent side="right" align="start" class="min-w-48">
                <DropdownMenuLabel>{{ item.title }}</DropdownMenuLabel>
                <DropdownMenuItem v-for="child in children" :key="child.href" as-child>
                    <Link :href="child.href" :aria-current="isChildActive(child) ? 'page' : undefined">
                        <component :is="child.icon" v-if="child.icon" aria-hidden="true" />
                        <span>{{ child.title }}</span>
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <Collapsible v-else v-model:open="open" class="group/collapsible">
            <CollapsibleTrigger as-child>
                <SidebarMenuButton :is-active="hasActiveChild && !open" :tooltip="item.title" :aria-controls="contentId" :data-nav-group="key">
                    <component :is="item.icon" v-if="item.icon" aria-hidden="true" />
                    <span>{{ item.title }}</span>
                    <ChevronRight
                        class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                        aria-hidden="true"
                    />
                </SidebarMenuButton>
            </CollapsibleTrigger>
            <CollapsibleContent :id="contentId">
                <SidebarMenuSub>
                    <SidebarMenuSubItem v-for="child in children" :key="child.href">
                        <SidebarMenuSubButton as-child :is-active="isChildActive(child)">
                            <Link :href="child.href" :aria-current="isChildActive(child) ? 'page' : undefined">
                                <component :is="child.icon" v-if="child.icon" aria-hidden="true" />
                                <span>{{ child.title }}</span>
                            </Link>
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                </SidebarMenuSub>
            </CollapsibleContent>
        </Collapsible>
    </SidebarMenuItem>
</template>
