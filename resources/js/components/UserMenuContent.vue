<script setup lang="ts">
import UserInfo from '@/components/UserInfo.vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { usePwaInstall } from '@/composables/usePwaInstall';
import type { AuthUser, UserTheme } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { Download, LogOut, Settings } from 'lucide-vue-next';
import { computed } from 'vue';

interface Props {
    user: AuthUser;
}

defineProps<Props>();

const page = usePage();
const { theme, setTheme } = useAppearance();
const { canInstall, install } = usePwaInstall();

// The menu closes first so the iOS steps dialog does not fight it for focus.
function onInstall(): void {
    setTimeout(() => void install(), 0);
}

// Quick access to the theme: the company theme only shows up when the business switched it on.
const themes = computed<UserTheme[]>(() => (page.props.brand?.theme_enabled ? ['light', 'dark', 'system', 'brand'] : ['light', 'dark', 'system']));

function onTheme(value: string): void {
    if (value !== theme.value) {
        setTheme(value as UserTheme);
    }
}
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full" :href="route('profile.edit')" as="button">
                <Settings class="mr-2 h-4 w-4" aria-hidden="true" />
                {{ $t('ui.nav.settings') }}
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="canInstall" @select="onInstall">
            <Download class="mr-2 h-4 w-4" aria-hidden="true" />
            {{ $t('ui.nav.install_app') }}
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuLabel class="text-xs font-normal text-muted-foreground">{{ $t('ui.nav.theme') }}</DropdownMenuLabel>
    <DropdownMenuRadioGroup :model-value="theme" @update:model-value="onTheme">
        <DropdownMenuRadioItem v-for="value in themes" :key="value" :value="value">
            {{ $t(`business.themes.${value}`) }}
        </DropdownMenuRadioItem>
    </DropdownMenuRadioGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link class="block w-full" method="post" :href="route('logout')" as="button">
            <LogOut class="mr-2 h-4 w-4" aria-hidden="true" />
            {{ $t('ui.nav.logout') }}
        </Link>
    </DropdownMenuItem>
</template>
