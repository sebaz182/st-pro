<script setup lang="ts">
import CatalogFilterBar from '@/components/catalog/CatalogFilterBar.vue';
import CatalogShell from '@/components/catalog/CatalogShell.vue';
import RowActions from '@/components/catalog/RowActions.vue';
import TypeDialog from '@/components/catalog/TypeDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useCatalogCrud } from '@/composables/useCatalogCrud';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, CatalogFilters, CatalogTypeRow, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    types: Paginated<CatalogTypeRow>;
    filters: CatalogFilters;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.devices'), href: route('catalog.types.index') },
    { title: trans('catalog.ui.tabs.types'), href: route('catalog.types.index') },
];

const { filters, loading } = useQueryFilters(() => route('catalog.types.index'), { q: props.filters.q ?? '', status: props.filters.status });
const { togglingId, deleteTarget, deleteOpen, deleting, toggle, askDelete, confirmDelete } = useCatalogCrud<CatalogTypeRow>('types');

const hasFilters = computed(() => filters.value.q !== '' || filters.value.status !== null);

function clearFilters(): void {
    filters.value = { q: '', status: null };
}

const dialogOpen = ref(false);
const editing = ref<CatalogTypeRow | null>(null);

function openDialog(row: CatalogTypeRow | null): void {
    editing.value = row;
    dialogOpen.value = true;
}

const deleteDescription = computed(() =>
    deleteTarget.value?.in_use ? trans('catalog.ui.delete_description_in_use') : trans('catalog.ui.delete_description'),
);

function devicesCount(count: number): string {
    if (count === 0) {
        return trans('catalog.ui.types.devices_count_zero');
    }

    return count === 1 ? trans('catalog.ui.types.devices_count_one') : trans('catalog.ui.types.devices_count', { count: String(count) });
}
</script>

<template>
    <Head :title="$t('catalog.ui.types.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <CatalogShell :title="$t('catalog.ui.title')" :description="$t('catalog.ui.types.description')">
            <template #actions>
                <Button @click="openDialog(null)">
                    <Plus aria-hidden="true" />
                    {{ $t('catalog.ui.types.create') }}
                </Button>
            </template>

            <CatalogFilterBar v-model:q="filters.q" v-model:status="filters.status" :has-filters="hasFilters" @clear="clearFilters" />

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
                                <TableHead class="hidden md:table-cell">{{ $t('catalog.ui.types.accessories') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ $t('catalog.ui.types.checklist') }}</TableHead>
                                <TableHead class="hidden sm:table-cell">{{ $t('catalog.ui.sort_order') }}</TableHead>
                                <TableHead class="text-right">{{ $t('catalog.ui.actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in types.data" :key="row.id">
                                <TableCell>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium" :class="{ 'text-muted-foreground': !row.is_active }">{{ row.name }}</span>
                                        <Badge v-if="row.requires_imei" variant="secondary">{{ $t('catalog.ui.types.requires_imei') }}</Badge>
                                        <Badge v-if="!row.is_active" variant="muted">{{ $t('catalog.ui.status_inactive') }}</Badge>
                                    </div>
                                    <p class="text-xs text-muted-foreground">{{ devicesCount(row.devices_count) }}</p>
                                </TableCell>
                                <TableCell class="hidden text-sm md:table-cell">{{
                                    $t('catalog.ui.types.accessories_count', { count: String(row.accessory_options.length) })
                                }}</TableCell>
                                <TableCell class="hidden text-sm md:table-cell">{{
                                    $t('catalog.ui.types.checklist_count', { count: String(row.intake_checklist.length) })
                                }}</TableCell>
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

                            <TableEmpty v-if="types.data.length === 0" :colspan="5">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('catalog.ui.empty_filtered') : $t('catalog.ui.types.empty') }}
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

            <Pagination :paginator="types" />
        </CatalogShell>

        <TypeDialog v-model:open="dialogOpen" :type="editing" />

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
