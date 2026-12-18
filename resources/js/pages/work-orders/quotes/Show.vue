<script setup lang="ts">
// Placeholder: the sent quote screen is built by frontend-ux (docs/modulos/presupuestos.md 9.3).
import { Head } from '@inertiajs/vue3';

defineProps<{
    quote: { id: number; code: string | null };
}>();
</script>

<template>
    <Head :title="quote.code ?? ''" />
    <div class="p-4">{{ quote.code }}</div>
</template>
