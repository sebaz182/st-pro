<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

// Business logo when there is one; otherwise the neutral symbol (a wrench on a rounded square).
// Size it by height (e.g. `h-8 w-auto`). The logo is uploaded in Configuración > Negocio.
defineOptions({
    inheritAttrs: false,
});

const page = usePage();
</script>

<template>
    <img v-if="page.props.brand?.logo_url" :src="page.props.brand.logo_url" :alt="page.props.name" v-bind="$attrs" />
    <svg v-else viewBox="0 0 32 32" role="img" :aria-label="page.props.name" v-bind="$attrs">
        <rect width="32" height="32" rx="7" class="fill-primary" />
        <path
            transform="translate(4 4)"
            d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"
            fill="none"
            class="stroke-primary-foreground"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
