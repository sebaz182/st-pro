<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateTime, isIsoDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientHistoryItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ArrowLeft, ArrowRight } from 'lucide-vue-next';

const props = defineProps<{
    client: { id: number; name: string };
    activities: Paginated<ClientHistoryItem>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: props.client.name, href: route('clients.show', props.client.id) },
    { title: trans('clients.show.history'), href: route('clients.history', props.client.id) },
];

/** Human readable value of a logged field. */
function display(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return trans('ui.common.empty_value');
    }

    if (typeof value === 'boolean') {
        return value ? trans('ui.common.yes') : trans('ui.common.no');
    }

    if (isIsoDateTime(value)) {
        return formatDateTime(value) ?? value;
    }

    return typeof value === 'object' ? JSON.stringify(value) : String(value);
}

function eventVariant(event: string | null): 'success' | 'destructive' | 'secondary' {
    if (event === 'created') {
        return 'success';
    }

    return event === 'deleted' ? 'destructive' : 'secondary';
}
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
                    <ol v-if="activities.data.length > 0" class="divide-y">
                        <li v-for="activity in activities.data" :key="activity.id" class="flex flex-col gap-3 p-4">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Badge :variant="eventVariant(activity.event)">{{ activity.event_label ?? $t('ui.common.unknown') }}</Badge>
                                    <span class="text-sm text-muted-foreground">
                                        {{ activity.causer ? $t('clients.history.by', { name: activity.causer }) : $t('clients.history.no_causer') }}
                                    </span>
                                </div>
                                <time :datetime="activity.created_at ?? undefined" class="whitespace-nowrap text-sm text-muted-foreground">
                                    {{ formatDateTime(activity.created_at) }}
                                </time>
                            </div>

                            <dl v-if="activity.changes.length > 0" class="grid gap-2 text-sm lg:grid-cols-2">
                                <div v-for="change in activity.changes" :key="change.field" class="grid gap-1 rounded-md border bg-muted/30 p-3">
                                    <dt class="font-medium">{{ change.label }}</dt>
                                    <dd class="flex flex-wrap items-center gap-2">
                                        <span class="sr-only">{{ $t('clients.history.before') }}:</span>
                                        <span
                                            class="break-all rounded bg-red-50 px-1.5 py-0.5 text-red-800 line-through dark:bg-red-500/10 dark:text-red-300"
                                        >
                                            {{ display(change.old) }}
                                        </span>
                                        <ArrowRight class="size-4 text-muted-foreground" aria-hidden="true" />
                                        <span class="sr-only">{{ $t('clients.history.after') }}:</span>
                                        <span
                                            class="break-all rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300"
                                        >
                                            {{ display(change.new) }}
                                        </span>
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ol>
                    <p v-else class="px-4 py-12 text-center text-muted-foreground">{{ $t('clients.history.empty') }}</p>
                </CardContent>
            </Card>

            <Pagination :paginator="activities" />
        </div>
    </AppLayout>
</template>
