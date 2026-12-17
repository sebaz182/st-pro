<script setup lang="ts">
import QuickClientDialog from '@/components/clients/QuickClientDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate } from '@/composables/useFormat';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientFilters, ClientListItem, ClientSort, ClientSummary, Option, Paginated, SortDirection } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle, Mail, Phone, Plus, Search, X, Zap } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    clients: Paginated<ClientListItem>;
    filters: ClientFilters;
    types: Option[];
    sorts: ClientSort[];
    can: {
        create: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.clients'), href: route('clients.index') }];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('clients.index'), {
    q: props.filters.q ?? '',
    type: props.filters.type,
    sort: props.filters.sort,
    direction: props.filters.direction,
});

// Radix Select does not accept empty values: "all" stands for "no filter".
const typeFilter = computed({
    get: () => filters.value.type ?? ALL,
    set: (value: string) => {
        filters.value.type = value === ALL ? null : (value as ClientFilters['type']);
    },
});

const DEFAULT_DIRECTION: Record<ClientSort, SortDirection> = { name: 'asc', created_at: 'desc' };

function sortBy(column: ClientSort): void {
    if (filters.value.sort === column) {
        filters.value.direction = filters.value.direction === 'asc' ? 'desc' : 'asc';

        return;
    }

    filters.value = { ...filters.value, sort: column, direction: DEFAULT_DIRECTION[column] };
}

const sortModel = computed({
    get: () => filters.value.sort,
    set: (value: string) => sortBy(value as ClientSort),
});

const hasFilters = computed(() => filters.value.q !== '' || filters.value.type !== null);

function clearFilters(): void {
    filters.value = { ...filters.value, q: '', type: null };
}

