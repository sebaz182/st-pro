<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

// Name of the system as text. `variant="white"` forces white (for always-dark panels).
defineOptions({
    inheritAttrs: false,
});

withDefaults(defineProps<{ variant?: 'auto' | 'white' }>(), { variant: 'auto' });

const page = usePage();
</script>

<template>
    <span
        class="flex items-center truncate text-base font-semibold leading-none"
        :class="variant === 'white' ? 'text-white' : 'text-foreground'"
        v-bind="$attrs"
        >{{ page.props.name }}</span
    >
</template>
