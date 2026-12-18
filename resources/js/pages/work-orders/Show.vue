<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import QuoteDecisionDialog from '@/components/quotes/QuoteDecisionDialog.vue';
import QuoteList from '@/components/quotes/QuoteList.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ActionBar from '@/components/work-orders/ActionBar.vue';
import AssignDialog from '@/components/work-orders/AssignDialog.vue';
import DiagnosisDialog from '@/components/work-orders/DiagnosisDialog.vue';
import EstimatedDeliveryDialog from '@/components/work-orders/EstimatedDeliveryDialog.vue';
import MarkReadyDialog from '@/components/work-orders/MarkReadyDialog.vue';
import NotesPanel from '@/components/work-orders/NotesPanel.vue';
import PatternGrid from '@/components/work-orders/PatternGrid.vue';
import PrintDialog from '@/components/work-orders/PrintDialog.vue';
import ReasonDialog from '@/components/work-orders/ReasonDialog.vue';
import StatusBadge from '@/components/work-orders/StatusBadge.vue';
import StatusTimeline from '@/components/work-orders/StatusTimeline.vue';
import { formatDateTime, formatDay, formatFileSize } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import { WorkOrderRequestError, revealPassword } from '@/lib/work-orders';
import type {
    BarAction,
    BreadcrumbItem,
    QuoteData,
    WorkOrderActions,
    WorkOrderDocument,
    WorkOrderNoteItem,
    WorkOrderShowData,
    WorkOrderTimelineItem,
    WorkOrderUrls,
} from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    Ban,
    CalendarClock,
    CircleCheck,
    ClipboardCheck,
    ClipboardList,
    Copy,
    ExternalLink,
    Eye,
    EyeOff,
    FilePenLine,
    FilePlus2,
    FileText,
    History,
    LoaderCircle,
    Lock,
    MessageCircle,
    Pause,
    Pencil,
    Phone,
    Play,
    Printer,
    ReceiptText,
    RefreshCw,
    RotateCcw,
    Stethoscope,
    Undo2,
    UserCog,
    Wrench,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    work_order: WorkOrderShowData;
    client: {
        id: number | null;
        name: string | null;
        mobile_phone: string | null;
        whatsapp_url: string | null;
        deleted: boolean;
        url: string | null;
    };
    device: {
        id: number | null;
        name: string | null;
        type: string | null;
        variant: string | null;
        serial_label: string;
        serial_number: string | null;
        url: string | null;
    };
    previous_orders: { code: string; status_label: string; received_at: string | null; url: string }[];
    timeline: WorkOrderTimelineItem[];
    notes: WorkOrderNoteItem[];
    technicians: { id: number; name: string }[];
    outcomes: { value: string; label: string }[];
    can: WorkOrderActions;
    quotes: QuoteData[];
    quote_urls: { store: string | null };
    quote_channels: { value: string; label: string }[];
    urls: WorkOrderUrls;
    today: string;
    print: 'intake' | null;
    documents: WorkOrderDocument[];
}>();

const order = computed(() => props.work_order);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: order.value.code, href: route('work-orders.show', order.value.number) },
]);

const feeFormatter = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// ---- Dialogs ----
const assignOpen = ref(false);
const diagnosisOpen = ref(false);
const estimatedOpen = ref(false);
const readyOpen = ref(false);
const pauseOpen = ref(false);
const withdrawOpen = ref(false);
const cancelOpen = ref(false);
const printOpen = ref(props.print === 'intake');
const regenerateReceiptOpen = ref(false);
const regenerateLinkOpen = ref(false);
const regenerating = ref(false);
const decisionOpen = ref(false);
const discardTarget = ref<QuoteData | null>(null);
const discardOpen = ref(false);
const quoteBusy = ref(false);

// After the intake the URL carries ?print=intake: drop it once the dialog closes, so reloading does not open it again.
watch(printOpen, (isOpen) => {
    if (!isOpen && window.location.search.includes('print=')) {
        window.history.replaceState(window.history.state, '', window.location.pathname);
    }
});

function post(name: string): void {
    router.post(route(name, order.value.number), {}, { preserveScroll: true });
}

