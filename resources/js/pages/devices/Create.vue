<script setup lang="ts">
import DeviceForm from '@/components/devices/DeviceForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, CatalogOptions, DeviceDuplicate, DeviceFormValue } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const props = defineProps<{
    client: { id: number; name: string };
    options: CatalogOptions;
    duplicates: DeviceDuplicate[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: props.client.name, href: route('clients.show', props.client.id) },
    { title: trans('devices.create.title'), href: route('clients.devices.create', props.client.id) },
];

const initial: DeviceFormValue = {
    device_type_id: null,
    device_brand_id: null,
    device_model_id: null,
    variant: '',
    serial_number: '',
    imei_unavailable: false,
    notes: '',
};
</script>

<template>
    <Head :title="$t('devices.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('devices.create.title')" :description="$t('devices.create.description', { client: client.name })" />

            <DeviceForm
                :client="client"
                :initial="initial"
                :options="options"
                :duplicates="duplicates"
                method="post"
                :url="route('clients.devices.store', client.id)"
                :submit-label="$t('devices.create.submit')"
                :cancel-href="route('clients.show', client.id)"
            />
        </div>
    </AppLayout>
</template>
