<script setup lang="ts">
import ClientForm from '@/components/clients/ClientForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientDuplicate, ClientFields, ClientOptions } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const props = defineProps<{
    client: ClientFields & { id: number };
    options: ClientOptions;
    duplicates: ClientDuplicate[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: props.client.name, href: route('clients.show', props.client.id) },
    { title: trans('clients.edit.title'), href: route('clients.edit', props.client.id) },
];
</script>

<template>
    <Head :title="$t('clients.edit.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('clients.edit.title')" :description="$t('clients.edit.description', { name: client.name })" />

            <ClientForm
                :initial="client"
                :options="options"
                :duplicates="duplicates"
                method="put"
                :url="route('clients.update', client.id)"
                :submit-label="$t('clients.edit.submit')"
                :cancel-href="route('clients.show', client.id)"
            />
        </div>
    </AppLayout>
</template>
