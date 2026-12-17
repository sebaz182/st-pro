<script setup lang="ts">
import type { ThemeVariables } from '@/types';
import { computed } from 'vue';

/**
 * Small decorative sample of the interface (menu, button, card, table, notice
 * and PDF header) painted with the given variables. They are applied with
 * `style` on this container only, so nothing leaks to the rest of the page.
 */
const props = defineProps<{
    variables: ThemeVariables;
    name: string;
    logoUrl: string | null;
}>();

const style = computed(() => props.variables);
</script>

<template>
    <div
        class="flex h-full min-h-44 overflow-hidden rounded-md border border-border bg-background text-[10px] leading-tight text-foreground"
        :style="style"
    >
        <div class="flex w-1/3 shrink-0 flex-col gap-1.5 border-r border-sidebar-border bg-sidebar p-2 text-sidebar-foreground">
            <div class="flex items-center gap-1 font-semibold">
                <img v-if="logoUrl" :src="logoUrl" alt="" class="size-4 object-contain" />
                <span v-else class="size-4 shrink-0 rounded bg-sidebar-primary" />
                <span class="truncate">{{ name }}</span>
            </div>
            <div class="rounded bg-sidebar-accent px-1.5 py-1 text-sidebar-accent-foreground">{{ $t('settings.preview.menu_active') }}</div>
            <div class="px-1.5 py-0.5">{{ $t('settings.preview.menu_item') }}</div>
            <div class="px-1.5 py-0.5">{{ $t('settings.preview.menu_item_2') }}</div>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-1.5 p-2">
            <div class="flex items-center justify-between gap-1">
                <span class="truncate text-xs font-semibold">{{ $t('settings.preview.title') }}</span>
                <span class="shrink-0 rounded bg-primary px-1.5 py-0.5 font-medium text-primary-foreground">{{ $t('settings.preview.button') }}</span>
            </div>

            <div class="rounded border border-border bg-card p-1.5 text-card-foreground">
                <div class="mb-1 font-medium">{{ $t('settings.preview.card') }}</div>
                <div class="grid grid-cols-[1fr_auto] gap-x-2 gap-y-0.5">
                    <span class="border-b border-border pb-0.5 text-muted-foreground">{{ $t('settings.preview.table_head') }}</span>
                    <span class="border-b border-border pb-0.5 text-muted-foreground">{{ $t('settings.preview.table_state') }}</span>
                    <span>{{ $t('settings.preview.table_row') }}</span>
                    <span class="text-primary">{{ $t('settings.preview.table_value') }}</span>
                </div>
            </div>

            <div class="rounded border border-destructive/50 bg-destructive/10 px-1.5 py-1 text-destructive">{{ $t('settings.preview.notice') }}</div>

            <!-- PDFs and mails are always printed on white, with the brand color. -->
            <div
                class="mt-auto flex items-center gap-1 rounded border border-b-2 border-border border-b-primary bg-white px-1.5 py-1 text-neutral-900"
            >
                <img v-if="logoUrl" :src="logoUrl" alt="" class="size-4 object-contain" />
                <span class="truncate font-semibold">{{ name }}</span>
                <span class="ml-auto shrink-0 text-neutral-500">{{ $t('settings.preview.pdf') }}</span>
            </div>
        </div>
    </div>
</template>
