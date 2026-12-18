<script setup lang="ts">
import DateInput from '@/components/DateInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import StatusBadge from '@/components/work-orders/StatusBadge.vue';
import { formatDateTime, formatDay } from '@/composables/useFormat';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated, SortDirection, WorkOrderFilters, WorkOrderListItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle, Plus, Search, X } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    orders: Paginated<WorkOrderListItem>;
    filters: WorkOrderFilters;
    tabs: { value: string; label: string }[];
    technicians: { id: number; name: string }[];
    sorts: string[];
    can: { create: boolean; create_url: string | null };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.work_orders'), href: route('work-orders.index') }];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('work-orders.index'), {
    q: props.filters.q ?? '',
    tab: props.filters.tab,
    technician: props.filters.technician_id,
    mine: props.filters.mine ? 1 : '',
    overdue: props.filters.overdue ? 1 : '',
    quote_expired: props.filters.quote_expired ? 1 : '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    sort: props.filters.sort,
    direction: props.filters.direction,
});

const technicianFilter = computed({
    get: () => (filters.value.technician === null ? ALL : String(filters.value.technician)),
    set: (value: string) => {
        filters.value.technician = value === ALL ? null : Number(value);
    },
});

const mine = computed({
    get: () => filters.value.mine === 1,
    set: (checked: boolean) => (filters.value.mine = checked ? 1 : ''),
});

const overdue = computed({
    get: () => filters.value.overdue === 1,
    set: (checked: boolean) => (filters.value.overdue = checked ? 1 : ''),
});

const quoteExpired = computed({
    get: () => filters.value.quote_expired === 1,
    set: (checked: boolean) => (filters.value.quote_expired = checked ? 1 : ''),
});

const from = computed({ get: () => String(filters.value.from ?? ''), set: (value: string) => (filters.value.from = value) });
const to = computed({ get: () => String(filters.value.to ?? ''), set: (value: string) => (filters.value.to = value) });

// The quick tab is not a "filter to clear": the rest is.
const hasFilters = computed(
    () =>
        filters.value.q !== '' ||
        filters.value.technician !== null ||
        filters.value.mine === 1 ||
        filters.value.overdue === 1 ||
        filters.value.quote_expired === 1 ||
        filters.value.from !== '' ||
        filters.value.to !== '',
);

function clearFilters(): void {
    filters.value = { ...filters.value, q: '', technician: null, mine: '', overdue: '', quote_expired: '', from: '', to: '' };
}

function sortBy(column: string): void {
    if (filters.value.sort === column) {
        filters.value.direction = filters.value.direction === 'asc' ? 'desc' : 'asc';
    } else {
        filters.value.sort = column;
        filters.value.direction = 'desc';
    }
}

const direction = computed(() => filters.value.direction as SortDirection);
const isEmpty = computed(() => props.orders.data.length === 0);
</script>

