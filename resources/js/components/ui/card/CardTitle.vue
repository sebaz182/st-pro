<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = withDefaults(
    defineProps<{
        class?: HTMLAttributes['class'];
        /** Heading level of the title (h3 by default). */
        as?: 'h2' | 'h3' | 'h4';
    }>(),
    { as: 'h3' },
);
</script>

<template>
    <component :is="props.as" :class="cn('text-2xl font-semibold leading-none tracking-tight', props.class)">
        <slot />
    </component>
</template>
