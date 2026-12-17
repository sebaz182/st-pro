<script setup lang="ts">
import ClientForm from '@/components/clients/ClientForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientDuplicate, ClientOptions, ClientType } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const props = defineProps<{
    options: ClientOptions;
    defaults: { type: ClientType; tax_condition: string };
    duplicates: ClientDuplicate[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: trans('clients.create.title'), href: route('clients.create') },
];
</script>

<template>
    <Head :title="$t('clients.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('clients.create.title')" :description="$t('clients.create.description')" />

            <ClientForm
                :initial="props.defaults"
                :options="options"
                :duplicates="duplicates"
                method="post"
                :url="route('clients.store')"
                :submit-label="$t('clients.create.submit')"
                :cancel-href="route('clients.index')"
            />
        </div>
    </AppLayout>
</template>