// ---- Quotes ----
const draftQuote = computed(() => props.quotes.find((quote) => quote.status === 'draft' && quote.urls.edit) ?? null);
const decidableQuote = computed(() => props.quotes.find((quote) => quote.can.accept) ?? null);
const revisableQuote = computed(() => props.quotes.find((quote) => quote.can.revise) ?? null);
const expiredQuote = computed(
    () => order.value.status === 'awaiting_approval' && props.quotes.some((quote) => quote.status === 'sent' && quote.expired),
);

function startQuote(): void {
    if (props.quote_urls.store && !quoteBusy.value) {
        router.post(props.quote_urls.store, {}, { onStart: () => (quoteBusy.value = true), onFinish: () => (quoteBusy.value = false) });
    }
}

function reviseQuote(): void {
    if (revisableQuote.value) {
        router.post(
            route('work-orders.quotes.revise', [order.value.number, revisableQuote.value.id]),
            {},
            { onStart: () => (quoteBusy.value = true), onFinish: () => (quoteBusy.value = false) },
        );
    }
}

function askDiscard(quote: QuoteData): void {
    discardTarget.value = quote;
    discardOpen.value = true;
}

function discardQuote(): void {
    if (!discardTarget.value) {
        return;
    }

    router.delete(route('work-orders.quotes.destroy', [order.value.number, discardTarget.value.id]), {
        preserveScroll: true,
        onStart: () => (quoteBusy.value = true),
        onFinish: () => {
            quoteBusy.value = false;
            discardOpen.value = false;
        },
    });
}

const actions = computed<BarAction[]>(() => {
    const list: BarAction[] = [];

    if (props.can.start_diagnosis) {
        list.push({
            key: 'take',
            label: trans('work_orders.actions.take'),
            icon: Play,
            primary: true,
            onClick: () => post('work-orders.start-diagnosis'),
        });
    }

    if (props.can.resume) {
        list.push({
            key: 'resume',
            label: trans('work_orders.actions.resume'),
            icon: Play,
            primary: true,
            onClick: () => post('work-orders.resume'),
        });
    }

    if (props.can.save_diagnosis) {
        list.push({
            key: 'diagnosis',
            label: trans('work_orders.actions.diagnosis'),
            icon: Stethoscope,
            primary: !(props.can.create_quote || props.can.edit_quote),
            onClick: () => (diagnosisOpen.value = true),
        });
    }

    if (props.can.edit_quote && draftQuote.value?.urls.edit) {
        list.push({ key: 'quote-edit', label: trans('quotes.actions.continue'), icon: FilePenLine, primary: true, href: draftQuote.value.urls.edit });
    } else if (props.can.create_quote) {
        list.push({ key: 'quote-create', label: trans('quotes.actions.create'), icon: FilePlus2, primary: true, onClick: startQuote });
    }

    if (props.can.decide_quote && decidableQuote.value) {
        list.push({
            key: 'quote-decide',
            label: trans('quotes.actions.decide'),
            icon: CircleCheck,
            primary: true,
            onClick: () => (decisionOpen.value = true),
        });
    }

    if (props.can.mark_ready) {
        list.push({
            key: 'ready',
            label: trans('work_orders.actions.ready'),
            icon: ClipboardCheck,
            primary: true,
            onClick: () => (readyOpen.value = true),
        });
    }

    // With no main action (closed order), printing is the main one.
    list.push({
        key: 'print',
        label: trans('work_orders.actions.print'),
        icon: Printer,
        primary: list.length === 0,
        onClick: () => (printOpen.value = true),
    });

    if (props.can.create_extension) {
        list.push({ key: 'quote-extension', label: trans('quotes.actions.extension'), icon: ReceiptText, onClick: startQuote });
    }

    if (props.can.revise_quote && revisableQuote.value) {
        list.push({ key: 'quote-revise', label: trans('quotes.actions.revise'), icon: RotateCcw, onClick: reviseQuote });
    }

    if (props.can.estimated_delivery) {
        list.push({
            key: 'estimated',
            label: trans('work_orders.actions.estimated'),
            icon: CalendarClock,
            onClick: () => (estimatedOpen.value = true),
        });
    }

    if (props.can.pause) {
        list.push({ key: 'pause', label: trans('work_orders.actions.pause'), icon: Pause, onClick: () => (pauseOpen.value = true) });
    }

    if (props.can.assign) {
        list.push({ key: 'assign', label: trans('work_orders.actions.assign'), icon: UserCog, onClick: () => (assignOpen.value = true) });
    }

    if (props.can.update && props.urls.edit) {
        list.push({ key: 'edit', label: trans('work_orders.actions.edit'), icon: Pencil, href: props.urls.edit });
    }

    if (props.can.history && props.urls.history) {
        list.push({ key: 'history', label: trans('work_orders.actions.history'), icon: History, href: props.urls.history });
    }

    if (props.can.withdraw) {
        list.push({ key: 'withdraw', label: trans('work_orders.actions.withdraw'), icon: Undo2, onClick: () => (withdrawOpen.value = true) });
    }

    if (props.can.cancel) {
        list.push({
            key: 'cancel',
            label: trans('work_orders.actions.cancel'),
            icon: Ban,
            destructive: true,
            onClick: () => (cancelOpen.value = true),
        });
    }

    return list;
});

