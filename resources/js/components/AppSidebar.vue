<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useNavigation } from '@/composables/useNavigation';
import { Link, usePage } from '@inertiajs/vue3';
import AppLogo from './AppLogo.vue';

// Groups and items are filtered by the user's permissions (UI convenience only).
const { groups } = useNavigation();
const page = usePage();
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <nav :aria-label="$t('ui.nav.menu')" class="flex flex-col gap-2">
                <NavMain v-for="group in groups" :key="group.label" :label="group.label" :items="group.items" />
            </nav>
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
            <p
                v-if="page.props.app.version"
                class="px-2 text-center text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
                data-app-version
            >
                {{ $t('ui.version', { version: page.props.app.version }) }}
            </p>
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
