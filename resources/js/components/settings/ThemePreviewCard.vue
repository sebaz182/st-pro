<script setup lang="ts">
import ThemeMiniPanel from '@/components/settings/ThemeMiniPanel.vue';
import { NEUTRAL_DARK, NEUTRAL_LIGHT } from '@/lib/themeDefaults';
import type { ThemeVariables, UserTheme } from '@/types';
import { computed } from 'vue';

const props = defineProps<{
    mode: UserTheme;
    brandLight: ThemeVariables | null;
    brandDark: ThemeVariables | null;
    /** Variables of the company theme, or null when it is off. */
    company: ThemeVariables | null;
    companyBase: 'light' | 'dark' | null;
    name: string;
    logoUrl: string | null;
}>();

const light = computed<ThemeVariables>(() => ({ ...NEUTRAL_LIGHT, ...props.brandLight }));
const dark = computed<ThemeVariables>(() => ({ ...NEUTRAL_DARK, ...props.brandDark }));
const brand = computed<ThemeVariables | null>(() =>
    props.company ? { ...(props.companyBase === 'dark' ? NEUTRAL_DARK : NEUTRAL_LIGHT), ...props.company } : null,
);
</script>

<template>
    <div>
        <ThemeMiniPanel v-if="mode === 'light'" :variables="light" :name="name" :logo-url="logoUrl" />
        <ThemeMiniPanel v-else-if="mode === 'dark'" :variables="dark" :name="name" :logo-url="logoUrl" />

        <!-- Follows the system: light panel with the dark one on the lower right half. -->
        <div v-else-if="mode === 'system'" class="grid h-full">
            <ThemeMiniPanel class="col-start-1 row-start-1" :variables="light" :name="name" :logo-url="logoUrl" />
            <div class="pointer-events-none col-start-1 row-start-1 [clip-path:polygon(100%_0,100%_100%,0_100%)]" aria-hidden="true">
                <ThemeMiniPanel :variables="dark" :name="name" :logo-url="logoUrl" />
            </div>
        </div>

        <ThemeMiniPanel v-else-if="brand" :variables="brand" :name="name" :logo-url="logoUrl" />
        <div
            v-else
            class="flex h-full min-h-44 items-center justify-center rounded-md border border-dashed p-3 text-center text-xs text-muted-foreground"
        >
            {{ $t('settings.preview.company_off') }}
        </div>
    </div>
</template>
