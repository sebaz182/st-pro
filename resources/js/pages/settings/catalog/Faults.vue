<script setup lang="ts">
import CatalogFilterBar from '@/components/catalog/CatalogFilterBar.vue';
import CatalogShell from '@/components/catalog/CatalogShell.vue';
import FaultDialog from '@/components/catalog/FaultDialog.vue';
import RowActions from '@/components/catalog/RowActions.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useCatalogCrud } from '@/composables/useCatalogCrud';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, CatalogFaultRow, CatalogFilters, CatalogRef, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    faults: Paginated<CatalogFaultRow>;
    filters: CatalogFilters & { type: number | 'general' | null };
    types: CatalogRef[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.devices'), href: route('catalog.types.index') },
    { title: trans('catalog.ui.tabs.faults'), href: route('catalog.faults.index') },
];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('catalog.faults.index'), {
    q: props.filters.q ?? '',
    status: props.filters.status,
    type: props.filters.type,
});
const { togglingId, deleteTarget, deleteOpen, deleting, toggle, askDelete, confirmDelete } = useCatalogCrud<CatalogFaultRow>('faults');

// Radix Select does not accept empty values: "all" stands for "no filter".
const typeFilter = computed({
    get: () => (filters.value.type === null ? ALL : String(filters.value.type)),
    set: (value: string) => {
        filters.value.type = value === ALL ? null : value === 'general' ? 'general' : Number(value);
    },
});

const hasFilters = computed(() => filters.value.q !== '' || filters.value.status !== null || filters.value.type !== null);

function clearFilters(): void {
    filters.value = { q: '', status: null, type: null };
}

const dialogOpen = ref(false);
const editing = ref<CatalogFaultRow | null>(null);

function openDialog(row: CatalogFaultRow | null): void {
    editing.value = row;
    dialogOpen.value = true;
}

const deleteDescription = computed(() =>
    deleteTarget.value?.in_use ? trans('catalog.ui.delete_description_in_use') : trans('catalog.ui.delete_description'),
);
</script>

<template>
    <Head :title="$t('catalog.ui.faults.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <CatalogShell :title="$t('catalog.ui.title')" :description="$t('catalog.ui.faults.description')">
            <template #actions>
                <Button @click="openDialog(null)">
                    <Plus aria-hidden="true" />
                    {{ $t('catalog.ui.faults.create') }}
                </Button>
            </template>

            <CatalogFilterBar v-model:q="filters.q" v-model:status="filters.status" :has-filters="hasFilters" @clear="clearFilters">
                <div class="grid gap-1.5 sm:w-52">
                    <Label for="filter-type">{{ $t('catalog.ui.faults.type_filter') }}</Label>
                    <Select v-model="typeFilter">
                        <SelectTrigger id="filter-type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('catalog.ui.faults.all_types') }}</SelectItem>
                            <SelectItem value="general">{{ $t('catalog.ui.faults.general_filter') }}</SelectItem>
                            <SelectItem v-for="type in types" :key="type.id" :value="String(type.id)">{{ type.name }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </CatalogFilterBar>

            <Card class="relative overflow-hidden">
                <CardContent class="p-0">
                    <div v-if="loading" class="absolute right-3 top-3 z-10" role="status">
                        <LoaderCircle class="size-4 animate-spin text-muted-foreground" aria-hidden="true" />
                        <span class="sr-only">{{ $t('catalog.ui.loading') }}</span>
                    </div>

                    <Table :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>{{ $t('catalog.ui.name') }}</TableHead>
                                <TableHead class="hidden sm:table-cell">{{ $t('catalog.ui.faults.type') }}</TableHead>
                                <TableHead class="hidden sm:table-cell">{{ $t('catalog.ui.sort_order') }}</TableHead>
                                <TableHead class="text-right">{{ $t('catalog.ui.actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in faults.data" :key="row.id">
                                <TableCell>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium" :class="{ 'text-muted-foreground': !row.is_active }">{{ row.name }}</span>
                                        <Badge v-if="!row.is_active" variant="muted">{{ $t('catalog.ui.status_inactive') }}</Badge>
                                    </div>
                                    <p class="text-xs text-muted-foreground sm:hidden">{{ row.type ?? $t('catalog.ui.faults.general') }}</p>
                                </TableCell>
                                <TableCell class="hidden text-sm sm:table-cell">{{ row.type ?? $t('catalog.ui.faults.general') }}</TableCell>
                                <TableCell class="hidden text-sm sm:table-cell">{{ row.sort_order }}</TableCell>
                                <TableCell>
                                    <RowActions
                                        :name="row.name"
                                        :is-active="row.is_active"
                                        :busy="togglingId === row.id"
                                        @toggle="(value) => toggle(row, value)"
                                        @edit="openDialog(row)"
                                        @delete="askDelete(row)"
                                    />
                                </TableCell>
                            </TableRow>

                            <TableEmpty v-if="faults.data.length === 0" :colspan="4">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('catalog.ui.empty_filtered') : $t('catalog.ui.faults.empty') }}
                                    </p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">{{
                                        $t('ui.common.clear_filters')
                                    }}</Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Pagination :paginator="faults" />
        </CatalogShell>

        <FaultDialog v-model:open="dialogOpen" :fault="editing" :types="types" />

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="$t('catalog.ui.delete_named', { name: deleteTarget?.name ?? '' })"
            :description="deleteDescription"
            :confirm-label="$t('catalog.ui.delete_confirm')"
            destructive
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
