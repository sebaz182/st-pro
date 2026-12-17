<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PermissionMatrix from '@/components/roles/PermissionMatrix.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated, PermissionGroup, RoleListItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Eye, LoaderCircle, MoreHorizontal, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    roles: Paginated<RoleListItem>;
    filters: { search: string };
    permissions: PermissionGroup[];
    can: {
        create: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.roles'), href: route('roles.index') }];

const { filters, loading } = useQueryFilters(() => route('roles.index'), {
    search: props.filters.search ?? '',
});

const hasFilters = computed(() => filters.value.search !== '');

function clearFilters(): void {
    filters.value = { search: '' };
}

const totalPermissions = computed(() => props.permissions.reduce((total, group) => total + group.permissions.length, 0));

// "View permissions" dialog (read-only matrix): system roles cannot be edited.
const viewing = ref<RoleListItem | null>(null);
const viewOpen = ref(false);
const viewingPermissions = ref<string[]>([]);

function viewPermissions(role: RoleListItem): void {
    viewing.value = role;
    viewingPermissions.value = [...role.permissions];
    viewOpen.value = true;
}

// Delete confirmation
const deleting = ref<RoleListItem | null>(null);
const deleteOpen = ref(false);
const deleteProcessing = ref(false);
const deleteError = ref<string | null>(null);

function confirmDelete(role: RoleListItem): void {
    deleting.value = role;
    deleteError.value = null;
    deleteOpen.value = true;
}

function destroy(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(route('roles.destroy', deleting.value.id), {
        preserveScroll: true,
        onStart: () => {
            deleteProcessing.value = true;
        },
        onSuccess: () => {
            deleteOpen.value = false;
        },
        onError: (errors) => {
            deleteError.value = errors.role ?? Object.values(errors)[0] ?? trans('ui.common.error_title');
        },
        onFinish: () => {
            deleteProcessing.value = false;
        },
    });
}
</script>

<template>
    <Head :title="$t('roles.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('roles.index.title')" :description="$t('roles.index.description')">
                <template v-if="can.create" #actions>
                    <Button as-child>
                        <Link :href="route('roles.create')">
                            <Plus aria-hidden="true" />
                            {{ $t('roles.index.create') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end" role="search">
                <div class="grid w-full gap-1.5 sm:max-w-sm">
                    <Label for="filter-search">{{ $t('roles.index.search') }}</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="filter-search"
                            v-model="filters.search"
                            type="search"
                            class="pl-9"
                            maxlength="100"
                            :placeholder="$t('roles.index.search_placeholder')"
                        />
                    </div>
                </div>
                <Button v-if="hasFilters" variant="ghost" class="self-start sm:self-auto" @click="clearFilters">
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

                    <Table :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>{{ $t('roles.columns.name') }}</TableHead>
                                <TableHead class="hidden sm:table-cell">{{ $t('roles.columns.users') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ $t('roles.columns.permissions') }}</TableHead>
                                <TableHead class="w-12"
                                    ><span class="sr-only">{{ $t('ui.common.actions') }}</span></TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="role in roles.data" :key="role.id">
                                <TableCell>
                                    <div class="flex flex-col gap-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <Link
                                                v-if="role.can.update"
                                                :href="route('roles.edit', role.id)"
                                                class="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {{ role.name }}
                                            </Link>
                                            <span v-else class="font-medium">{{ role.name }}</span>
                                            <Badge v-if="role.is_system" variant="secondary">{{ $t('roles.system') }}</Badge>
                                        </div>
                                        <span class="text-sm text-muted-foreground sm:hidden">{{
                                            $tChoice('roles.users_count', role.users_count)
                                        }}</span>
                                    </div>
                                </TableCell>
                                <TableCell class="hidden text-sm sm:table-cell">{{ $tChoice('roles.users_count', role.users_count) }}</TableCell>
                                <TableCell class="hidden text-sm md:table-cell">
                                    {{ $t('roles.permissions_count', { count: String(role.permissions.length), total: String(totalPermissions) }) }}
                                </TableCell>
                                <TableCell class="text-right">
                                    <DropdownMenu :modal="false">
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" :aria-label="$t('ui.common.actions_for', { name: role.name })">
                                                <MoreHorizontal aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-56">
                                            <DropdownMenuLabel class="truncate">{{ role.name }}</DropdownMenuLabel>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem @select="viewPermissions(role)">
                                                <Eye aria-hidden="true" />
                                                {{ $t('roles.index.view_permissions') }}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="role.can.update" as-child>
                                                <Link :href="route('roles.edit', role.id)" class="w-full">
                                                    <Pencil aria-hidden="true" />
                                                    {{ $t('roles.actions.edit') }}
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="role.can.delete"
                                                class="text-destructive focus:text-destructive dark:text-red-400"
                                                @select="confirmDelete(role)"
                                            >
                                                <Trash2 aria-hidden="true" />
                                                {{ $t('roles.actions.delete') }}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>

                            <TableEmpty v-if="roles.data.length === 0" :colspan="4">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('roles.index.empty_filtered') : $t('roles.index.empty') }}
                                    </p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">
                                        {{ $t('ui.common.clear_filters') }}
                                    </Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Pagination :paginator="roles" />
        </div>

        <Dialog v-model:open="viewOpen">
            <DialogContent class="max-h-[90dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-lg">
                <DialogHeader>
                    <DialogTitle>{{ $t('roles.index.permissions_of', { name: viewing?.name ?? '' }) }}</DialogTitle>
                    <DialogDescription v-if="viewing">
                        {{ $t('roles.permissions_count', { count: String(viewing.permissions.length), total: String(totalPermissions) }) }}
                    </DialogDescription>
                </DialogHeader>
                <PermissionMatrix v-model="viewingPermissions" :groups="permissions" readonly id-prefix="view-permission" />
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="$t('roles.confirm.delete.title', { name: deleting?.name ?? '' })"
            :description="$t('roles.confirm.delete.description')"
            :confirm-label="$t('roles.confirm.delete.action')"
            destructive
            :processing="deleteProcessing"
            :error="deleteError"
            @confirm="destroy"
        />
    </AppLayout>
</template>
