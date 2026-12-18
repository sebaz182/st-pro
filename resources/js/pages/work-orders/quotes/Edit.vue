<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import QuoteLinesEditor from '@/components/quotes/QuoteLinesEditor.vue';
import QuoteTotals from '@/components/quotes/QuoteTotals.vue';
import SendQuoteDialog from '@/components/quotes/SendQuoteDialog.vue';
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useQuoteTotals } from '@/composables/useQuoteTotals';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatCents, formatRate, normalizeAmount, plainAmount, toCents } from '@/lib/quotes';
import type { BreadcrumbItem, QuoteData, QuoteFormLine, QuoteOption, QuoteWorkOrderSummary, VatMode } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Eye, FilePenLine, Info, LoaderCircle, Save, Send, Trash2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    work_order: QuoteWorkOrderSummary & { diagnosis: string | null; diagnosis_fee: string | number | null };
    quote: QuoteData;
    options: { line_kinds: QuoteOption[]; vat_modes: QuoteOption[]; vat_rates: string[]; max_lines: number };
    prices_text: string;
    public_decision: boolean;
    defaults: {
        today: string;
        valid_until: string;
        max_valid_until: string;
        estimated_delivery_on: string | null;
        vat_mode: VatMode;
        vat_rate: string;
    };
    urls: { back: string; update: string; send: string; preview: string; discard: string };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: props.work_order.code, href: props.urls.back },
    { title: trans('quotes.draft_label'), href: props.quote.urls.edit ?? props.urls.back },
]);

// ---- Form ----
let uid = 0;

function toFormLine(line: { kind: QuoteFormLine['kind']; description: string; quantity: string; unit_price: string }): QuoteFormLine {
    uid += 1;

    return {
        uid,
        kind: line.kind,
        description: line.description,
        quantity: plainAmount(line.quantity),
        unit_price: plainAmount(line.unit_price),
    };
}

const initialLines: QuoteFormLine[] =
    (props.quote.lines ?? []).length > 0
        ? (props.quote.lines ?? []).map(toFormLine)
        : [toFormLine({ kind: 'labor', description: '', quantity: '1', unit_price: '' })];

const initialRate = props.options.vat_rates.includes(props.quote.vat_rate ?? '')
    ? (props.quote.vat_rate as string)
    : props.options.vat_rates.includes(props.defaults.vat_rate)
      ? props.defaults.vat_rate
      : (props.options.vat_rates[0] ?? '21.00');

const form = useForm({
    lines: initialLines,
    vat_mode: props.quote.vat_mode as VatMode,
    vat_rate: initialRate,
    notes_for_client: props.quote.notes_for_client ?? '',
}).transform((data) => ({
    lines: data.lines.map((line) => ({
        kind: line.kind,
        description: line.description.trim(),
        quantity: normalizeAmount(line.quantity),
        unit_price: normalizeAmount(line.unit_price),
    })),
    vat_mode: data.vat_mode,
    vat_rate: data.vat_mode === 'itemized' ? data.vat_rate : null,
    notes_for_client: data.notes_for_client,
}));

const lineErrors = computed(() => form.errors as Record<string, string>);

// ---- Totals: live while it is edited, the server's own once saved ----
const live = useQuoteTotals(
    () => form.lines,
    () => form.vat_mode,
    () => form.vat_rate,
    () => props.quote.deduction_amount,
);

const shown = computed(() => {
    if (form.isDirty) {
        return { subtotal: live.value.subtotal, vat: live.value.vat, total: live.value.total, deduction: live.value.deduction, due: live.value.due };
    }

    const cents = (amount: string) => toCents(amount) ?? 0n;

    return {
        subtotal: cents(props.quote.subtotal),
        vat: cents(props.quote.vat_amount),
        total: cents(props.quote.total),
        deduction: cents(props.quote.deduction_amount),
        due: cents(props.quote.amount_due),
    };
});

