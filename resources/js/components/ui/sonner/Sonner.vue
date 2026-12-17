<script setup lang="ts">
import { useMutationObserver } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { Toaster as Sonner } from 'vue-sonner';


// Follow the light / dark class that useAppearance sets on <html>.
const isDark = () => typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
const theme = ref<'light' | 'dark'>(isDark() ? 'dark' : 'light');

if (typeof document !== 'undefined') {
    useMutationObserver(
        document.documentElement,
        () => {
            theme.value = isDark() ? 'dark' : 'light';
        },
        { attributes: true, attributeFilter: ['class'] },
    );
}
</script>

<template>
    <Sonner
        class="toaster group"
        position="top-right"
        rich-colors
        close-button
        :theme="theme"
        :container-aria-label="trans('ui.common.notifications')"
    />
</template>
