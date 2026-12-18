<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, WorkshopSettingsData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Info, LoaderCircle, Save } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    settings: WorkshopSettingsData;
    min_next_number: number;
    default_terms: string;
    default_prices_text: string;
    vat_modes: { value: string; label: string }[];
    vat_rates: string[];
    quote_limits: { validity_days: [number, number] };
    label_limits: { width: [number, number]; height: [number, number] };
    can: { update: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.workshop'), href: route('workshop-settings.edit') }];

const form = useForm({
    work_order_prefix: props.settings.work_order_prefix,
    work_order_start: String(props.settings.work_order_start),
    diagnosis_fee: String(props.settings.diagnosis_fee),
    intake_checklist_required: props.settings.intake_checklist_required,
    label_width_mm: String(props.settings.label_width_mm),
    label_height_mm: String(props.settings.label_height_mm),
    pickup_code_enabled: props.settings.pickup_code_enabled,
    intake_terms: props.settings.intake_terms ?? '',
    pickup_info: props.settings.pickup_info ?? '',
    quote_prefix: props.settings.quote_prefix,
    diagnosis_fee_deductible: props.settings.diagnosis_fee_deductible,
    quote_validity_days: String(props.settings.quote_validity_days),
    vat_mode: props.settings.vat_mode as string,
    vat_rate: props.settings.vat_rate,
    prices_text: props.settings.prices_text ?? '',
    public_quote_decision: props.settings.public_quote_decision,
});

const readOnly = computed(() => !props.can.update);

const nextCode = computed(() => `${form.work_order_prefix}${form.work_order_start}`);

const quoteCode = computed(() => `${form.quote_prefix}0001`);

const lastNumber = computed(() => props.min_next_number - 1);

function submit(): void {
    form.put(route('workshop-settings.update'), { preserveScroll: true });
}
</script>

<template>
    <Head :title="$t('work_orders.workshop.head')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6" novalidate @submit.prevent="submit">
            <PageHeader :title="$t('work_orders.workshop.title')" :description="$t('work_orders.workshop.description')" />

            <Alert v-if="readOnly">
                <Info aria-hidden="true" />
                <AlertDescription>{{ $t('work_orders.workshop.read_only') }}</AlertDescription>
            </Alert>

            <fieldset :disabled="readOnly" class="contents">
                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('work_orders.workshop.section_numbering') }}</CardTitle>
                        <CardDescription>{{ $t('work_orders.workshop.section_numbering_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="workshop-prefix"
                                :label="$t('work_orders.workshop.prefix')"
                                :help="$t('work_orders.workshop.prefix_help')"
                                :error="form.errors.work_order_prefix"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Input
                                        id="workshop-prefix"
                                        v-model="form.work_order_prefix"
                                        maxlength="10"
                                        autocomplete="off"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                            <FormField
                                id="workshop-start"
                                :label="$t('work_orders.workshop.next_number')"
                                :help="
                                    lastNumber > 0
                                        ? $t('work_orders.workshop.next_number_help', { min: String(min_next_number), last: String(lastNumber) })
                                        : $t('work_orders.workshop.next_number_free')
                                "
                                :error="form.errors.work_order_start"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Input
                                        id="workshop-start"
                                        v-model="form.work_order_start"
                                        type="number"
                                        inputmode="numeric"
                                        :min="min_next_number"
                                        step="1"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                        </div>
                        <p class="text-sm text-muted-foreground" role="status">{{ $t('work_orders.workshop.preview', { code: nextCode }) }}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('work_orders.workshop.section_diagnosis') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <FormField
                            id="workshop-fee"
                            :label="$t('work_orders.workshop.diagnosis_fee')"
                            :help="$t('work_orders.workshop.diagnosis_fee_help')"
                            :error="form.errors.diagnosis_fee"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="workshop-fee"
                                    v-model="form.diagnosis_fee"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                    class="sm:max-w-48"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>

                        <div class="flex items-start justify-between gap-4 rounded-md border p-3">
                            <div class="grid gap-0.5">
                                <Label for="workshop-checklist">{{ $t('work_orders.workshop.checklist_required') }}</Label>
                                <p id="workshop-checklist-help" class="text-xs text-muted-foreground">
                                    {{ $t('work_orders.workshop.checklist_required_help') }}
                                </p>
                            </div>
                            <Switch
                                id="workshop-checklist"
                                :checked="form.intake_checklist_required"
                                aria-describedby="workshop-checklist-help"
                                @update:checked="(value: boolean) => (form.intake_checklist_required = value)"
                            />
                        </div>

                        <div class="flex items-start justify-between gap-4 rounded-md border p-3">
                            <div class="grid gap-0.5">
                                <Label for="workshop-deductible">{{ $t('work_orders.workshop.deductible') }}</Label>
                                <p id="workshop-deductible-help" class="text-xs text-muted-foreground">
                                    {{ $t('work_orders.workshop.deductible_help') }}
                                </p>
                            </div>
                            <Switch
                                id="workshop-deductible"
                                :checked="form.diagnosis_fee_deductible"
                                aria-describedby="workshop-deductible-help"
                                @update:checked="(value: boolean) => (form.diagnosis_fee_deductible = value)"
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('work_orders.workshop.section_quotes') }}</CardTitle>
                        <CardDescription>{{ $t('work_orders.workshop.section_quotes_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="workshop-quote-prefix"
                                :label="$t('work_orders.workshop.quote_prefix')"
                                :help="$t('work_orders.workshop.quote_prefix_help')"
                                :error="form.errors.quote_prefix"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Input
                                        id="workshop-quote-prefix"
                                        v-model="form.quote_prefix"
                                        maxlength="10"
                                        autocomplete="off"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                            <FormField
                                id="workshop-quote-validity"
                                :label="$t('work_orders.workshop.quote_validity')"
                                :help="
                                    $t('work_orders.workshop.quote_validity_help', {
                                        min: String(quote_limits.validity_days[0]),
                                        max: String(quote_limits.validity_days[1]),
                                    })
                                "
                                :error="form.errors.quote_validity_days"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Input
                                        id="workshop-quote-validity"
                                        v-model="form.quote_validity_days"
                                        type="number"
                                        inputmode="numeric"
                                        :min="quote_limits.validity_days[0]"
                                        :max="quote_limits.validity_days[1]"
                                        step="1"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                        </div>
                        <p class="text-sm text-muted-foreground" role="status">{{ $t('work_orders.workshop.quote_preview', { code: quoteCode }) }}</p>

                        <fieldset class="grid gap-2">
                            <legend class="text-sm font-medium">{{ $t('work_orders.workshop.vat_mode') }}</legend>
                            <RadioGroup v-model="form.vat_mode" class="grid gap-2 sm:grid-cols-2" :disabled="readOnly">
                                <div v-for="mode in vat_modes" :key="mode.value" class="flex items-center gap-3 rounded-md border p-3">
                                    <RadioGroupItem :id="`workshop-vat-mode-${mode.value}`" :value="mode.value" />
                                    <Label :for="`workshop-vat-mode-${mode.value}`" class="flex-1 cursor-pointer">{{ mode.label }}</Label>
                                </div>
                            </RadioGroup>
                            <p v-if="form.errors.vat_mode" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.vat_mode }}</p>
                        </fieldset>

                        <FormField
                            v-if="form.vat_mode === 'itemized'"
                            id="workshop-vat-rate"
                            :label="$t('work_orders.workshop.vat_rate')"
                            :help="$t('work_orders.workshop.vat_rate_help')"
                            :error="form.errors.vat_rate"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Select v-model="form.vat_rate" :disabled="readOnly">
                                    <SelectTrigger
                                        id="workshop-vat-rate"
                                        class="sm:max-w-48"
                                        :aria-invalid="invalid ? 'true' : undefined"
                                        :aria-describedby="describedBy"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="rate in vat_rates" :key="rate" :value="rate"
                                            >{{ rate.replace('.', ',').replace(/,00$/, '') }} %</SelectItem
                                        >
                                    </SelectContent>
                                </Select>
                            </template>
                        </FormField>

                        <FormField
                            v-else
                            id="workshop-prices-text"
                            :label="$t('work_orders.workshop.prices_text')"
                            :help="$t('work_orders.workshop.prices_text_help')"
                            :error="form.errors.prices_text"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="workshop-prices-text"
                                    v-model="form.prices_text"
                                    maxlength="200"
                                    autocomplete="off"
                                    :placeholder="default_prices_text"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>

                        <div class="flex items-start justify-between gap-4 rounded-md border p-3">
                            <div class="grid gap-0.5">
                                <Label for="workshop-public-decision">{{ $t('work_orders.workshop.public_decision') }}</Label>
                                <p id="workshop-public-decision-help" class="text-xs text-muted-foreground">
                                    {{ $t('work_orders.workshop.public_decision_help') }}
                                </p>
                            </div>
                            <Switch
                                id="workshop-public-decision"
                                :checked="form.public_quote_decision"
                                aria-describedby="workshop-public-decision-help"
                                @update:checked="(value: boolean) => (form.public_quote_decision = value)"
                            />
                        </div>

                        <p class="text-sm text-muted-foreground">{{ $t('work_orders.workshop.quotes_note') }}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('work_orders.workshop.section_label') }}</CardTitle>
                        <CardDescription>{{ $t('work_orders.workshop.section_label_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="workshop-label-width"
                            :label="$t('work_orders.workshop.label_width')"
                            :help="
                                $t('work_orders.workshop.label_limits', { min: String(label_limits.width[0]), max: String(label_limits.width[1]) })
                            "
                            :error="form.errors.label_width_mm"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="workshop-label-width"
                                    v-model="form.label_width_mm"
                                    type="number"
                                    inputmode="numeric"
                                    :min="label_limits.width[0]"
                                    :max="label_limits.width[1]"
                                    step="1"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="workshop-label-height"
                            :label="$t('work_orders.workshop.label_height')"
                            :help="
                                $t('work_orders.workshop.label_limits', { min: String(label_limits.height[0]), max: String(label_limits.height[1]) })
                            "
                            :error="form.errors.label_height_mm"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="workshop-label-height"
                                    v-model="form.label_height_mm"
                                    type="number"
                                    inputmode="numeric"
                                    :min="label_limits.height[0]"
                                    :max="label_limits.height[1]"
                                    step="1"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('work_orders.workshop.section_receipt') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <div class="flex items-start justify-between gap-4 rounded-md border p-3">
                            <div class="grid gap-0.5">
                                <Label for="workshop-pickup-code">{{ $t('work_orders.workshop.pickup_code') }}</Label>
                                <p id="workshop-pickup-code-help" class="text-xs text-muted-foreground">
                                    {{ $t('work_orders.workshop.pickup_code_help') }}
                                </p>
                            </div>
                            <Switch
                                id="workshop-pickup-code"
                                :checked="form.pickup_code_enabled"
                                aria-describedby="workshop-pickup-code-help"
                                @update:checked="(value: boolean) => (form.pickup_code_enabled = value)"
                            />
                        </div>

                        <FormField
                            id="workshop-terms"
                            :label="$t('work_orders.workshop.terms')"
                            :help="$t('work_orders.workshop.terms_help')"
                            :error="form.errors.intake_terms"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Textarea
                                    id="workshop-terms"
                                    v-model="form.intake_terms"
                                    rows="5"
                                    maxlength="2000"
                                    :placeholder="default_terms"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>

                        <FormField
                            id="workshop-pickup-info"
                            :label="$t('work_orders.workshop.pickup_info')"
                            :help="$t('work_orders.workshop.pickup_info_help')"
                            :error="form.errors.pickup_info"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Textarea
                                    id="workshop-pickup-info"
                                    v-model="form.pickup_info"
                                    rows="3"
                                    maxlength="1000"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>
                    </CardContent>
                </Card>
            </fieldset>

            <div v-if="can.update" class="flex">
                <Button type="submit" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                    <Save v-else aria-hidden="true" />
                    {{ form.processing ? $t('ui.common.saving') : $t('work_orders.workshop.submit') }}
                </Button>
            </div>
        </form>
    </AppLayout>
</template>
