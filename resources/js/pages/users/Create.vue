<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Card, CardContent } from '@/components/ui/card';
import UserForm from '@/components/users/UserForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AssignableRole, BreadcrumbItem, UserFormData } from '@/types';
import { Head, type InertiaForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const props = defineProps<{
    roles: AssignableRole[];
    can: {
        assign_roles: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.users'), href: route('users.index') },
    { title: trans('users.create.title'), href: route('users.create') },
];

function submit(form: InertiaForm<UserFormData>): void {
    form
        // "roles" is only sent with roles.assign: otherwise the backend answers 403.
        .transform((data) => (props.can.assign_roles ? data : { name: data.name, email: data.email, is_technician: data.is_technician }))
        .post(route('users.store'));
}
</script>

<template>
    <Head :title="$t('users.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('users.create.title')" :description="$t('users.create.description')" />

            <Card>
                <CardContent class="pt-6">
                    <UserForm
                        :initial="{ name: '', email: '', roles: [], is_technician: false }"
                        :roles="roles"
                        :can-assign-roles="can.assign_roles"
                        :roles-readonly-message="$t('users.form.roles_readonly')"
                        :submit-label="$t('users.create.submit')"
                        :cancel-href="route('users.index')"
                        @submit="submit"
                    />
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
