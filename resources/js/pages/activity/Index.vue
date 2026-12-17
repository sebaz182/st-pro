<script setup lang="ts">
import DateInput from '@/components/DateInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDateTime, isIsoDateTime } from '@/composables/useFormat';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ActivityFilters, ActivityItem, BreadcrumbItem, Option, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ArrowRight, ChevronDown, LoaderCircle, X } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    activities: Paginated<ActivityItem>;
    filters: ActivityFilters;
    causers: { id: number; name: string }[];
    subject_types: Option[];
    events: Option[];
    logs: Option[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.activity'), href: route('activity.index') }];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('activity.index'), {
    log: props.filters.log,
    causer: props.filters.causer,
    subject_type: props.filters.subject_type,
    event: props.filters.event,
    from: props.filters.from,
    to: props.filters.to,
});

/** Two-way binding between a Radix Select (which cannot hold empty values) and a nullable filter. */
function selectModel(key: 'log' | 'causer' | 'subject_type' | 'event') {
    return computed({
        get: () => (filters.value[key] === null || filters.value[key] === undefined ? ALL : String(filters.value[key])),
        set: (value: string) => {
            if (key === 'causer') {
                filters.value.causer = value === ALL ? null : Number(value);
            } else {
                filters.value[key] = value === ALL ? null : value;
            }
        },
    });
}

const logFilter = selectModel('log');
const causerFilter = selectModel('causer');
const subjectTypeFilter = selectModel('subject_type');
const eventFilter = selectModel('event');

// Native date inputs give '' when cleared.
const fromFilter = computed({
    get: () => filters.value.from ?? '',
    set: (value: string) => {
        filters.value.from = value || null;
    },
});

const toFilter = computed({
    get: () => filters.value.to ?? '',
    set: (value: string) => {
        filters.value.to = value || null;
    },
});

const hasFilters = computed(() => Object.values(filters.value).some((value) => value !== null && value !== undefined && value !== ''));

function clearFilters(): void {
    filters.value = { log: null, causer: null, subject_type: null, event: null, from: null, to: null };
}

/** Human readable value of a logged field or context entry. */
function display(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return trans('ui.common.empty_value');
    }

    if (typeof value === 'boolean') {
        return value ? trans('ui.common.yes') : trans('ui.common.no');
    }

    if (Array.isArray(value)) {
        return value.length > 0 ? value.map((item) => display(item)).join(', ') : trans('ui.common.empty_value');
    }

    if (isIsoDateTime(value)) {
        return formatDateTime(value) ?? value;
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value);
}

function hasDetails(activity: ActivityItem): boolean {
    return activity.changes.length > 0 || activity.context.length > 0;
}

function eventVariant(event: string | null): 'success' | 'warning' | 'destructive' | 'secondary' {
    switch (event) {
        case 'created':
        case 'activated':
        case 'invitation_accepted':
        case 'login':
            return 'success';
        case 'deleted':
        case 'deactivated':
        case 'login_failed':
            return 'destructive';
        case 'invitation_sent':
        case 'invitation_resent':
        case 'password_reset_sent':
        case 'email_changed':
        case 'password_changed':
            return 'warning';
        default:
            return 'secondary';
    }
}
</script>