<template>
    <Head :title="$t('work_orders.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('work_orders.index.title')" :description="$t('work_orders.index.description')">
                <template #actions>
                    <Button v-if="can.create && can.create_url" as-child>
                        <Link :href="can.create_url">
                            <Plus aria-hidden="true" />
                            {{ $t('work_orders.index.new') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="-mx-4 overflow-x-auto px-4 md:mx-0 md:px-0">
                <div class="flex w-max gap-2" role="group" :aria-label="$t('work_orders.index.tabs_label')">
                    <Button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        size="sm"
                        :variant="filters.tab === tab.value ? 'default' : 'outline'"
                        :aria-pressed="filters.tab === tab.value"
                        @click="filters.tab = tab.value"
                    >
                        {{ tab.label }}
                    </Button>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" role="search">
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="filter-search">{{ $t('work_orders.index.search') }}</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="filter-search"
                            v-model="filters.q"
                            type="search"
                            class="pl-9"
                            maxlength="100"
                            :placeholder="$t('work_orders.index.search_placeholder')"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="filter-technician">{{ $t('work_orders.index.technician') }}</Label>
                    <Select v-model="technicianFilter">
                        <SelectTrigger id="filter-technician">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('work_orders.index.all_technicians') }}</SelectItem>
                            <SelectItem v-for="technician in technicians" :key="technician.id" :value="String(technician.id)">{{
                                technician.name
                            }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-from">{{ $t('work_orders.index.from') }}</Label>
                    <DateInput id="filter-from" v-model="from" class="w-full" :max="to || undefined" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-to">{{ $t('work_orders.index.to') }}</Label>
                    <DateInput id="filter-to" v-model="to" class="w-full" :min="from || undefined" />
                </div>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 sm:col-span-2">
                    <div class="flex items-center gap-2">
                        <Checkbox id="filter-mine" :checked="mine" @update:checked="(checked) => (mine = checked === true)" />
                        <Label for="filter-mine" class="cursor-pointer font-normal">{{ $t('work_orders.index.mine') }}</Label>
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox id="filter-overdue" :checked="overdue" @update:checked="(checked) => (overdue = checked === true)" />
                        <Label for="filter-overdue" class="cursor-pointer font-normal">{{ $t('work_orders.index.overdue') }}</Label>
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="filter-quote-expired"
                            :checked="quoteExpired"
                            @update:checked="(checked) => (quoteExpired = checked === true)"
                        />
                        <Label for="filter-quote-expired" class="cursor-pointer font-normal">{{ $t('work_orders.index.quote_expired') }}</Label>
                    </div>
                    <Button v-if="hasFilters" variant="ghost" size="sm" @click="clearFilters">
                        <X aria-hidden="true" />
                        {{ $t('ui.common.clear_filters') }}
                    </Button>
                </div>
            </div>

            <Card class="relative overflow-hidden">
                <CardContent class="p-0">
                    <div v-if="loading" class="absolute right-3 top-3 z-10" role="status">
                        <LoaderCircle class="size-4 animate-spin text-muted-foreground" aria-hidden="true" />
                        <span class="sr-only">{{ $t('ui.common.loading') }}</span>
                    </div>

                    <!-- Cards on narrow screens -->
                    <div class="md:hidden" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <ul v-if="!isEmpty" class="divide-y">
                            <li v-for="order in orders.data" :key="order.id" class="flex flex-col gap-1.5 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link :href="order.url" class="font-semibold underline-offset-4 hover:underline focus-visible:underline">{{
                                        order.code
                                    }}</Link>
                                    <StatusBadge :status="order.status" :label="order.status_label" />
                                    <Badge v-if="order.overdue" variant="destructive">{{ $t('work_orders.index.overdue_badge') }}</Badge>
                                    <Badge v-if="order.quote_expired" variant="warning">{{ $t('quotes.expired_badge') }}</Badge>
                                </div>
                                <p class="text-sm font-medium">{{ order.client }}</p>
                                <p v-if="order.device" class="text-sm text-muted-foreground">{{ order.device }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ order.technician ?? $t('work_orders.index.unassigned') }} · {{ formatDay(order.received_at) }}
                                    <template v-if="order.estimated_delivery_on">
                                        · {{ $t('work_orders.show.estimated', { date: formatDay(order.estimated_delivery_on) ?? '' }) }}
                                    </template>
                                </p>
                            </li>
                        </ul>
                    </div>

                    <!-- Table on wider screens -->
                    <Table class="hidden md:table" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <SortableHead
                                    :label="$t('work_orders.index.columns.order')"
                                    :active="filters.sort === 'number'"
                                    :direction="direction"
                                    @sort="sortBy('number')"
                                />
                                <TableHead>{{ $t('work_orders.index.columns.client') }}</TableHead>
                                <TableHead>{{ $t('work_orders.index.columns.device') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ $t('work_orders.index.columns.technician') }}</TableHead>
                                <TableHead>{{ $t('work_orders.index.columns.status') }}</TableHead>
                                <SortableHead
                                    :label="$t('work_orders.index.columns.received_at')"
                                    :active="filters.sort === 'received_at'"
                                    :direction="direction"
                                    class="hidden lg:table-cell"
                                    @sort="sortBy('received_at')"
                                />
                                <TableHead class="hidden xl:table-cell">{{ $t('work_orders.index.columns.estimated') }}</TableHead>
                                <TableHead class="hidden xl:table-cell">{{ $t('work_orders.index.columns.days') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="order in orders.data" :key="order.id">
                                <TableCell class="whitespace-nowrap">
                                    <Link :href="order.url" class="font-semibold underline-offset-4 hover:underline focus-visible:underline">{{
                                        order.code
                                    }}</Link>
                                </TableCell>
                                <TableCell class="max-w-[14rem]">
                                    <p class="truncate font-medium">{{ order.client }}</p>
                                    <p v-if="order.client_mobile" class="truncate text-xs text-muted-foreground">{{ order.client_mobile }}</p>
                                </TableCell>
                                <TableCell class="max-w-[16rem] truncate text-sm">{{ order.device }}</TableCell>
                                <TableCell class="hidden max-w-[10rem] truncate text-sm lg:table-cell">{{
                                    order.technician ?? $t('work_orders.index.unassigned')
                                }}</TableCell>
                                <TableCell>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <StatusBadge :status="order.status" :label="order.status_label" />
                                        <Badge v-if="order.overdue" variant="destructive">{{ $t('work_orders.index.overdue_badge') }}</Badge>
                                        <Badge v-if="order.quote_expired" variant="warning">{{ $t('quotes.expired_badge') }}</Badge>
                                    </div>
                                </TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm lg:table-cell">{{ formatDateTime(order.received_at) }}</TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm xl:table-cell">{{
                                    formatDay(order.estimated_delivery_on) ?? '-'
                                }}</TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm xl:table-cell">
                                    <span :title="$t('work_orders.index.days_label', { count: String(order.days_in_status) })">{{
                                        $t('work_orders.index.days_short', { count: String(order.days_in_status) })
                                    }}</span>
                                </TableCell>
                            </TableRow>

                            <TableEmpty v-if="isEmpty" :colspan="8">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('work_orders.index.empty_filtered') : $t('work_orders.index.empty') }}
                                    </p>
                                    <p v-if="!hasFilters" class="text-sm text-muted-foreground">{{ $t('work_orders.index.empty_hint') }}</p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{
                                        $t('ui.common.clear_filters')
                                    }}</Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>

                    <div v-if="isEmpty" class="flex flex-col items-center gap-3 px-4 py-12 text-center md:hidden">
                        <p class="text-muted-foreground">{{ hasFilters ? $t('work_orders.index.empty_filtered') : $t('work_orders.index.empty') }}</p>
                        <p v-if="!hasFilters" class="text-sm text-muted-foreground">{{ $t('work_orders.index.empty_hint') }}</p>
                        <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{ $t('ui.common.clear_filters') }}</Button>
                    </div>
                </CardContent>
            </Card>

            <Pagination :paginator="orders" />
        </div>
    </AppLayout>
</template>
