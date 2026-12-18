<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { quoteStatusVariant } from '@/lib/quotes';
import type { QuoteStatus } from '@/types';
import { computed } from 'vue';

const props = defineProps<{ status: QuoteStatus; label: string; expired?: boolean }>();

// A sent quote past its validity is shown as expired even before the server marks it.
const showExpired = computed(() => props.status === 'sent' && props.expired === true);
</script>

<template>
    <Badge :variant="quoteStatusVariant(status, expired)">{{ showExpired ? $t('quotes.statuses.expired') : label }}</Badge>
</template>
