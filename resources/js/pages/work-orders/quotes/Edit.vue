<script setup lang="ts">
// Placeholder: the editor is built by frontend-ux (docs/modulos/presupuestos.md 9.2).
import { Head } from '@inertiajs/vue3';

defineProps<{
    quote: { id: number; code: string | null };
}>();
</script>

<template>
    <Head :title="$t('quotes.draft_label')" />
    <div class="p-4">{{ quote.code ?? $t('quotes.draft_label') }}</div>
</template>
