<script setup lang="ts">
import { formatCents, formatRate } from '@/lib/quotes';
import type { VatMode } from '@/types';

/** Subtotal, VAT, total, deduction and amount due. Amounts in cents. */
defineProps<{
    subtotal: bigint;
    vat: bigint;
    total: bigint;
    deduction: bigint;
    due: bigint;
    vatMode: VatMode;
    vatRate: string | null;
}>();
</script>

<template>
    <dl class="grid gap-1.5 text-sm">
        <template v-if="vatMode === 'itemized'">
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.subtotal') }}</dt>
                <dd class="tabular-nums">{{ formatCents(subtotal) }}</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.vat', { rate: formatRate(vatRate) }) }}</dt>
                <dd class="tabular-nums">{{ formatCents(vat) }}</dd>
            </div>
        </template>
        <div class="flex justify-between gap-4" :class="{ 'text-base font-semibold': deduction <= 0n }">
            <dt :class="deduction > 0n ? 'text-muted-foreground' : ''">{{ $t('quotes.totals.total') }}</dt>
            <dd class="tabular-nums">{{ formatCents(total) }}</dd>
        </div>
        <template v-if="deduction > 0n">
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.deduction') }}</dt>
                <dd class="tabular-nums">- {{ formatCents(deduction) }}</dd>
            </div>
            <div class="flex justify-between gap-4 border-t pt-1.5 text-base font-semibold">
                <dt>{{ $t('quotes.totals.amount_due') }}</dt>
                <dd class="tabular-nums">{{ formatCents(due) }}</dd>
            </div>
        </template>
    </dl>
</template>
