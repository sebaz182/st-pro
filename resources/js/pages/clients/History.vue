<script setup lang="ts">
import HistoryTimeline from '@/components/HistoryTimeline.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientHistoryItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ArrowLeft } from 'lucide-vue-next';

const props = defineProps<{
    client: { id: number; name: string };
    activities: Paginated<ClientHistoryItem>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: props.client.name, href: route('clients.show', props.client.id) },
    { title: trans('clients.show.history'), href: route('clients.history', props.client.id) },
];
</script>

<template>
    <Head :title="$t('clients.history.title', { name: client.name })" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('clients.history.title', { name: client.name })" :description="$t('clients.history.description')">
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="route('clients.show', client.id)">
                            <ArrowLeft aria-hidden="true" />
                            {{ $t('clients.history.back') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <Card>
                <CardContent class="p-0">
                    <HistoryTimeline :activities="activities.data" />
                </CardContent>
            </Card>

            <Pagination :paginator="activities" />
        </div>
    </AppLayout>
</template>
