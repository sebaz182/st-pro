<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import PermissionMatrix from '@/components/roles/PermissionMatrix.vue';
import RoleForm from '@/components/roles/RoleForm.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, PermissionGroup, RoleDetail, RoleFormData } from '@/types';
import { Head, router, type InertiaForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Info, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    role: RoleDetail;
    permissions: PermissionGroup[];
    can: {
        delete: boolean;
    };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('ui.nav.roles'), href: route('roles.index') },
    { title: props.role.name, href: route('roles.edit', props.role.id) },
]);

function submit(form: InertiaForm<RoleFormData>): void {
    // "permissions" is always sent, even when empty.
    form.put(route('roles.update', props.role.id), { preserveScroll: true });
}

// Read-only copy for system roles (the backend does not let them be edited).
const systemPermissions = ref([...props.role.permissions]);

const deleteOpen = ref(false);
const deleting = ref(false);
const deleteError = ref<string | null>(null);

function openDelete(): void {
    deleteError.value = null;
    deleteOpen.value = true;
}

function destroy(): void {
    router.delete(route('roles.destroy', props.role.id), {
        onStart: () => {
            deleting.value = true;
        },
        onSuccess: () => {
            deleteOpen.value = false;
        },
        onError: (errors) => {
            deleteError.value = errors.role ?? Object.values(errors)[0] ?? trans('ui.common.error_title');
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}
</script>

<template>
    <Head :title="$t('roles.edit.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('roles.edit.heading', { name: role.name })" :description="$tChoice('roles.users_count', role.users_count)">
                <template v-if="role.is_system || can.delete" #actions>
                    <Badge v-if="role.is_system" variant="secondary">{{ $t('roles.system') }}</Badge>
                    <Button v-if="can.delete" variant="destructive" @click="openDelete">
                        <Trash2 aria-hidden="true" />
                        {{ $t('roles.actions.delete') }}
                    </Button>
                </template>
            </PageHeader>

            <Alert v-if="!role.is_system && !can.delete && role.users_count > 0">
                <Info aria-hidden="true" />
                <AlertDescription>{{ $t('roles.edit.has_users') }}</AlertDescription>
            </Alert>

            <template v-if="role.is_system">
                <Alert>
                    <Info aria-hidden="true" />
                    <AlertDescription>{{ $t('roles.system_help') }}</AlertDescription>
                </Alert>
                <PermissionMatrix v-model="systemPermissions" :groups="permissions" readonly />
            </template>

            <Card v-else>
                <CardContent class="pt-6">
                    <RoleForm
                        :initial="{ name: role.name, permissions: role.permissions }"
                        :groups="permissions"
                        :submit-label="$t('roles.edit.submit')"
                        :cancel-href="route('roles.index')"
                        @submit="submit"
                    />
                </CardContent>
            </Card>
        </div>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="$t('roles.confirm.delete.title', { name: role.name })"
            :description="$t('roles.confirm.delete.description')"
            :confirm-label="$t('roles.confirm.delete.action')"
            destructive
            :processing="deleting"
            :error="deleteError"
            @confirm="destroy"
        />
    </AppLayout>
</template>