// ---- VAT notice ----
const vatDiffers = computed(
    () =>
        props.quote.vat_mode !== props.defaults.vat_mode ||
        (props.quote.vat_mode === 'itemized' && Number(props.quote.vat_rate) !== Number(props.defaults.vat_rate)),
);

const vatSummary = (mode: VatMode, rate: string | null) =>
    mode === 'itemized' ? trans('quotes.editor.vat_itemized_at', { rate: formatRate(rate) }) : trans('quotes.vat_modes.included');

// ---- Save ----
function save(): void {
    if (form.processing) {
        return;
    }

    form.put(props.urls.update, { preserveScroll: true, preserveState: true });
}

// ---- Send ----
const sendOpen = ref(false);
const sendForm = useForm({ valid_until: props.defaults.valid_until, estimated_delivery_on: props.defaults.estimated_delivery_on ?? '' });

function openSend(): void {
    sendForm.clearErrors();
    sendOpen.value = true;
}

function send(): void {
    const go = () => sendForm.post(props.urls.send, { preserveScroll: true });

    if (!form.isDirty) {
        go();

        return;
    }

    // Sending saves first: what the client gets is what is on the screen.
    form.put(props.urls.update, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: go,
        onError: () => (sendOpen.value = false),
    });
}

// ---- Discard ----
const discardOpen = ref(false);
const discarding = ref(false);

function discard(): void {
    router.delete(props.urls.discard, {
        onStart: () => (discarding.value = true),
        onFinish: () => {
            discarding.value = false;
            discardOpen.value = false;
        },
    });
}

// ---- Leaving with unsaved changes ----
const leaveOpen = ref(false);
let leaveUrl: string | null = null;
let bypass = false;

const stopBefore = router.on('before', (event) => {
    const visit = event.detail.visit;

    if (bypass || !form.isDirty || visit.method !== 'get' || visit.url.pathname === window.location.pathname) {
        return;
    }

    leaveUrl = visit.url.href;
    leaveOpen.value = true;

    return false;
});

function leave(): void {
    bypass = true;
    leaveOpen.value = false;

    if (leaveUrl) {
        router.visit(leaveUrl);
    }
}

