<script setup lang="ts">
import DeviceDuplicatesAlert from '@/components/devices/DeviceDuplicatesAlert.vue';
import PageHeader from '@/components/PageHeader.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import ClientPicker from '@/components/work-orders/ClientPicker.vue';
import DevicePicker from '@/components/work-orders/DevicePicker.vue';
import IntakeFields from '@/components/work-orders/IntakeFields.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { lookupDevices } from '@/lib/work-orders';
import type { BreadcrumbItem, CatalogOptions, ClientDeviceOption, ClientSummary, DeviceDuplicate, DeviceFormValue, IntakeFormData } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, ref, useId, watch } from 'vue';

const props = defineProps<{
    client: { id: number; name: string; mobile_phone: string | null } | null;
    devices: ClientDeviceOption[];
    device_id: number | null;
    options: CatalogOptions;
    defaults: { diagnosis_fee: number; checklist_required: boolean; notify_client: boolean };
    duplicates: DeviceDuplicate[];
    can: { create_client: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: trans('work_orders.form.create_title'), href: route('work-orders.create') },
];

const id = useId();

const client = ref<ClientSummary | null>(
    props.client ? { id: props.client.id, name: props.client.name, mobile_phone: props.client.mobile_phone, email: null, document: null } : null,
);
const devices = ref<ClientDeviceOption[]>([...props.devices]);
const deviceSelection = ref<number | 'new' | null>(props.device_id);
const loadingDevices = ref(false);
const devicesFailed = ref(false);
const newDevice = ref<DeviceFormValue>({
    device_type_id: null,
    device_brand_id: null,
    device_model_id: null,
    variant: '',
    serial_number: '',
    imei_unavailable: false,
    notes: '',
});
const confirmDuplicate = ref(false);
const showDuplicates = ref(false);

type CreateForm = IntakeFormData & { diagnosis_fee: string; diagnosis_fee_note: string };

const form = useForm<CreateForm>({
    problem_description: '',
    reported_fault_ids: [],
    intake_checklist: [],
    accessories: [],
    accessories_other: '',
    physical_condition: '',
    data_backup_authorized: false,
    device_password_type: '',
    device_password: '',
    remove_device_password: false,
    brought_by_name: '',
    brought_by_phone: '',
    notify_client: props.defaults.notify_client,
    diagnosis_fee: String(props.defaults.diagnosis_fee),
    diagnosis_fee_note: '',
});

form.transform((data) => {
    return {
        ...data,
        remove_device_password: undefined,
        client_id: client.value?.id ?? null,
        device_id: typeof deviceSelection.value === 'number' ? deviceSelection.value : null,
        device: deviceSelection.value === 'new' ? { ...newDevice.value, confirm_duplicate: confirmDuplicate.value } : null,
        device_password_type: data.device_password_type === '' ? null : data.device_password_type,
        device_password: data.device_password === '' ? null : data.device_password,
        intake_checklist: data.intake_checklist.map(({ key, result, note }) => ({ key, result: result === '' ? null : result, note })),
    };
});

const errors = computed(() => form.errors as Record<string, string | undefined>);

// Errors of the new device come as "device.<field>"; DeviceFields reads them by field.
const deviceErrors = computed(() =>
    Object.fromEntries(
        Object.entries(errors.value)
            .filter(([key]) => key.startsWith('device.'))
            .map(([key, message]) => [key.slice(7), message]),
    ),
);

const type = computed(() => {
    const typeId =
        deviceSelection.value === 'new'
            ? newDevice.value.device_type_id
            : (devices.value.find((device) => device.id === deviceSelection.value)?.device_type_id ?? null);

    return props.options.types.find((item) => item.id === typeId) ?? null;
});

const feeFormatter = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const feeDiffers = computed(() => form.diagnosis_fee !== '' && Math.abs(Number(form.diagnosis_fee) - props.defaults.diagnosis_fee) > 0.004);

