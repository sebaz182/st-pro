<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import UserActionDialog from '@/components/users/UserActionDialog.vue';
import UserForm from '@/components/users/UserForm.vue';
import UserStatusBadge from '@/components/users/UserStatusBadge.vue';
import { formatDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AssignableRole, BreadcrumbItem, UserAbilities, UserAction, UserDetail, UserFormData } from '@/types';
import { Head, type InertiaForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { KeyRound, Mail, Trash2, UserCheck, UserX } from 'lucide-vue-next';
import { computed, ref, type Component } from 'vue';

const props = defineProps<{
    user: UserDetail;
    roles: AssignableRole[];
    can: UserAbilities & {
        assign_roles: boolean;
        /** users.change_email over this user (never over oneself). */
        change_email: boolean;
    };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('ui.nav.users'), href: route('users.index') },
    { title: props.user.name, href: route('users.edit', props.user.id) },
]);

const emailHint = computed(() => {
    if (props.user.is_self) {
        return trans('users.edit.own_email_readonly');
    }

    if (!props.can.change_email) {
        return trans('users.edit.email_readonly');
    }

    switch (props.user.status) {
        case 'pending':
            return trans('users.edit.pending_email_hint');
        case 'active':
            return trans('users.edit.active_email_hint');
        default:
            return undefined;
    }
});

const rolesReadonlyMessage = computed(() => (props.user.is_self ? trans('users.form.roles_own') : trans('users.form.roles_readonly')));

function submit(form: InertiaForm<UserFormData>): void {
    form
        // "roles" is only sent with roles.assign: otherwise the backend answers 403.
        .transform((data) => (props.can.assign_roles ? data : { name: data.name, email: data.email, is_technician: data.is_technician }))
        .put(route('users.update', props.user.id), { preserveScroll: true });
}

const info = computed(() =>
    [
        { label: trans('users.edit.last_login_at'), value: formatDateTime(props.user.last_login_at) ?? trans('ui.common.never') },
        { label: trans('users.edit.deactivated_at'), value: formatDateTime(props.user.deactivated_at) },
        { label: trans('users.edit.created_at'), value: formatDateTime(props.user.created_at) },
        { label: trans('users.edit.created_by'), value: props.user.created_by },
        { label: trans('users.edit.updated_at'), value: formatDateTime(props.user.updated_at) },
        { label: trans('users.edit.updated_by'), value: props.user.updated_by },
    ].filter((item) => item.value),
);

interface ActionButton {
    action: UserAction;
    icon: Component;
    variant: 'outline' | 'destructive';
    allowed: boolean;
}

const actions = computed<ActionButton[]>(() =>
    (
        [
            { action: 'resend_invitation', icon: Mail, variant: 'outline', allowed: props.can.resend_invitation },
            { action: 'send_password_reset', icon: KeyRound, variant: 'outline', allowed: props.can.send_password_reset },
            { action: 'activate', icon: UserCheck, variant: 'outline', allowed: props.can.activate },
            { action: 'deactivate', icon: UserX, variant: 'destructive', allowed: props.can.deactivate },
            { action: 'delete', icon: Trash2, variant: 'destructive', allowed: props.can.delete },
        ] as ActionButton[]
    ).filter((item) => item.allowed),
);

const dialogOpen = ref(false);
const dialogAction = ref<UserAction | null>(null);

function openAction(action: UserAction): void {
    dialogAction.value = action;
    dialogOpen.value = true;
}
</script>

<template>
    <Head :title="$t('users.edit.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('users.edit.heading', { name: user.name })" :description="user.email">
                <template #actions>
                    <UserStatusBadge :status="user.status" :label="user.status_label" />
                </template>
            </PageHeader>

            <div class="grid gap-6 lg:grid-cols-3">
                <Card class="lg:col-span-2">
                    <CardContent class="pt-6">
                        <UserForm
                            :initial="{
                                name: user.name,
                                email: user.email,
                                roles: user.role_ids,
                                is_technician: user.is_technician,
                            }"
                            :roles="roles"
                            :can-assign-roles="can.assign_roles"
                            :roles-readonly-message="rolesReadonlyMessage"
                            :current-roles="user.roles"
                            :email-hint="emailHint"
                            :email-readonly="!can.change_email"
                            :submit-label="$t('users.edit.submit')"
                            :cancel-href="route('users.index')"
                            @submit="submit"
                        />
                    </CardContent>
                </Card>

                <div class="flex flex-col gap-6">
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('users.edit.info') }}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl class="grid gap-3 text-sm">
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="text-muted-foreground">{{ $t('users.edit.status') }}</dt>
                                    <dd><UserStatusBadge :status="user.status" :label="user.status_label" /></dd>
                                </div>
                                <div v-for="item in info" :key="item.label" class="flex justify-between gap-4">
                                    <dt class="text-muted-foreground">{{ item.label }}</dt>
                                    <dd class="text-right font-medium">{{ item.value }}</dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <Card v-if="actions.length > 0">
                        <CardHeader>
                            <CardTitle class="text-base">{{ $t('users.edit.actions') }}</CardTitle>
                            <CardDescription>{{ $t('users.edit.actions_description') }}</CardDescription>
                        </CardHeader>
                        <CardContent class="flex flex-col gap-2">
                            <Button
                                v-for="item in actions"
                                :key="item.action"
                                :variant="item.variant"
                                class="w-full justify-start"
                                @click="openAction(item.action)"
                            >
                                <component :is="item.icon" aria-hidden="true" />
                                {{ $t('users.actions.' + item.action) }}
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>

        <UserActionDialog v-model:open="dialogOpen" :action="dialogAction" :user="user" />
    </AppLayout>
</template>
