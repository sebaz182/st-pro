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
    work_order: { id: number; code: string; url: string };
    activities: Paginated<ClientHistoryItem>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.work_orders'), href: route('work-orders.index') },
    { title: props.work_order.code, href: props.work_order.url },
    { title: trans('work_orders.actions.history'), href: `${props.work_order.url}/history` },
];
</script>

<template>
    <Head :title="$t('work_orders.history.title', { code: work_order.code })" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('work_orders.history.title', { code: work_order.code })" :description="$t('work_orders.history.description')">
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="work_order.url">
                            <ArrowLeft aria-hidden="true" />
                            {{ $t('work_orders.history.back') }}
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
