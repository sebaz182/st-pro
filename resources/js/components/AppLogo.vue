<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AppLogotype from '@/components/AppLogotype.vue';

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <!-- The symbol stays visible when the sidebar is collapsed; the logotype is hidden with the rest of the text. -->
    <!-- Collapsed, the menu button is 2rem wide: the symbol shrinks to fit instead of being clipped. -->
    <div class="flex h-8 w-[2.4rem] shrink-0 items-center justify-center group-data-[collapsible=icon]:w-8 group-data-[collapsible=icon]:px-0.5">
        <AppLogoIcon class="h-auto w-full object-contain" />
    </div>
    <div class="ml-1 flex min-w-0 flex-1 items-center">
        <AppLogotype class="h-4 w-auto max-w-full object-contain object-left" />
    </div>
</template>
