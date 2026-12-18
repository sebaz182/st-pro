<script setup lang="ts">
import QuoteDecisionDialog from '@/components/quotes/QuoteDecisionDialog.vue';
import QuoteStatusBadge from '@/components/quotes/QuoteStatusBadge.vue';
import QuoteTotals from '@/components/quotes/QuoteTotals.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime, formatDay } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney, formatQuantity, toCents } from '@/lib/quotes';
import type { BreadcrumbItem, QuoteData, QuoteOption, QuoteWorkOrderSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { CircleCheck, Copy, Download, FileText, RotateCcw } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    work_order: QuoteWorkOrderSummary;
    quote: QuoteData;
    channels: QuoteOption[];
    prices_text: string | null;
    urls: { back: string; accept: string; reject: string; revise: string; pdf: string; pdf_download: string; public_link: string | null };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: props.work_order.code, href: props.urls.back },
    { title: props.quote.code ?? trans('quotes.draft_label'), href: props.quote.urls.show },
]);

const decisionOpen = ref(false);
const busy = ref(false);

function revise(): void {
    router.post(props.urls.revise, {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}

async function copyLink(): Promise<void> {
    if (!props.urls.public_link) {
        return;
    }

    try {
        await navigator.clipboard.writeText(props.urls.public_link);
        toast.success(trans('work_orders.show.link_copied'));
    } catch {
        toast.error(trans('work_orders.show.link_copy_error'));
    }
}

const cents = (amount: string) => toCents(amount) ?? 0n;

const decision = computed(() => {
    if (!props.quote.decided_at) {
        return null;
    }

    return [
        props.quote.decision_channel_label,
        formatDateTime(props.quote.decided_at),
        props.quote.decided_by ? trans('quotes.card.registered_by', { name: props.quote.decided_by }) : null,
    ]
        .filter(Boolean)
        .join(' · ');
});
</script>

<template>
    <Head :title="quote.code ?? $t('quotes.draft_label')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:gap-6 md:p-6">
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ quote.code }}</h1>
                    <Badge v-if="quote.kind === 'extension'" variant="outline">{{ quote.kind_label }}</Badge>
                    <Badge v-if="quote.revision > 1" variant="outline">{{ $t('quotes.card.revision', { number: String(quote.revision) }) }}</Badge>
                    <QuoteStatusBadge :status="quote.status" :label="quote.status_label" :expired="quote.expired" />
                    <Badge v-if="quote.accepted_late" variant="warning">{{ $t('quotes.card.late') }}</Badge>
                </div>
                <p class="text-sm text-muted-foreground">
                    <Link :href="work_order.url" class="font-medium text-foreground underline-offset-4 hover:underline focus-visible:underline">{{
                        work_order.code
                    }}</Link>
                    · {{ work_order.client }}<template v-if="work_order.device"> · {{ work_order.device }}</template>
                </p>
                <p v-if="quote.sent_at" class="text-sm text-muted-foreground">
                    {{ $t('quotes.show.sent', { date: formatDateTime(quote.sent_at) ?? '', name: quote.sent_by ?? '-' }) }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2" role="toolbar" :aria-label="$t('quotes.show.actions')">
                <Button v-if="quote.can.accept" @click="decisionOpen = true"
                    ><CircleCheck aria-hidden="true" />{{ $t('quotes.actions.decide') }}</Button
                >
                <Button v-if="quote.can.revise" variant="outline" :disabled="busy" @click="revise">
                    <RotateCcw aria-hidden="true" />{{ $t('quotes.actions.revise') }}
                </Button>
                <Button variant="outline" as-child>
                    <a :href="urls.pdf" target="_blank" rel="noopener"><FileText aria-hidden="true" />{{ $t('quotes.show.pdf') }}</a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="urls.pdf_download"><Download aria-hidden="true" />{{ $t('quotes.show.download') }}</a>
                </Button>
                <Button v-if="urls.public_link" variant="outline" @click="copyLink"
                    ><Copy aria-hidden="true" />{{ $t('quotes.card.copy_link') }}</Button
                >
                <Button variant="ghost" as-child>
                    <Link :href="urls.back">{{ $t('quotes.show.back') }}</Link>
                </Button>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.lines') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <!-- Narrow screens -->
                    <ul class="divide-y rounded-md border md:hidden">
                        <li v-for="line in quote.lines" :key="line.id" class="grid gap-1 p-3 text-sm">
                            <p class="font-medium">{{ line.description }}</p>
                            <p class="text-xs text-muted-foreground">{{ line.kind_label }}</p>
                            <p class="flex justify-between gap-3 tabular-nums">
                                <span class="text-muted-foreground">{{ formatQuantity(line.quantity) }} x {{ formatMoney(line.unit_price) }}</span>
                                <span class="font-semibold">{{ formatMoney(line.line_total) }}</span>
                            </p>
                        </li>
                    </ul>
                    <!-- Wide screens -->
                    <table class="hidden w-full text-sm md:table">
                        <caption class="sr-only">
                            {{
                                $t('quotes.editor.lines')
                            }}
                        </caption>
                        <thead>
                            <tr class="border-b text-left text-muted-foreground">
                                <th scope="col" class="py-2 pr-3 font-medium">{{ $t('quotes.editor.line_description') }}</th>
                                <th scope="col" class="px-3 py-2 text-right font-medium">{{ $t('quotes.editor.line_quantity') }}</th>
                                <th scope="col" class="px-3 py-2 text-right font-medium">{{ $t('quotes.editor.line_price') }}</th>
                                <th scope="col" class="py-2 pl-3 text-right font-medium">{{ $t('quotes.editor.line_amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in quote.lines" :key="line.id" class="border-b last:border-0">
                                <td class="py-2 pr-3">
                                    <p class="font-medium">{{ line.description }}</p>
                                    <p class="text-xs text-muted-foreground">{{ line.kind_label }}</p>
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ formatQuantity(line.quantity) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ formatMoney(line.unit_price) }}</td>
                                <td class="py-2 pl-3 text-right font-medium tabular-nums">{{ formatMoney(line.line_total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <div class="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.totals') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-3">
                        <QuoteTotals
                            :subtotal="cents(quote.subtotal)"
                            :vat="cents(quote.vat_amount)"
                            :total="cents(quote.total)"
                            :deduction="cents(quote.deduction_amount)"
                            :due="cents(quote.amount_due)"
                            :vat-mode="quote.vat_mode"
                            :vat-rate="quote.vat_rate"
                        />
                        <p v-if="prices_text" class="text-xs text-muted-foreground">{{ prices_text }}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2" class="text-base">{{ $t('quotes.show.details') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-3 text-sm">
                        <div v-if="quote.valid_until">
                            <p class="text-muted-foreground">{{ $t('quotes.show.valid_until') }}</p>
                            <p>
                                {{ formatDay(quote.valid_until) }}
                                <Badge v-if="quote.status === 'sent' && quote.expired" variant="destructive">{{
                                    $t('quotes.statuses.expired')
                                }}</Badge>
                            </p>
                        </div>
                        <div v-if="quote.estimated_delivery_on">
                            <p class="text-muted-foreground">{{ $t('quotes.show.delivery') }}</p>
                            <p>{{ formatDay(quote.estimated_delivery_on) }}</p>
                        </div>
                        <div v-if="decision">
                            <p class="text-muted-foreground">{{ $t('quotes.show.answer') }}</p>
                            <p>{{ quote.status_label }} · {{ decision }}</p>
                            <p v-if="quote.rejection_reason" class="whitespace-pre-line break-words text-muted-foreground">
                                {{ $t('quotes.card.reason', { reason: quote.rejection_reason }) }}
                            </p>
                        </div>
                        <div v-if="quote.notes_for_client">
                            <p class="text-muted-foreground">{{ $t('quotes.show.notes') }}</p>
                            <p class="whitespace-pre-line break-words">{{ quote.notes_for_client }}</p>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>

        <QuoteDecisionDialog
            v-if="quote.can.accept"
            v-model:open="decisionOpen"
            :code="quote.code ?? ''"
            :total="quote.total"
            :amount-due="quote.amount_due"
            :expired="quote.expired"
            :channels="channels"
            :accept-url="urls.accept"
            :reject-url="urls.reject"
        />
    </AppLayout>
</template>
