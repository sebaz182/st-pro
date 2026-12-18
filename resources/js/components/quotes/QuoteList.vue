<script setup lang="ts">
import QuoteStatusBadge from '@/components/quotes/QuoteStatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDay } from '@/composables/useFormat';
import { formatMoney } from '@/lib/quotes';
import type { QuoteData } from '@/types';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Copy, Eye, FileText, Pencil, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    quotes: QuoteData[];
    /** Public link of the work order (the client answers there), when there is one. */
    publicLink: string | null;
    canDiscard: boolean;
}>();

const emit = defineEmits<{ discard: [quote: QuoteData]; copy: [] }>();

const current = computed(() => props.quotes.filter((quote) => quote.status !== 'superseded'));
const replaced = computed(() => props.quotes.filter((quote) => quote.status === 'superseded'));

/** "Aceptado · En el mostrador · 18/12/26, 14:30 · Registró Ana". */
function decisionText(quote: QuoteData): string | null {
    if (!quote.decided_at) {
        return null;
    }

    return [
        quote.status_label,
        quote.decision_channel_label,
        formatDateTime(quote.decided_at),
        quote.decided_by ? trans('quotes.card.registered_by', { name: quote.decided_by }) : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

const hasAmount = (quote: QuoteData) => quote.status !== 'draft' || Number(quote.total) > 0;
</script>

<template>
    <div class="grid gap-3">
        <ul v-if="current.length > 0" class="grid gap-3">
            <li v-for="quote in current" :key="quote.id" class="grid gap-2 rounded-lg border p-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ quote.code ?? $t('quotes.draft_label') }}</span>
                    <Badge v-if="quote.kind === 'extension'" variant="outline">{{ quote.kind_label }}</Badge>
                    <Badge v-if="quote.revision > 1" variant="outline">{{ $t('quotes.card.revision', { number: String(quote.revision) }) }}</Badge>
                    <QuoteStatusBadge :status="quote.status" :label="quote.status_label" :expired="quote.expired" />
                    <Badge v-if="quote.accepted_late" variant="warning">{{ $t('quotes.card.late') }}</Badge>
                </div>

                <p v-if="hasAmount(quote)" class="flex flex-wrap gap-x-4 gap-y-0.5">
                    <span>
                        <span class="text-muted-foreground">{{ $t('quotes.totals.total') }}:</span>
                        <span class="font-medium tabular-nums"> {{ formatMoney(quote.total) }}</span>
                    </span>
                    <span v-if="Number(quote.deduction_amount) > 0">
                        <span class="text-muted-foreground">{{ $t('quotes.totals.amount_due') }}:</span>
                        <span class="font-medium tabular-nums"> {{ formatMoney(quote.amount_due) }}</span>
                    </span>
                </p>
                <p v-else class="text-muted-foreground">{{ $t('quotes.card.draft_hint') }}</p>

                <p v-if="quote.status === 'sent' && quote.valid_until" class="text-muted-foreground">
                    <template v-if="quote.expired">{{ $t('quotes.card.expired_on', { date: formatDay(quote.valid_until) ?? '' }) }}</template>
                    <template v-else>{{ $t('quotes.card.valid_until', { date: formatDay(quote.valid_until) ?? '' }) }}</template>
                    <template v-if="quote.estimated_delivery_on">
                        · {{ $t('quotes.card.delivery', { date: formatDay(quote.estimated_delivery_on) ?? '' }) }}
                    </template>
                </p>

                <p v-if="decisionText(quote)" class="text-muted-foreground">{{ decisionText(quote) }}</p>
                <p v-if="quote.rejection_reason" class="whitespace-pre-line break-words text-muted-foreground">
                    {{ $t('quotes.card.reason', { reason: quote.rejection_reason }) }}
                </p>

                <div class="flex flex-wrap gap-2">
                    <Button v-if="quote.status !== 'draft'" variant="outline" size="sm" as-child>
                        <Link :href="quote.urls.show"><Eye aria-hidden="true" />{{ $t('quotes.card.view') }}</Link>
                    </Button>
                    <Button v-if="quote.urls.pdf" variant="outline" size="sm" as-child>
                        <a
                            :href="quote.urls.pdf"
                            target="_blank"
                            rel="noopener"
                            :aria-label="$t('quotes.card.pdf_label', { code: quote.code ?? '' })"
                        >
                            <FileText aria-hidden="true" />{{ $t('quotes.card.pdf') }}
                        </a>
                    </Button>
                    <Button v-if="quote.status === 'sent' && !quote.expired && publicLink" variant="outline" size="sm" @click="emit('copy')">
                        <Copy aria-hidden="true" />{{ $t('quotes.card.copy_link') }}
                    </Button>
                    <Button v-if="quote.status === 'draft' && quote.urls.edit" variant="outline" size="sm" as-child>
                        <Link :href="quote.urls.edit"><Pencil aria-hidden="true" />{{ $t('quotes.card.edit') }}</Link>
                    </Button>
                    <Button
                        v-if="quote.status === 'draft' && canDiscard"
                        variant="outline"
                        size="sm"
                        class="text-destructive hover:text-destructive dark:text-red-400"
                        @click="emit('discard', quote)"
                    >
                        <Trash2 aria-hidden="true" />{{ $t('quotes.card.discard') }}
                    </Button>
                </div>
            </li>
        </ul>

        <details v-if="replaced.length > 0" class="rounded-lg border p-3 text-sm">
            <summary class="cursor-pointer font-medium">{{ $t('quotes.card.replaced', { count: String(replaced.length) }) }}</summary>
            <ul class="mt-2 grid gap-2">
                <li v-for="quote in replaced" :key="quote.id" class="flex flex-wrap items-center justify-between gap-2">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ quote.code }}</span>
                        <QuoteStatusBadge :status="quote.status" :label="quote.status_label" />
                        <span class="tabular-nums text-muted-foreground">{{ formatMoney(quote.total) }}</span>
                    </span>
                    <span class="flex gap-2">
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="quote.urls.show"><Eye aria-hidden="true" />{{ $t('quotes.card.view') }}</Link>
                        </Button>
                        <Button v-if="quote.urls.pdf" variant="ghost" size="sm" as-child>
                            <a
                                :href="quote.urls.pdf"
                                target="_blank"
                                rel="noopener"
                                :aria-label="$t('quotes.card.pdf_label', { code: quote.code ?? '' })"
                            >
                                <FileText aria-hidden="true" />{{ $t('quotes.card.pdf') }}
                            </a>
                        </Button>
                    </span>
                </li>
            </ul>
        </details>
    </div>
</template>