/** Digits (and a leading +) of a phone, to build the tel: link. */
function telHref(phone: string): string {
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

const quickOpen = ref(false);

/** After a quick add or choosing an existing client, go to its record. */
function openClient(client: ClientSummary): void {
    router.visit(route('clients.show', client.id));
}
</script>

<template>
    <Head :title="$t('clients.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('clients.index.title')" :description="$t('clients.index.description')">
                <template v-if="can.create" #actions>
                    <Button variant="outline" @click="quickOpen = true">
                        <Zap aria-hidden="true" />
                        {{ $t('clients.index.quick_create') }}
                    </Button>
                    <Button as-child>
                        <Link :href="route('clients.create')">
                            <Plus aria-hidden="true" />
                            {{ $t('clients.index.create') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <!-- Filters (kept in the query string) -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end" role="search">
                <div class="grid gap-1.5 sm:col-span-2 lg:col-span-1">
                    <Label for="filter-search">{{ $t('clients.index.search') }}</Label>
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
                            :placeholder="$t('clients.index.search_placeholder')"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-type">{{ $t('clients.index.type_filter') }}</Label>
                    <Select v-model="typeFilter">
                        <SelectTrigger id="filter-type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('clients.index.all_types') }}</SelectItem>
                            <SelectItem v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <!-- On narrow screens there is no table header to sort by. -->
                <div class="grid gap-1.5 md:hidden">
                    <Label for="filter-sort">{{ $t('clients.index.sort') }}</Label>
                    <Select v-model="sortModel">
                        <SelectTrigger id="filter-sort">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="sort in sorts" :key="sort" :value="sort">{{ $t(`clients.index.sort_${sort}`) }}</SelectItem>
                        </SelectContent>
                    </Select>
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

                    <!-- Cards on narrow screens -->
                    <div class="md:hidden" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <ul v-if="clients.data.length > 0" class="divide-y">
                            <li v-for="client in clients.data" :key="client.id" class="flex flex-col gap-1.5 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="route('clients.show', client.id)"
                                        class="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {{ client.name }}
                                    </Link>
                                    <Badge variant="outline">{{ client.type_label }}</Badge>
                                </div>
                                <a
                                    v-if="client.mobile_phone"
                                    :href="telHref(client.mobile_phone)"
                                    class="inline-flex items-center gap-2 text-sm underline-offset-4 hover:underline"
                                >
                                    <Phone class="size-4 text-muted-foreground" aria-hidden="true" />
                                    {{ client.mobile_phone }}
                                </a>
                                <p v-if="client.email" class="flex items-center gap-2 break-all text-sm text-muted-foreground">
                                    <Mail class="size-4 shrink-0" aria-hidden="true" />
                                    {{ client.email }}
                                </p>
                                <p v-if="client.document || client.city" class="text-sm text-muted-foreground">
                                    {{ [client.document, client.city].filter(Boolean).join(' · ') }}
                                </p>
                            </li>
                        </ul>
                    </div>

                    <!-- Table on wider screens -->
                    <Table class="hidden md:table" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <SortableHead
                                    :label="$t('clients.columns.name')"
                                    :active="filters.sort === 'name'"
                                    :direction="filters.direction"
                                    @sort="sortBy('name')"
                                />
                                <TableHead>{{ $t('clients.columns.mobile_phone') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ $t('clients.columns.email') }}</TableHead>
                                <TableHead class="hidden xl:table-cell">{{ $t('clients.columns.document') }}</TableHead>
                                <TableHead class="hidden xl:table-cell">{{ $t('clients.columns.city') }}</TableHead>
                                <SortableHead
                                    class="hidden lg:table-cell"
                                    :label="$t('clients.columns.created_at')"
                                    :active="filters.sort === 'created_at'"
                                    :direction="filters.direction"
                                    @sort="sortBy('created_at')"
                                />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="client in clients.data" :key="client.id">
                                <TableCell class="max-w-[18rem]">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Link
                                            :href="route('clients.show', client.id)"
                                            class="truncate font-medium underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            {{ client.name }}
                                        </Link>
                                        <Badge variant="outline">{{ client.type_label }}</Badge>
                                    </div>
                                </TableCell>
                                <TableCell class="whitespace-nowrap">
                                    <a
                                        v-if="client.mobile_phone"
                                        :href="telHref(client.mobile_phone)"
                                        class="underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {{ client.mobile_phone }}
                                    </a>
                                    <span v-else class="text-sm text-muted-foreground">{{ $t('clients.index.no_contact') }}</span>
                                </TableCell>
                                <TableCell class="hidden max-w-[16rem] truncate text-sm lg:table-cell">{{ client.email }}</TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm xl:table-cell">{{ client.document }}</TableCell>
                                <TableCell class="hidden text-sm xl:table-cell">{{ client.city }}</TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm lg:table-cell">{{ formatDate(client.created_at) }}</TableCell>
                            </TableRow>

                            <TableEmpty v-if="clients.data.length === 0" :colspan="6">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('clients.index.empty_filtered') : $t('clients.index.empty') }}
                                    </p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">
                                        {{ $t('ui.common.clear_filters') }}
                                    </Button>
                                    <Button v-else-if="can.create" size="sm" as-child>
                                        <Link :href="route('clients.create')">{{ $t('clients.index.create') }}</Link>
                                    </Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>

                    <!-- Empty state on narrow screens -->
                    <div v-if="clients.data.length === 0" class="flex flex-col items-center gap-3 px-4 py-12 text-center md:hidden">
                        <p class="text-muted-foreground">
                            {{ hasFilters ? $t('clients.index.empty_filtered') : $t('clients.index.empty') }}
                        </p>
                        <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{ $t('ui.common.clear_filters') }}</Button>
                        <Button v-else-if="can.create" size="sm" as-child>
                            <Link :href="route('clients.create')">{{ $t('clients.index.create') }}</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Pagination :paginator="clients" />
        </div>

        <QuickClientDialog v-if="can.create" v-model:open="quickOpen" @created="openClient" @selected="openClient" />
    </AppLayout>
</template>
