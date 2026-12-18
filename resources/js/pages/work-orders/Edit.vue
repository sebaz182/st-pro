<script setup lang="ts">
import DeviceDuplicatesAlert from '@/components/devices/DeviceDuplicatesAlert.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import DevicePicker from '@/components/work-orders/DevicePicker.vue';
import IntakeFields from '@/components/work-orders/IntakeFields.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    BreadcrumbItem,
    CatalogFault,
    CatalogOptions,
    ChecklistEntry,
    ClientDeviceOption,
    DeviceDuplicate,
    DeviceFormValue,
    IntakeFormData,
    PasswordType,
} from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps<{
    work_order: {
        id: number;
        number: number;
        code: string;
        status: string;
        editable: boolean;
        client: { id: number | null; name: string | null };
        device_id: number;
        device_type_id: number | null;
        problem_description: string;
        reported_faults: CatalogFault[];
        intake_checklist: ChecklistEntry[];
        accessories: string[];
        accessories_other: string | null;
        physical_condition: string | null;
        data_backup_authorized: boolean;
        brought_by_name: string | null;
        brought_by_phone: string | null;
        notify_client: boolean;
        has_password: boolean;
        password_type: PasswordType | null;
    };
    devices: ClientDeviceOption[];
    options: CatalogOptions;
    duplicates: DeviceDuplicate[];
}>();

const order = props.work_order;
const orderUrl = route('work-orders.show', order.number);

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: order.code, href: orderUrl },
    { title: trans('work_orders.actions.edit'), href: route('work-orders.edit', order.number) },
];

const deviceSelection = ref<number | 'new' | null>(order.device_id);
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

const form = useForm<IntakeFormData>({
    problem_description: order.problem_description,
    reported_fault_ids: order.reported_faults.map((fault) => fault.id),
    intake_checklist: order.intake_checklist.map((entry) => ({
        key: entry.key,
        label: entry.label,
        result: entry.result ?? '',
        note: entry.note ?? '',
    })),
    accessories: [...order.accessories],
    accessories_other: order.accessories_other ?? '',
    physical_condition: order.physical_condition ?? '',
    data_backup_authorized: order.data_backup_authorized,
    device_password_type: '',
    device_password: '',
    remove_device_password: false,
    brought_by_name: order.brought_by_name ?? '',
    brought_by_phone: order.brought_by_phone ?? '',
    notify_client: order.notify_client,
});

form.transform((data) => ({
    ...data,
    device_id: typeof deviceSelection.value === 'number' ? deviceSelection.value : null,
    device: deviceSelection.value === 'new' ? { ...newDevice.value, confirm_duplicate: confirmDuplicate.value } : null,
    device_password_type: data.device_password_type === '' ? null : data.device_password_type,
    device_password: data.device_password === '' ? null : data.device_password,
    intake_checklist: data.intake_checklist.map(({ key, result, note }) => ({ key, result: result === '' ? null : result, note })),
}));

const errors = computed(() => form.errors as Record<string, string | undefined>);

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
            : (props.devices.find((device) => device.id === deviceSelection.value)?.device_type_id ?? order.device_type_id);

    return props.options.types.find((item) => item.id === typeId) ?? null;
});

watch(
    () => errors.value.duplicates,
    (message) => {
        showDuplicates.value = !!message && props.duplicates.length > 0;
    },
);

function submit(confirmed = false): void {
    confirmDuplicate.value = confirmed;
    showDuplicates.value = false;
    form.put(route('work-orders.update', order.number), {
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
    <Head :title="$t('work_orders.edit.title', { code: order.code })" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('work_orders.edit.title', { code: order.code })" :description="$t('work_orders.edit.description')" />

            <template v-if="!order.editable">
                <Alert>
                    <AlertDescription>{{ $t('work_orders.edit.closed') }}</AlertDescription>
                </Alert>
                <div>
                    <Button variant="outline" as-child>
                        <Link :href="orderUrl">{{ $t('work_orders.edit.back') }}</Link>
                    </Button>
                </div>
            </template>

            <form v-else class="space-y-6" novalidate @submit.prevent="submit(false)">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('work_orders.form.section_client') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-1 text-sm">
                        <p class="text-base font-medium">{{ order.client.name }}</p>
                        <p class="text-muted-foreground">{{ $t('work_orders.edit.client_fixed') }}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('work_orders.form.section_device') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <DevicePicker
                            v-model="deviceSelection"
                            v-model:new-device="newDevice"
                            :devices="devices"
                            :options="options"
                            :device-errors="deviceErrors"
                            :error="errors.device_id ?? errors.device"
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

                <IntakeFields
                    v-model="form"
                    :type="type"
                    :errors="errors"
                    :existing-password-type="order.has_password ? order.password_type : null"
                    :saved-faults="order.reported_faults"
                />

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                    <Button variant="outline" as-child>
                        <Link :href="orderUrl">{{ $t('work_orders.form.cancel') }}</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ form.processing ? $t('work_orders.form.saving') : $t('work_orders.edit.submit') }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