function warnBeforeUnload(event: BeforeUnloadEvent): void {
    if (form.isDirty && !bypass) {
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('beforeunload', warnBeforeUnload));
onBeforeUnmount(() => {
    stopBefore();
    window.removeEventListener('beforeunload', warnBeforeUnload);
});
</script>

<template>
    <Head :title="$t('quotes.draft_label')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-6xl flex-col gap-4 p-4 pb-32 md:gap-6 md:p-6 md:pb-6" novalidate @submit.prevent="save">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">{{ $t('quotes.editor.title', { code: work_order.code }) }}</h1>
                <p class="text-sm text-muted-foreground">
                    {{ quote.kind === 'extension' ? $t('quotes.editor.subtitle_extension') : $t('quotes.editor.subtitle') }}
                </p>
            </div>

            <!-- Order summary -->
            <Card>
                <CardContent class="grid gap-3 pt-6 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="grid gap-0.5">
                            <Link :href="work_order.url" class="font-semibold underline-offset-4 hover:underline focus-visible:underline">{{
                                work_order.code
                            }}</Link>
                            <p class="font-medium">{{ work_order.client }}</p>
                            <p v-if="work_order.device" class="text-muted-foreground">{{ work_order.device }}</p>
                        </div>
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="urls.back"><FilePenLine aria-hidden="true" />{{ $t('quotes.editor.edit_diagnosis') }}</Link>
                        </Button>
                    </div>
                    <div>
                        <p class="text-muted-foreground">{{ $t('work_orders.show.diagnosis') }}</p>
                        <p v-if="work_order.diagnosis" class="whitespace-pre-line break-words">{{ work_order.diagnosis }}</p>
                        <p v-else class="text-amber-700 dark:text-amber-300">{{ $t('quotes.editor.diagnosis_missing') }}</p>
                    </div>
                </CardContent>
            </Card>

            <div class="grid gap-4 lg:grid-cols-3 lg:items-start">
                <div class="flex flex-col gap-4 lg:col-span-2">
                    <!-- Lines -->
                    <Card>
                        <CardHeader>
                            <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.lines') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3">
                            <p v-if="lineErrors.lines" class="text-sm text-red-600 dark:text-red-500" role="alert">{{ lineErrors.lines }}</p>
                            <QuoteLinesEditor
                                v-model:lines="form.lines"
                                :kinds="options.line_kinds"
                                :max="options.max_lines"
                                :errors="lineErrors"
                                :line-totals="live.lineTotals"
                            />
                        </CardContent>
                    </Card>

                    <!-- VAT -->
                    <Card>
                        <CardHeader>
                            <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.vat') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-4">
                            <Alert v-if="vatDiffers" variant="warning">
                                <Info aria-hidden="true" />
                                <AlertDescription>
                                    {{
                                        $t('quotes.editor.vat_differs', {
                                            quote: vatSummary(quote.vat_mode, quote.vat_rate),
                                            current: vatSummary(defaults.vat_mode, defaults.vat_rate),
                                        })
                                    }}
                                </AlertDescription>
                            </Alert>

                            <fieldset class="grid gap-2">
                                <legend class="text-sm font-medium">{{ $t('quotes.editor.vat_mode') }}</legend>
                                <RadioGroup v-model="form.vat_mode" class="grid gap-2 sm:grid-cols-2">
                                    <div v-for="mode in options.vat_modes" :key="mode.value" class="flex items-center gap-3 rounded-md border p-3">
                                        <RadioGroupItem :id="`vat-mode-${mode.value}`" :value="mode.value" />
                                        <Label :for="`vat-mode-${mode.value}`" class="flex-1 cursor-pointer">{{ mode.label }}</Label>
                                    </div>
                                </RadioGroup>
                                <p v-if="lineErrors.vat_mode" class="text-sm text-red-600 dark:text-red-500">{{ lineErrors.vat_mode }}</p>
                            </fieldset>

                            <FormField
                                v-if="form.vat_mode === 'itemized'"
                                id="quote-vat-rate"
                                :label="$t('quotes.editor.vat_rate')"
                                :error="form.errors.vat_rate"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Select v-model="form.vat_rate">
                                        <SelectTrigger
                                            id="quote-vat-rate"
                                            class="sm:max-w-48"
                                            :aria-invalid="invalid ? 'true' : undefined"
                                            :aria-describedby="describedBy"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="rate in options.vat_rates" :key="rate" :value="rate">{{
                                                formatRate(rate)
                                            }}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </template>
                            </FormField>
                            <p v-else-if="prices_text" class="text-sm text-muted-foreground">
                                {{ $t('quotes.editor.prices_text', { text: prices_text }) }}
                            </p>
                        </CardContent>
                    </Card>

                    <!-- Note -->
                    <Card>
                        <CardHeader>
                            <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.notes') }}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <FormField
                                id="quote-notes"
                                :label="$t('quotes.editor.notes_label')"
                                :help="$t('quotes.editor.notes_help')"
                                :error="form.errors.notes_for_client"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Textarea
                                        id="quote-notes"
                                        v-model="form.notes_for_client"
                                        rows="4"
                                        maxlength="2000"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                        </CardContent>
                    </Card>
                </div>

                <div class="flex flex-col gap-4 lg:sticky lg:top-4">
                    <Card>
                        <CardHeader>
                            <CardTitle as="h2" class="text-base">{{ $t('quotes.editor.totals') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3">
                            <QuoteTotals v-bind="shown" :vat-mode="form.vat_mode" :vat-rate="form.vat_rate" />
                            <p v-if="form.isDirty && !live.valid" class="text-xs text-amber-700 dark:text-amber-300" role="status">
                                {{ $t('quotes.editor.totals_invalid') }}
                            </p>
                            <p class="text-xs text-muted-foreground">{{ $t('quotes.editor.totals_help') }}</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent class="grid gap-2 pt-6">
                            <p v-if="form.isDirty" class="text-sm text-amber-700 dark:text-amber-300" role="status">
                                {{ $t('quotes.editor.unsaved') }}
                            </p>
                            <Button type="submit" class="hidden md:inline-flex" :disabled="form.processing">
                                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                                <Save v-else aria-hidden="true" />
                                {{ form.processing ? $t('ui.common.saving') : $t('quotes.editor.save') }}
                            </Button>
                            <Button type="button" class="hidden md:inline-flex" variant="secondary" :disabled="form.processing" @click="openSend">
                                <Send aria-hidden="true" />{{ $t('quotes.editor.send') }}
                            </Button>
                            <Button variant="outline" as-child>
                                <a :href="urls.preview" target="_blank" rel="noopener"><Eye aria-hidden="true" />{{ $t('quotes.editor.preview') }}</a>
                            </Button>
                            <p v-if="form.isDirty" class="text-xs text-muted-foreground">{{ $t('quotes.editor.preview_help') }}</p>
                            <Button
                                type="button"
                                variant="outline"
                                class="text-destructive hover:text-destructive dark:text-red-400"
                                @click="discardOpen = true"
                            >
                                <Trash2 aria-hidden="true" />{{ $t('quotes.editor.discard') }}
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Phone: totals and main buttons always at hand -->
            <div
                class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-2px_8px_rgba(0,0,0,0.08)] backdrop-blur md:hidden"
            >
                <div class="mx-auto grid max-w-xl gap-2">
                    <p class="flex items-baseline justify-between gap-3 px-1 text-sm" aria-live="polite">
                        <span class="text-muted-foreground">
                            {{ shown.deduction > 0n ? $t('quotes.totals.amount_due') : $t('quotes.totals.total') }}
                        </span>
                        <span class="text-lg font-semibold tabular-nums">{{ formatCents(shown.deduction > 0n ? shown.due : shown.total) }}</span>
                    </p>
                    <div class="flex gap-2">
                        <Button type="submit" class="h-11 flex-1" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                            <Save v-else aria-hidden="true" />
                            {{ form.processing ? $t('ui.common.saving') : $t('quotes.editor.save') }}
                        </Button>
                        <Button type="button" variant="secondary" class="h-11 flex-1" :disabled="form.processing" @click="openSend">
                            <Send aria-hidden="true" />{{ $t('quotes.editor.send') }}
                        </Button>
                    </div>
                </div>
            </div>
        </form>

        <SendQuoteDialog
            v-model:open="sendOpen"
            v-model:valid-until="sendForm.valid_until"
            v-model:delivery="sendForm.estimated_delivery_on"
            :code="work_order.code"
            :total="shown.total"
            :due="shown.due"
            :today="defaults.today"
            :max-valid-until="defaults.max_valid_until"
            :public-decision="public_decision"
            :processing="form.processing || sendForm.processing"
            :errors="sendForm.errors as Record<string, string>"
            @submit="send"
        />

        <ConfirmDialog
            v-model:open="discardOpen"
            :title="$t('quotes.discard.title')"
            :description="$t('quotes.discard.description')"
            :confirm-label="$t('quotes.discard.confirm')"
            destructive
            :processing="discarding"
            @confirm="discard"
        />

        <ConfirmDialog
            v-model:open="leaveOpen"
            :title="$t('quotes.editor.leave_title')"
            :description="$t('quotes.editor.leave_description')"
            :confirm-label="$t('quotes.editor.leave_confirm')"
            destructive
            @confirm="leave"
        />
    </AppLayout>
</template>
