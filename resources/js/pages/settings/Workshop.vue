<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
});

const readOnly = computed(() => !props.can.update);

const nextCode = computed(() => `${form.work_order_prefix}${form.work_order_start}`);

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