<template>
    <Head :title="$t('activity.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('activity.index.title')" :description="$t('activity.index.description')" />

            <!-- Filters (kept in the query string) -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[repeat(6,minmax(0,1fr))_auto] xl:items-end" role="search">
                <div class="grid gap-1.5">
                    <Label for="filter-log">{{ $t('activity.filters.log') }}</Label>
                    <Select v-model="logFilter">
                        <SelectTrigger id="filter-log">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('activity.filters.all_logs') }}</SelectItem>
                            <SelectItem v-for="log in logs" :key="log.value" :value="log.value">{{ log.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-causer">{{ $t('activity.filters.causer') }}</Label>
                    <Select v-model="causerFilter">
                        <SelectTrigger id="filter-causer">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('activity.filters.all_causers') }}</SelectItem>
                            <SelectItem v-for="causer in causers" :key="causer.id" :value="String(causer.id)">{{ causer.name }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-subject-type">{{ $t('activity.filters.subject_type') }}</Label>
                    <Select v-model="subjectTypeFilter">
                        <SelectTrigger id="filter-subject-type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('activity.filters.all_subject_types') }}</SelectItem>
                            <SelectItem v-for="type in subject_types" :key="type.value" :value="type.value">{{ type.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-event">{{ $t('activity.filters.event') }}</Label>
                    <Select v-model="eventFilter">
                        <SelectTrigger id="filter-event">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('activity.filters.all_events') }}</SelectItem>
                            <SelectItem v-for="event in events" :key="event.value" :value="event.value">{{ event.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-from">{{ $t('activity.filters.from') }}</Label>
                    <DateInput id="filter-from" v-model="fromFilter" class="w-full" :max="toFilter || undefined" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-to">{{ $t('activity.filters.to') }}</Label>
                    <DateInput id="filter-to" v-model="toFilter" class="w-full" :min="fromFilter || undefined" />
                </div>

                <Button v-if="hasFilters" variant="ghost" class="justify-self-start" @click="clearFilters">
                    <X aria-hidden="true" />
                    {{ $t('ui.common.clear_filters') }}
                </Button>
            </div>

            <Card class="relative overflow-hidden">
                <CardContent class="p-0">
                    <div v-if="loading" class="absolute right-3 top-3 z-10" role="status">
                        <LoaderCircle class="size-4 animate-spin text-muted-foreground" aria-hidden="true" />
                        <span class="sr-only">{{ $t('ui.common.loading') }}</span>
                    </div>

                    <ul v-if="activities.data.length > 0" class="divide-y" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <li v-for="activity in activities.data" :key="activity.id">
                            <Collapsible v-slot="{ open }">
                                <div class="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <Badge :variant="eventVariant(activity.event)">{{
                                                activity.event_label ?? $t('ui.common.unknown')
                                            }}</Badge>
                                            <span class="font-medium">{{ activity.description }}</span>
                                            <Badge v-if="activity.log_label" variant="outline">{{ activity.log_label }}</Badge>
                                        </div>
                                        <p class="text-sm text-muted-foreground">
                                            <template v-if="activity.subject">
                                                {{ activity.subject.type_label }}:
                                                <span class="text-foreground">{{ activity.subject.label ?? '#' + activity.subject.id }}</span>
                                                <span v-if="!activity.subject.exists || activity.subject.deleted">
                                                    {{ $t('activity.index.deleted_subject') }}</span
                                                >
                                                ·
                                            </template>
                                            <span v-if="activity.causer">{{ $t('activity.index.by', { name: activity.causer.name }) }}</span>
                                            <span v-else>{{ $t('activity.index.no_causer') }}</span>
                                        </p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-2 sm:flex-col sm:items-end">
                                        <time :datetime="activity.created_at ?? undefined" class="whitespace-nowrap text-sm text-muted-foreground">
                                            {{ formatDateTime(activity.created_at) }}
                                        </time>
                                        <CollapsibleTrigger v-if="hasDetails(activity)" as-child>
                                            <Button variant="ghost" size="sm" class="ml-auto sm:ml-0">
                                                {{ open ? $t('ui.common.hide_details') : $t('ui.common.show_details') }}
                                                <ChevronDown class="transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
                                            </Button>
                                        </CollapsibleTrigger>
                                    </div>
                                </div>

                                <CollapsibleContent>
                                    <div class="grid gap-4 border-t bg-muted/40 p-4 lg:grid-cols-2">
                                        <section v-if="activity.changes.length > 0" class="space-y-2">
                                            <h3 class="text-sm font-medium">{{ $t('activity.index.changes') }}</h3>
                                            <dl class="grid gap-2 text-sm">
                                                <div
                                                    v-for="change in activity.changes"
                                                    :key="change.field"
                                                    class="grid gap-1 rounded-md border bg-background p-3"
                                                >
                                                    <dt class="font-medium">{{ change.label }}</dt>
                                                    <dd class="flex flex-wrap items-center gap-2">
                                                        <span class="sr-only">{{ $t('activity.index.before') }}:</span>
                                                        <span
                                                            class="rounded bg-red-50 px-1.5 py-0.5 text-red-800 line-through dark:bg-red-500/10 dark:text-red-300"
                                                        >
                                                            {{ display(change.old) }}
                                                        </span>
                                                        <ArrowRight class="size-4 text-muted-foreground" aria-hidden="true" />
                                                        <span class="sr-only">{{ $t('activity.index.after') }}:</span>
                                                        <span
                                                            class="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300"
                                                        >
                                                            {{ display(change.new) }}
                                                        </span>
                                                    </dd>
                                                </div>
                                            </dl>
                                        </section>

                                        <section v-if="activity.context.length > 0" class="space-y-2">
                                            <h3 class="text-sm font-medium">{{ $t('activity.index.context') }}</h3>
                                            <dl class="grid gap-2 rounded-md border bg-background p-3 text-sm">
                                                <div
                                                    v-for="item in activity.context"
                                                    :key="item.key"
                                                    class="grid gap-0.5 sm:grid-cols-[10rem_1fr] sm:gap-2"
                                                >
                                                    <dt class="text-muted-foreground">{{ item.label }}</dt>
                                                    <dd class="break-all">{{ display(item.value) }}</dd>
                                                </div>
                                            </dl>
                                        </section>
                                    </div>
                                </CollapsibleContent>
                            </Collapsible>
                        </li>
                    </ul>

                    <div v-else class="flex flex-col items-center gap-3 px-4 py-14 text-center">
                        <p class="text-muted-foreground">
                            {{ hasFilters ? $t('activity.index.empty_filtered') : $t('activity.index.empty') }}
                        </p>
                        <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">
                            {{ $t('ui.common.clear_filters') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Pagination :paginator="activities" />
        </div>
    </AppLayout>
</template>
