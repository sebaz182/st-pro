<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import RoleForm from '@/components/roles/RoleForm.vue';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, PermissionGroup, RoleFormData } from '@/types';
import { Head, type InertiaForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

defineProps<{
    permissions: PermissionGroup[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.roles'), href: route('roles.index') },
    { title: trans('roles.create.title'), href: route('roles.create') },
];

function submit(form: InertiaForm<RoleFormData>): void {
    // "permissions" is always sent, even when empty.
    form.post(route('roles.store'));
}
</script>

<template>
    <Head :title="$t('roles.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('roles.create.title')" :description="$t('roles.create.description')" />

            <Card>
                <CardContent class="pt-6">
                    <RoleForm
                        :initial="{ name: '', permissions: [] }"
                        :groups="permissions"
                        :submit-label="$t('roles.create.submit')"
                        :cancel-href="route('roles.index')"
                        @submit="submit"
                    />
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
