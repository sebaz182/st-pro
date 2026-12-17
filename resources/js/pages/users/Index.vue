<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import UserActionDialog from '@/components/users/UserActionDialog.vue';
import UserStatusBadge from '@/components/users/UserStatusBadge.vue';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { useQueryFilters } from '@/composables/useQueryFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated, RoleSummary, SortDirection, StatusOption, UserAction, UserFilters, UserListItem, UserSort } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { KeyRound, LoaderCircle, Lock, Mail, MoreHorizontal, Pencil, Plus, Search, Trash2, UserCheck, UserX, X } from 'lucide-vue-next';
import { computed, ref, type Component } from 'vue';

const props = defineProps<{
    users: Paginated<UserListItem>;
    filters: UserFilters;
    statuses: StatusOption[];
    roles: RoleSummary[];
    sorts: UserSort[];
    can: {
        create: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.users'), href: route('users.index') }];

const ALL = 'all';

const { filters, loading } = useQueryFilters(() => route('users.index'), {
    search: props.filters.search ?? '',
    status: props.filters.status,
    role: props.filters.role,
    sort: props.filters.sort,
    direction: props.filters.direction,
});

// Radix Select does not accept empty values: "all" stands for "no filter".
const statusFilter = computed({
    get: () => filters.value.status ?? ALL,
    set: (value: string) => {
        filters.value.status = value === ALL ? null : (value as UserFilters['status']);
    },
});

const roleFilter = computed({
    get: () => (filters.value.role ? String(filters.value.role) : ALL),
    set: (value: string) => {
        filters.value.role = value === ALL ? null : Number(value);
    },
});

const hasFilters = computed(() => filters.value.search !== '' || filters.value.status !== null || filters.value.role !== null);

function clearFilters(): void {
    filters.value = { ...filters.value, search: '', status: null, role: null };
}

/** Default direction per column, as the backend does. */
const DEFAULT_DIRECTION: Record<UserSort, SortDirection> = {
    name: 'asc',
    email: 'asc',
    last_login_at: 'desc',
    created_at: 'desc',
};

function sortBy(column: UserSort): void {
    if (filters.value.sort === column) {
        filters.value.direction = filters.value.direction === 'asc' ? 'desc' : 'asc';

        return;
    }

    filters.value = { ...filters.value, sort: column, direction: DEFAULT_DIRECTION[column] };
}

const columns: { key: UserSort; label: string; class?: string }[] = [
    { key: 'name', label: trans('users.columns.name') },
    { key: 'last_login_at', label: trans('users.columns.last_login_at'), class: 'hidden md:table-cell' },
    { key: 'created_at', label: trans('users.columns.created_at'), class: 'hidden xl:table-cell' },
];

interface RowAction {
    action: UserAction;
    icon: Component;
    destructive: boolean;
}

function rowActions(user: UserListItem): RowAction[] {
    const all: (RowAction & { allowed: boolean })[] = [
        { action: 'resend_invitation', icon: Mail, destructive: false, allowed: user.can.resend_invitation },
        { action: 'send_password_reset', icon: KeyRound, destructive: false, allowed: user.can.send_password_reset },
        { action: 'activate', icon: UserCheck, destructive: false, allowed: user.can.activate },
        { action: 'deactivate', icon: UserX, destructive: true, allowed: user.can.deactivate },
        { action: 'delete', icon: Trash2, destructive: true, allowed: user.can.delete },
    ];

    return all.filter((item) => item.allowed);
}

const dialogOpen = ref(false);
const dialogAction = ref<UserAction | null>(null);
const dialogUser = ref<UserListItem | null>(null);

function openAction(action: UserAction, user: UserListItem): void {
    dialogAction.value = action;
    dialogUser.value = user;
    dialogOpen.value = true;
}
</script>

<template>
    <Head :title="$t('users.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('users.index.title')" :description="$t('users.index.description')">
                <template v-if="can.create" #actions>
                    <Button as-child>
                        <Link :href="route('users.create')">
                            <Plus aria-hidden="true" />
                            {{ $t('users.index.create') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <!-- Filters (kept in the query string) -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end" role="search">
                <div class="grid gap-1.5 sm:col-span-2 lg:col-span-1">
                    <Label for="filter-search">{{ $t('users.index.search') }}</Label>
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
                            :placeholder="$t('users.index.search_placeholder')"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-status">{{ $t('users.index.status_filter') }}</Label>
                    <Select v-model="statusFilter">
                        <SelectTrigger id="filter-status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('users.index.all_statuses') }}</SelectItem>
                            <SelectItem v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-role">{{ $t('users.index.role_filter') }}</Label>
                    <Select v-model="roleFilter">
                        <SelectTrigger id="filter-role">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{ $t('users.index.all_roles') }}</SelectItem>
                            <SelectItem v-for="role in roles" :key="role.id" :value="String(role.id)">{{ role.name }}</SelectItem>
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

                    <Table :class="{ 'opacity-60 transition-opacity': loading }" :aria-busy="loading">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <SortableHead
                                    :label="columns[0].label"
                                    :active="filters.sort === 'name'"
                                    :direction="filters.direction"
                                    @sort="sortBy('name')"
                                />
                                <TableHead class="hidden sm:table-cell">{{ $t('users.columns.status') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ $t('users.columns.roles') }}</TableHead>
                                <SortableHead
                                    v-for="column in columns.slice(1)"
                                    :key="column.key"
                                    :class="column.class"
                                    :label="column.label"
                                    :active="filters.sort === column.key"
                                    :direction="filters.direction"
                                    @sort="sortBy(column.key)"
                                />
                                <TableHead class="w-12"
                                    ><span class="sr-only">{{ $t('ui.common.actions') }}</span></TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="user in users.data" :key="user.id">
                                <TableCell class="max-w-[16rem]">
                                    <div class="flex flex-col gap-0.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <Link
                                                v-if="user.can.update"
                                                :href="route('users.edit', user.id)"
                                                class="truncate font-medium underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {{ user.name }}
                                            </Link>
                                            <span v-else class="truncate font-medium">{{ user.name }}</span>
                                            <Badge v-if="user.is_self" variant="outline">{{ $t('users.self') }}</Badge>
                                        </div>
                                        <span class="truncate text-sm text-muted-foreground">{{ user.email }}</span>
                                        <div class="mt-1 sm:hidden">
                                            <UserStatusBadge :status="user.status" :label="user.status_label" />
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell class="hidden sm:table-cell">
                                    <UserStatusBadge :status="user.status" :label="user.status_label" />
                                </TableCell>
                                <TableCell class="hidden lg:table-cell">
                                    <div v-if="user.roles.length > 0" class="flex flex-wrap gap-1">
                                        <Badge v-for="role in user.roles" :key="role.id" variant="secondary">{{ role.name }}</Badge>
                                    </div>
                                    <span v-else class="text-sm text-muted-foreground">{{ $t('users.index.no_roles') }}</span>
                                    <Badge v-if="user.is_technician" variant="outline" class="mt-1">{{ $t('users.index.technician') }}</Badge>
                                </TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm md:table-cell">
                                    <span v-if="user.last_login_at">{{ formatDateTime(user.last_login_at) }}</span>
                                    <span v-else class="text-muted-foreground">{{ $t('ui.common.never') }}</span>
                                </TableCell>
                                <TableCell class="hidden whitespace-nowrap text-sm xl:table-cell">{{ formatDate(user.created_at) }}</TableCell>
                                <TableCell class="text-right">
                                    <DropdownMenu v-if="user.can.update || rowActions(user).length > 0" :modal="false">
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" :aria-label="$t('ui.common.actions_for', { name: user.name })">
                                                <MoreHorizontal aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-60">
                                            <DropdownMenuLabel class="truncate">{{ user.name }}</DropdownMenuLabel>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem v-if="user.can.update" as-child>
                                                <Link :href="route('users.edit', user.id)" class="w-full">
                                                    <Pencil aria-hidden="true" />
                                                    {{ $t('users.actions.edit') }}
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-for="item in rowActions(user)"
                                                :key="item.action"
                                                :class="{ 'text-destructive focus:text-destructive dark:text-red-400': item.destructive }"
                                                @select="openAction(item.action, user)"
                                            >
                                                <component :is="item.icon" aria-hidden="true" />
                                                {{ $t('users.actions.' + item.action) }}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    <!-- No action available because of the subset rule (anti-escalation). -->
                                    <TooltipProvider v-else-if="user.has_more_permissions" :delay-duration="200">
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <span
                                                    class="inline-flex size-9 items-center justify-center rounded-md text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                                    tabindex="0"
                                                    role="img"
                                                    :aria-label="$t('users.index.more_permissions')"
                                                >
                                                    <Lock class="size-4" aria-hidden="true" />
                                                </span>
                                            </TooltipTrigger>
                                            <TooltipContent>{{ $t('users.index.more_permissions') }}</TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </TableCell>
                            </TableRow>

                            <TableEmpty v-if="users.data.length === 0" :colspan="6">
                                <div class="flex flex-col items-center gap-3 text-center">
                                    <p class="text-muted-foreground">
                                        {{ hasFilters ? $t('users.index.empty_filtered') : $t('users.index.empty') }}
                                    </p>
                                    <Button v-if="hasFilters" variant="outline" size="sm" @click="clearFilters">
                                        {{ $t('ui.common.clear_filters') }}
                                    </Button>
                                    <Button v-else-if="can.create" size="sm" as-child>
                                        <Link :href="route('users.create')">{{ $t('users.index.create') }}</Link>
                                    </Button>
                                </div>
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Pagination :paginator="users" />
        </div>

        <UserActionDialog v-model:open="dialogOpen" :action="dialogAction" :user="dialogUser" />
    </AppLayout>
</template>
