<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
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
import type { BreadcrumbItem, DeviceListFilters, DeviceListItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle, Search, X } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    devices: Paginated<DeviceListItem>;
    filters: DeviceListFilters;
    types: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.devices'), href: route('devices.index') }];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('devices.index'), {
    q: props.filters.q ?? '',
    type: props.filters.type,
});

// Radix Select does not accept empty values: "all" stands for "no filter".
const typeFilter = computed({
    get: () => (filters.value.type === null ? ALL : String(filters.value.type)),
    set: (value: string) => {
        filters.value.type = value === ALL ? null : Number(value);
    },
});

const hasFilters = computed(() => filters.value.q !== '' || filters.value.type !== null);

function clearFilters(): void {
    filters.value = { q: '', type: null };
}
</script>

<template>
    <Head :title="$t('devices.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('devices.index.title')" :description="$t('devices.index.description')" />

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] lg:items-end" role="search">
                <div class="grid gap-1.5 sm:col-span-2 lg:col-span-1">
                    <Label for="filter-search">{{ $t('devices.index.search') }}</Label>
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
                            :placeholder="$t('devices.index.search_placeholder')"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-type">{{ $t('devices.index.type_filter') }}</Label>
                    <Select v-model="typeFilter">
                        <SelectTrigger id="filter-type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('devices.index.all_types') }}</SelectItem>
                            <SelectItem v-for="type in types" :key="type.id" :value="String(type.id)">{{ type.name }}</SelectItem>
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
                        <ul v-if="devices.data.length > 0" class="divide-y">
                            <li v-for="device in devices.data" :key="device.id" class="flex flex-col gap-1.5 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="route('devices.show', device.id)"
                                        class="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {{ device.name }}
                                    </Link>
                                    <Badge v-if="device.type" variant="outline">{{ device.type }}</Badge>
                                </div>
                                <p v-if="device.variant" class="text-sm text-muted-foreground">{{ device.variant }}</p>
                                <p class="text-sm">
                                    <span class="text-muted-foreground">{{ device.serial_label }}:</span>
                                    <span v-if="device.serial_number" class="font-mono"> {{ device.serial_number }}</span>
                                    <span v-else class="text-muted-foreground"> {{ $t('devices.index.no_serial') }}</span>
                                </p>
                                <p v-if="device.client" class="text-sm text-muted-foreground">{{ device.client }}</p>
                            </li>
                        </ul>
                    </div>

                    <!-- Table on wider screens -->
                    <Table class="hidden md:table" :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>{{ $t('devices.index.columns.device') }}</TableHead>
                                <TableHead>{{ $t('devices.index.columns.serial') }}</TableHead>
                                <TableHead>{{ $t('devices.index.columns.client') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ $t('devices.index.columns.created_at') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="device in devices.data" :key="device.id">
                                <TableCell class="max-w-[20rem]">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Link
                                            :href="route('devices.show', device.id)"
                                            class="truncate font-medium underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            {{ device.name }}
                                        </Link>
                                        <Badge v-if="device.type" variant="outline">{{ device.type }}</Badge>
                                    </div>
                                    <p v-if="device.variant" class="truncate text-sm text-muted-foreground">{{ device.variant }}</p>
                                </TableCell>
                                <TableCell class="whitespace-nowrap text-sm">
                                    <span class="text-muted-foreground">{{ device.serial_label }}:</span>
                                    <span v-if="device.serial_number" class="font-mono"> {{ device.serial_number }}</span>
                                    <span v-else class="text-muted-foreground"> {{ $t('devices.index.no_serial') }}</span>
                                </TableCell>
                                <TableCell class="max-w-[16rem] truncate text-sm">{{ device.client ?? $t('devices.index.no_client') }}</TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm lg:table-cell">{{ formatDate(device.created_at) }}</TableCell>
                            </TableRow>

                            <TableEmpty v-if="devices.data.length === 0" :colspan="4">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('devices.index.empty_filtered') : $t('devices.index.empty') }}
                                    </p>
                                    <p v-if="!hasFilters" class="text-sm text-muted-foreground">{{ $t('devices.index.empty_hint') }}</p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{
                                        $t('ui.common.clear_filters')
                                    }}</Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>

                    <div v-if="devices.data.length === 0" class="flex flex-col items-center gap-3 px-4 py-12 text-center md:hidden">
                        <p class="text-muted-foreground">{{ hasFilters ? $t('devices.index.empty_filtered') : $t('devices.index.empty') }}</p>
                        <p v-if="!hasFilters" class="text-sm text-muted-foreground">{{ $t('devices.index.empty_hint') }}</p>
                        <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{ $t('ui.common.clear_filters') }}</Button>
                    </div>
                </CardContent>
            </Card>

            <Pagination :paginator="devices" />
        </div>
    </AppLayout>
</template>