watch(
    () => errors.value.duplicates,
    (message) => {
        showDuplicates.value = !!message && props.duplicates.length > 0;
    },
);

async function onClientChange(picked: ClientSummary | null): Promise<void> {
    deviceSelection.value = null;
    devices.value = [];
    devicesFailed.value = false;

    if (picked === null) {
        return;
    }

    loadingDevices.value = true;

    try {
        devices.value = await lookupDevices(picked.id);

        if (devices.value.length === 0) {
            deviceSelection.value = 'new';
        }
    } catch {
        devicesFailed.value = true;
    } finally {
        loadingDevices.value = false;
    }
}

function submit(confirmed = false): void {
    confirmDuplicate.value = confirmed;
    showDuplicates.value = false;
    form.post(route('work-orders.store'), {
        preserveScroll: true,
        onError: () => {
            void nextTick(() =>
                document.querySelector<HTMLElement>('[aria-invalid="true"], [role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }),
            );
        },
    });
}
</script>

<template>
    <Head :title="$t('work_orders.form.create_title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('work_orders.form.create_title')" :description="$t('work_orders.form.create_description')" />

            <form class="space-y-6" novalidate @submit.prevent="submit(false)">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('work_orders.form.section_client') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ClientPicker v-model="client" :error="errors.client_id" :can-create="can.create_client" @change="onClientChange" />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('work_orders.form.section_device') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p v-if="!client" class="text-sm text-muted-foreground">{{ $t('work_orders.form.device_pick_client') }}</p>
                        <DevicePicker
                            v-else
                            v-model="deviceSelection"
                            v-model:new-device="newDevice"
                            :devices="devices"
                            :options="options"
                            :device-errors="deviceErrors"
                            :error="errors.device_id ?? errors.device"
                            :loading="loadingDevices"
                            :load-error="devicesFailed"
                        />
                    </CardContent>
                </Card>

                <DeviceDuplicatesAlert
                    v-if="showDuplicates"
                    :duplicates="duplicates"
                    :processing="form.processing"
                    @review="showDuplicates = false"
                    @load-anyway="submit(true)"
                />

                <IntakeFields v-model="form" :type="type" :errors="errors" :checklist-required="defaults.checklist_required" />

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('work_orders.form.section_diagnosis') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <FormField
                            :id="`${id}-fee`"
                            :label="$t('work_orders.form.diagnosis_fee')"
                            :help="$t('work_orders.form.diagnosis_fee_help')"
                            :error="errors.diagnosis_fee"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    :id="`${id}-fee`"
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

                        <FormField
                            v-if="feeDiffers"
                            :id="`${id}-fee-note`"
                            :label="$t('work_orders.form.diagnosis_fee_note')"
                            :help="$t('work_orders.form.diagnosis_fee_note_help', { amount: feeFormatter.format(defaults.diagnosis_fee) })"
                            :error="errors.diagnosis_fee_note"
                            required
                        >
                            <template #default="{ describedBy, invalid }">
                                <Textarea
                                    :id="`${id}-fee-note`"
                                    v-model="form.diagnosis_fee_note"
                                    rows="2"
                                    maxlength="255"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>

                        <div class="flex items-start gap-3">
                            <Checkbox
                                :id="`${id}-notify`"
                                class="mt-0.5"
                                :checked="form.notify_client"
                                :aria-describedby="`${id}-notify-help`"
                                @update:checked="(checked) => (form.notify_client = checked === true)"
                            />
                            <div class="grid gap-0.5">
                                <Label :for="`${id}-notify`" class="cursor-pointer">{{ $t('work_orders.form.notify_client') }}</Label>
                                <p :id="`${id}-notify-help`" class="text-xs text-muted-foreground">{{ $t('work_orders.form.notify_client_help') }}</p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                    <Button variant="outline" as-child>
                        <Link :href="route('work-orders.index')">{{ $t('work_orders.form.cancel') }}</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ form.processing ? $t('work_orders.form.saving') : $t('work_orders.form.submit') }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