// ---- Device password (never in the props: asked for on demand) ----
const revealed = ref<{ type: string; value: string } | null>(null);
const revealing = ref(false);
const revealError = ref<string | null>(null);
let hideTimer: ReturnType<typeof setTimeout> | null = null;

function hidePassword(): void {
    revealed.value = null;

    if (hideTimer) {
        clearTimeout(hideTimer);
        hideTimer = null;
    }
}

async function showPassword(): Promise<void> {
    revealing.value = true;
    revealError.value = null;

    try {
        revealed.value = await revealPassword(order.value.number);
        // It does not stay on the screen forever.
        hideTimer = setTimeout(hidePassword, 30000);
    } catch (error) {
        revealError.value =
            error instanceof WorkOrderRequestError && error.status === 429
                ? trans('work_orders.show.password_throttled')
                : trans('work_orders.show.password_error');
    } finally {
        revealing.value = false;
    }
}

onBeforeUnmount(hidePassword);

// ---- Public link and receipts ----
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

function regenerate(url: string | null, close: () => void): void {
    if (!url) {
        return;
    }

    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => (regenerating.value = true),
            onFinish: () => {
                regenerating.value = false;
                close();
            },
        },
    );
}

const telUrl = computed(() => (props.client.mobile_phone ? `tel:${props.client.mobile_phone.replace(/[^\d+]/g, '')}` : null));

const resultVariant = (result: string | null) => (result === 'works' ? 'success' : result === 'fails' ? 'destructive' : 'muted');
</script>

