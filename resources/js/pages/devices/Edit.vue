<script setup lang="ts">
import DeviceForm from '@/components/devices/DeviceForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, CatalogOptions, DeviceDuplicate, DeviceEditData, DeviceFormValue } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const props = defineProps<{
    device: DeviceEditData;
    options: CatalogOptions;
    duplicates: DeviceDuplicate[];
}>();

const deviceName = [props.device.brand, props.device.model ?? props.device.type].filter(Boolean).join(' ') || trans('devices.edit.title');

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.devices'), href: route('devices.index') },
    { title: deviceName, href: route('devices.show', props.device.id) },
    { title: trans('devices.edit.title'), href: route('devices.edit', props.device.id) },
];

// The type, brand or model the device has may have been deactivated since: they
// are not in the lists, so they are added to keep showing the current value.
const options: CatalogOptions = {
    types: [...props.options.types],
    brands: [...props.options.brands],
    models: [...(props.options.models ?? [])],
};

if (!options.types.some((type) => type.id === props.device.device_type_id)) {
    options.types.push({
        id: props.device.device_type_id,
        name: props.device.type ?? '',
        requires_imei: props.device.imei_unavailable,
        accessory_options: [],
        intake_checklist: [],
    });
}

if (!options.brands.some((brand) => brand.id === props.device.device_brand_id)) {
    options.brands.push({ id: props.device.device_brand_id, name: props.device.brand ?? '' });
}

if (props.device.device_model_id && !options.models?.some((model) => model.id === props.device.device_model_id)) {
    options.models?.push({
        id: props.device.device_model_id,
        name: props.device.model ?? '',
        device_brand_id: props.device.device_brand_id,
        device_type_id: props.device.device_type_id,
    });
}

const initial: DeviceFormValue = {
    device_type_id: props.device.device_type_id,
    device_brand_id: props.device.device_brand_id,
    device_model_id: props.device.device_model_id,
    variant: props.device.variant ?? '',
    serial_number: props.device.serial_number ?? '',
    // Sent again on every save: a device with the IMEI pending keeps it pending.
    imei_unavailable: props.device.imei_unavailable,
    notes: props.device.notes ?? '',
};
</script>

<template>
    <Head :title="$t('devices.edit.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('devices.edit.title')" :description="$t('devices.edit.description', { client: device.client.name ?? '' })" />

            <DeviceForm
                :client="device.client"
                :initial="initial"
                :options="options"
                :duplicates="duplicates"
                method="put"
                :url="route('devices.update', device.id)"
                :submit-label="$t('devices.edit.submit')"
                :cancel-href="route('devices.show', device.id)"
            />
        </div>
    </AppLayout>
</template>