<template>
    <Head :title="order.code" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4 p-4 pb-28 md:gap-6 md:p-6">
            <!-- Header -->
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ order.code }}</h1>
                    <StatusBadge :status="order.status" :label="order.status_label" />
                    <Badge v-if="order.outcome_label" variant="outline">{{ order.outcome_label }}</Badge>
                    <Badge v-if="order.overdue" variant="destructive">{{ $t('work_orders.show.overdue') }}</Badge>
                    <Badge v-if="expiredQuote" variant="destructive">{{ $t('quotes.expired_badge') }}</Badge>
                </div>
                <p class="text-sm text-muted-foreground">
                    <template v-if="order.technician">{{ $t('work_orders.show.technician', { name: order.technician.name }) }}</template>
                    <template v-else>{{ $t('work_orders.show.unassigned') }}</template>
                    · {{ $t('work_orders.show.received', { date: formatDateTime(order.received_at) ?? '' }) }}
                    <template v-if="order.received_by"> · {{ $t('work_orders.show.received_by', { name: order.received_by }) }}</template>
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ $t('work_orders.show.since', { date: formatDateTime(order.status_changed_at) ?? '' }) }}
                    <template v-if="order.estimated_delivery_on">
                        · {{ $t('work_orders.show.estimated', { date: formatDay(order.estimated_delivery_on) ?? '' }) }}
                    </template>
                </p>
                <p
                    v-if="client.deleted"
                    class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-500/40 dark:bg-amber-500/10"
                    role="status"
                >
                    {{ $t('work_orders.show.client_deleted') }}
                </p>
            </div>

            <ActionBar :actions="actions" />

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="contents lg:col-span-2 lg:flex lg:flex-col lg:gap-4">
                    <!-- Diagnosis and work -->
                    <Card class="order-3 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <Stethoscope class="size-4" aria-hidden="true" />{{ $t('work_orders.show.card_diagnosis') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-4 text-sm">
                            <div>
                                <p class="text-muted-foreground">{{ $t('work_orders.show.diagnosis') }}</p>
                                <p v-if="order.diagnosis" class="whitespace-pre-line break-words">{{ order.diagnosis }}</p>
                                <p v-else class="text-muted-foreground">{{ $t('work_orders.show.diagnosis_empty') }}</p>
                                <p v-if="order.diagnosed_by" class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        $t('work_orders.show.diagnosed_by', {
                                            name: order.diagnosed_by,
                                            date: formatDateTime(order.diagnosed_at) ?? '',
                                        })
                                    }}
                                </p>
                            </div>
                            <div v-if="order.work_performed">
                                <p class="text-muted-foreground">{{ $t('work_orders.show.work_performed') }}</p>
                                <p class="whitespace-pre-line break-words">{{ order.work_performed }}</p>
                            </div>
                            <div v-if="order.cancel_reason">
                                <p class="text-muted-foreground">{{ $t('work_orders.show.cancel_reason') }}</p>
                                <p class="whitespace-pre-line break-words">{{ order.cancel_reason }}</p>
                            </div>
                            <div v-if="order.diagnosis_fee > 0 || order.diagnosis_fee_note">
                                <p class="text-muted-foreground">{{ $t('work_orders.show.diagnosis_fee') }}</p>
                                <p>{{ feeFormatter.format(order.diagnosis_fee) }}</p>
                                <p v-if="order.diagnosis_fee_note" class="text-xs text-muted-foreground">{{ order.diagnosis_fee_note }}</p>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Quotes -->
                    <Card v-if="quotes.length > 0" class="order-4 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <ReceiptText class="size-4" aria-hidden="true" />{{ $t('quotes.card.title') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <QuoteList
                                :quotes="quotes"
                                :public-link="urls.public_link"
                                :can-discard="can.discard_quote"
                                @discard="askDiscard"
                                @copy="copyLink"
                            />
                        </CardContent>
                    </Card>

                    <!-- Intake -->
                    <Card class="order-5 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <ClipboardList class="size-4" aria-hidden="true" />{{ $t('work_orders.show.card_intake') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-4 text-sm">
                            <div>
                                <p class="text-muted-foreground">{{ $t('work_orders.show.problem') }}</p>
                                <p class="whitespace-pre-line break-words">{{ order.problem_description }}</p>
                                <ul
                                    v-if="order.reported_faults.length > 0"
                                    class="mt-2 flex flex-wrap gap-1.5"
                                    :aria-label="$t('work_orders.show.faults')"
                                >
                                    <li v-for="fault in order.reported_faults" :key="fault.id">
                                        <Badge variant="outline">{{ fault.name }}</Badge>
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <p class="text-muted-foreground">{{ $t('work_orders.show.checklist') }}</p>
                                <ul v-if="order.intake_checklist.length > 0" class="mt-1 divide-y rounded-md border">
                                    <li
                                        v-for="entry in order.intake_checklist"
                                        :key="entry.key"
                                        class="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                    >
                                        <span>
                                            {{ entry.label }}
                                            <span v-if="entry.note" class="block text-xs text-muted-foreground">{{ entry.note }}</span>
                                        </span>
                                        <Badge :variant="resultVariant(entry.result)">{{
                                            entry.result ? $t(`work_orders.checklist_results.${entry.result}`) : '-'
                                        }}</Badge>
                                    </li>
                                </ul>
                                <p v-else class="text-muted-foreground">{{ $t('work_orders.show.checklist_empty') }}</p>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <p class="text-muted-foreground">{{ $t('work_orders.show.accessories') }}</p>
                                    <p v-if="order.accessories.length > 0 || order.accessories_other">
                                        {{ [...order.accessories, order.accessories_other].filter(Boolean).join(', ') }}
                                    </p>
                                    <p v-else class="text-muted-foreground">{{ $t('work_orders.show.accessories_none') }}</p>
                                </div>
                                <div>
                                    <p class="text-muted-foreground">{{ $t('work_orders.show.condition') }}</p>
                                    <p v-if="order.physical_condition" class="whitespace-pre-line break-words">{{ order.physical_condition }}</p>
                                    <p v-else class="text-muted-foreground">{{ $t('work_orders.show.not_provided') }}</p>
                                </div>
                                <div>
                                    <p class="text-muted-foreground">{{ $t('work_orders.show.backup') }}</p>
                                    <p>{{ order.data_backup_authorized ? $t('work_orders.show.backup_yes') : $t('work_orders.show.backup_no') }}</p>
                                </div>
                                <div>
                                    <p class="text-muted-foreground">{{ $t('work_orders.show.brought_by') }}</p>
                                    <p v-if="order.brought_by_name || order.brought_by_phone">
                                        {{ [order.brought_by_name, order.brought_by_phone].filter(Boolean).join(' · ') }}
                                    </p>
                                    <p v-else class="text-muted-foreground">{{ $t('work_orders.show.not_provided') }}</p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Notes -->
                    <Card class="order-7 lg:order-none">
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('work_orders.show.card_notes') }}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <NotesPanel :order-number="order.number" :notes="notes" :can-add="can.add_note" />
                        </CardContent>
                    </Card>
                </div>

                <div class="contents lg:flex lg:flex-col lg:gap-4">
                    <!-- Client -->
                    <Card class="order-1 lg:order-none">
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('work_orders.show.card_client') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3 text-sm">
                            <p class="text-base font-medium">{{ client.name }}</p>
                            <p v-if="client.mobile_phone">{{ client.mobile_phone }}</p>
                            <p v-else class="text-muted-foreground">{{ $t('work_orders.show.no_phone') }}</p>
                            <div v-if="telUrl || client.whatsapp_url" class="flex flex-wrap gap-2">
                                <Button v-if="telUrl" variant="outline" size="sm" as-child>
                                    <a :href="telUrl"><Phone aria-hidden="true" />{{ $t('work_orders.show.call') }}</a>
                                </Button>
                                <Button v-if="client.whatsapp_url" variant="outline" size="sm" as-child>
                                    <a :href="client.whatsapp_url" target="_blank" rel="noopener"
                                        ><MessageCircle aria-hidden="true" />{{ $t('work_orders.show.whatsapp') }}</a
                                    >
                                </Button>
                            </div>
                            <Link v-if="client.url" :href="client.url" class="text-sm underline-offset-4 hover:underline focus-visible:underline">{{
                                $t('work_orders.show.open_client')
                            }}</Link>
                        </CardContent>
                    </Card>

                    <!-- Device -->
                    <Card class="order-2 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <Wrench class="size-4" aria-hidden="true" />{{ $t('work_orders.show.card_device') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3 text-sm">
                            <div>
                                <p class="text-base font-medium">{{ device.name }}</p>
                                <p v-if="device.type || device.variant" class="text-muted-foreground">
                                    {{ [device.type, device.variant].filter(Boolean).join(' · ') }}
                                </p>
                            </div>
                            <p v-if="device.serial_number">
                                <span class="text-muted-foreground">{{ device.serial_label }}:</span>
                                <span class="font-mono"> {{ device.serial_number }}</span>
                            </p>
                            <Link v-if="device.url" :href="device.url" class="underline-offset-4 hover:underline focus-visible:underline">{{
                                $t('work_orders.show.open_device')
                            }}</Link>
                            <div v-if="previous_orders.length > 0">
                                <p class="text-muted-foreground">{{ $t('work_orders.show.previous') }}</p>
                                <ul class="mt-1 grid gap-1">
                                    <li
                                        v-for="previous in previous_orders"
                                        :key="previous.url"
                                        class="flex flex-wrap items-center justify-between gap-2"
                                    >
                                        <Link :href="previous.url" class="font-medium underline-offset-4 hover:underline focus-visible:underline">{{
                                            previous.code
                                        }}</Link>
                                        <span class="text-xs text-muted-foreground"
                                            >{{ previous.status_label }} · {{ formatDay(previous.received_at) }}</span
                                        >
                                    </li>
                                </ul>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Device lock -->
                    <Card class="order-6 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <Lock class="size-4" aria-hidden="true" />{{ $t('work_orders.show.card_password') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3 text-sm">
                            <template v-if="order.has_password">
                                <p class="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">{{ $t('work_orders.show.password_informed') }}</Badge>
                                    <span v-if="order.password_type" class="text-muted-foreground">{{
                                        $t(`work_orders.password_types.${order.password_type}`)
                                    }}</span>
                                </p>
                                <template v-if="can.view_password">
                                    <div v-if="revealed" class="grid gap-2 rounded-md border bg-muted/30 p-3" role="status">
                                        <p class="text-xs text-muted-foreground">{{ $t('work_orders.show.password_value') }}</p>
                                        <PatternGrid v-if="revealed.type === 'pattern'" :model-value="revealed.value" readonly />
                                        <code v-else class="break-all text-base font-semibold">{{ revealed.value }}</code>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Button v-if="!revealed" variant="outline" size="sm" :disabled="revealing" @click="showPassword">
                                            <LoaderCircle v-if="revealing" class="animate-spin" aria-hidden="true" />
                                            <Eye v-else aria-hidden="true" />
                                            {{ revealing ? $t('work_orders.show.password_loading') : $t('work_orders.show.password_view') }}
                                        </Button>
                                        <Button v-else variant="outline" size="sm" @click="hidePassword">
                                            <EyeOff aria-hidden="true" />
                                            {{ $t('work_orders.show.password_hide') }}
                                        </Button>
                                        <span class="text-xs text-muted-foreground">{{ $t('work_orders.show.password_help') }}</span>
                                    </div>
                                    <p v-if="revealError" class="text-sm text-destructive" role="alert">{{ revealError }}</p>
                                </template>
                            </template>
                            <p v-else-if="order.password_erased_at" class="text-muted-foreground">
                                {{ $t('work_orders.show.password_erased', { date: formatDateTime(order.password_erased_at) ?? '' }) }}
                            </p>
                            <p v-else class="text-muted-foreground">{{ $t('work_orders.show.password_none') }}</p>
                        </CardContent>
                    </Card>

                    <!-- Timeline -->
                    <Card class="order-8 lg:order-none">
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('work_orders.show.card_timeline') }}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <StatusTimeline :items="timeline" />
                        </CardContent>
                    </Card>

                    <!-- Documents -->
                    <Card class="order-9 lg:order-none">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <FileText class="size-4" aria-hidden="true" />{{ $t('work_orders.show.card_documents') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3 text-sm">
                            <ul v-if="documents.length > 0" class="divide-y rounded-md border">
                                <li v-for="document in documents" :key="document.id" class="grid gap-2 p-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ document.label }}</span>
                                        <Badge :variant="document.current ? 'success' : 'muted'">{{
                                            document.current ? $t('work_orders.show.document_current') : $t('work_orders.show.document_old')
                                        }}</Badge>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            $t('work_orders.show.document_by', {
                                                date: formatDateTime(document.created_at) ?? '',
                                                name: document.by ?? '-',
                                            })
                                        }}
                                        <template v-if="document.size"> · {{ formatFileSize(document.size) }}</template>
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <Button size="sm" variant="outline" as-child>
                                            <a
                                                :href="document.url"
                                                target="_blank"
                                                rel="noopener"
                                                :aria-label="$t('work_orders.show.document_open', { label: document.label })"
                                            >
                                                <ExternalLink aria-hidden="true" />{{ $t('work_orders.show.document_view') }}
                                            </a>
                                        </Button>
                                        <Button size="sm" variant="outline" as-child>
                                            <a
                                                :href="document.download_url"
                                                :aria-label="$t('work_orders.show.document_download_label', { label: document.label })"
                                            >
                                                {{ $t('work_orders.show.document_download') }}
                                            </a>
                                        </Button>
                                    </div>
                                </li>
                            </ul>
                            <p v-else class="text-muted-foreground">{{ $t('work_orders.show.documents_empty') }}</p>
                            <div v-if="urls.regenerate_receipt">
                                <Button variant="outline" size="sm" @click="regenerateReceiptOpen = true">
                                    <RefreshCw aria-hidden="true" />{{ $t('work_orders.show.regenerate_receipt') }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Public link -->
                    <Card class="order-10 lg:order-none">
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('work_orders.show.card_link') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-3 text-sm">
                            <p class="text-muted-foreground">{{ $t('work_orders.show.link_help') }}</p>
                            <template v-if="urls.public_link">
                                <p class="break-all rounded-md border bg-muted/30 p-2 font-mono text-xs">{{ urls.public_link }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <Button variant="outline" size="sm" @click="copyLink"
                                        ><Copy aria-hidden="true" />{{ $t('work_orders.show.link_copy') }}</Button
                                    >
                                    <Button variant="outline" size="sm" as-child>
                                        <a :href="urls.public_link" target="_blank" rel="noopener noreferrer"
                                            ><ExternalLink aria-hidden="true" />{{ $t('work_orders.show.link_open') }}</a
                                        >
                                    </Button>
                                </div>
                            </template>
                            <p v-else class="text-muted-foreground">{{ $t('work_orders.show.link_none') }}</p>
                            <div v-if="urls.regenerate_public_link">
                                <Button variant="outline" size="sm" @click="regenerateLinkOpen = true">
                                    <RefreshCw aria-hidden="true" />{{ $t('work_orders.show.link_regenerate') }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>

        <!-- Dialogs -->
        <AssignDialog v-model:open="assignOpen" :order-number="order.number" :technicians="technicians" :current="order.technician?.id ?? null" />
        <DiagnosisDialog
            v-model:open="diagnosisOpen"
            :order-number="order.number"
            :diagnosis="order.diagnosis"
            :estimated-delivery-on="order.estimated_delivery_on"
            :today="today"
        />
        <EstimatedDeliveryDialog
            v-model:open="estimatedOpen"
            :order-number="order.number"
            :estimated-delivery-on="order.estimated_delivery_on"
            :today="today"
        />
        <MarkReadyDialog v-model:open="readyOpen" :order-number="order.number" :outcomes="outcomes" :work-performed="order.work_performed" />
        <ReasonDialog
            v-model:open="pauseOpen"
            :url="route('work-orders.pause', order.number)"
            :title="$t('work_orders.dialogs.pause_title')"
            :description="$t('work_orders.dialogs.pause_description')"
            :label="$t('work_orders.dialogs.pause_label')"
            :submit-label="$t('work_orders.dialogs.pause_submit')"
            required
        />
        <ReasonDialog
            v-model:open="withdrawOpen"
            :url="route('work-orders.withdraw', order.number)"
            :title="$t('work_orders.dialogs.withdraw_title')"
            :description="$t('work_orders.dialogs.withdraw_description')"
            :label="$t('work_orders.dialogs.withdraw_label')"
            :submit-label="$t('work_orders.dialogs.withdraw_submit')"
        />
        <ReasonDialog
            v-model:open="cancelOpen"
            :url="route('work-orders.cancel', order.number)"
            :title="$t('work_orders.dialogs.cancel_title')"
            :description="$t('work_orders.dialogs.cancel_description')"
            :label="$t('work_orders.dialogs.cancel_label')"
            :submit-label="$t('work_orders.dialogs.cancel_submit')"
            required
            destructive
        />
        <PrintDialog v-model:open="printOpen" :documents="documents" :urls="urls" />
        <QuoteDecisionDialog
            v-if="decidableQuote"
            v-model:open="decisionOpen"
            :code="decidableQuote.code ?? ''"
            :total="decidableQuote.total"
            :amount-due="decidableQuote.amount_due"
            :expired="decidableQuote.expired"
            :channels="quote_channels"
            :accept-url="route('work-orders.quotes.accept', [order.number, decidableQuote.id])"
            :reject-url="route('work-orders.quotes.reject', [order.number, decidableQuote.id])"
        />
        <ConfirmDialog
            v-model:open="discardOpen"
            :title="$t('quotes.discard.title')"
            :description="$t('quotes.discard.description')"
            :confirm-label="$t('quotes.discard.confirm')"
            destructive
            :processing="quoteBusy"
            @confirm="discardQuote"
        />

        <ConfirmDialog
            v-model:open="regenerateReceiptOpen"
            :title="$t('work_orders.show.regenerate_receipt_title')"
            :description="$t('work_orders.show.regenerate_receipt_description')"
            :confirm-label="$t('work_orders.show.regenerate_receipt_confirm')"
            :processing="regenerating"
            @confirm="regenerate(urls.regenerate_receipt, () => (regenerateReceiptOpen = false))"
        />
        <ConfirmDialog
            v-model:open="regenerateLinkOpen"
            :title="$t('work_orders.show.link_regenerate_title')"
            :description="$t('work_orders.show.link_regenerate_description')"
            :confirm-label="$t('work_orders.show.link_regenerate_confirm')"
            destructive
            :processing="regenerating"
            @confirm="regenerate(urls.regenerate_public_link, () => (regenerateLinkOpen = false))"
        />
    </AppLayout>
</template>
