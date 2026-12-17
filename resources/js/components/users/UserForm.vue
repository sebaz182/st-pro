<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AssignableRole, RoleSummary, UserFormData } from '@/types';
import { Link, useForm, type InertiaForm } from '@inertiajs/vue3';
import { Info, LoaderCircle } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        initial: UserFormData;
        /** Roles the current user may pick (empty without roles.assign). */
        roles: AssignableRole[];
        canAssignRoles: boolean;
        /** Shown instead of the checkboxes when roles cannot be assigned. */
        rolesReadonlyMessage?: string;
        /** Current roles, shown read-only when they cannot be changed. */
        currentRoles?: RoleSummary[];
        /** Extra help under the email field. */
        emailHint?: string;
        /** The email cannot be changed (no users.change_email, or editing oneself): shown read-only. */
        emailReadonly?: boolean;
        submitLabel: string;
        cancelHref: string;
    }>(),
    {
        rolesReadonlyMessage: undefined,
        currentRoles: () => [],
        emailHint: undefined,
        emailReadonly: false,
    },
);

const emit = defineEmits<{
    submit: [form: InertiaForm<UserFormData>];
}>();

const form = useForm<UserFormData>({ ...props.initial, roles: [...props.initial.roles] });

function toggleRole(id: number, checked: boolean): void {
    const roles = form.roles.filter((role) => role !== id);

    form.roles = checked ? [...roles, id] : roles;
}

/** Errors of the roles array may come as "roles" or "roles.0", "roles.1"... */
function rolesError(): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.roles ?? Object.entries(errors).find(([key]) => key.startsWith('roles.'))?.[1];
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="emit('submit', form)">
        <div class="grid gap-2">
            <Label for="name">{{ $t('users.form.name') }}</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                required
                autofocus
                autocomplete="off"
                maxlength="255"
                :placeholder="$t('users.form.name_placeholder')"
                :aria-invalid="form.errors.name ? 'true' : undefined"
                aria-describedby="name-error"
            />
            <InputError id="name-error" :message="form.errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">{{ $t('users.form.email') }}</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                required
                autocomplete="off"
                maxlength="255"
                :readonly="emailReadonly"
                :class="{ 'bg-muted text-muted-foreground': emailReadonly }"
                :placeholder="$t('users.form.email_placeholder')"
                :aria-invalid="form.errors.email ? 'true' : undefined"
                aria-describedby="email-hint email-error"
            />
            <p v-if="emailHint" id="email-hint" class="text-sm text-muted-foreground">{{ emailHint }}</p>
            <InputError id="email-error" :message="form.errors.email" />
        </div>

        <div class="flex items-start gap-3 rounded-md border p-3">
            <Checkbox
                id="is_technician"
                :checked="form.is_technician"
                aria-describedby="is_technician-hint is_technician-error"
                @update:checked="(checked: boolean | 'indeterminate') => (form.is_technician = checked === true)"
            />
            <div class="grid gap-1">
                <Label for="is_technician">{{ $t('users.form.is_technician') }}</Label>
                <p id="is_technician-hint" class="text-sm text-muted-foreground">{{ $t('users.form.is_technician_hint') }}</p>
                <InputError id="is_technician-error" :message="form.errors.is_technician" />
            </div>
        </div>

        <fieldset class="grid gap-3">
            <legend class="text-sm font-medium leading-none">{{ $t('users.form.roles') }}</legend>

            <template v-if="canAssignRoles">
                <p class="text-sm text-muted-foreground">{{ $t('users.form.roles_help') }}</p>

                <p v-if="roles.length === 0" class="text-sm text-muted-foreground">{{ $t('users.form.roles_empty') }}</p>

                <div v-else class="grid gap-2 sm:grid-cols-2">
                    <div
                        v-for="role in roles"
                        :key="role.id"
                        class="flex items-start gap-3 rounded-md border p-3"
                        :class="{ 'opacity-60': !role.grantable }"
                    >
                        <Checkbox
                            :id="`role-${role.id}`"
                            :checked="form.roles.includes(role.id)"
                            :disabled="!role.grantable"
                            :aria-describedby="!role.grantable ? `role-${role.id}-hint` : undefined"
                            @update:checked="(checked: boolean | 'indeterminate') => toggleRole(role.id, checked === true)"
                        />
                        <div class="grid gap-1">
                            <Label :for="`role-${role.id}`" class="flex flex-wrap items-center gap-2">
                                {{ role.name }}
                                <Badge v-if="role.is_system" variant="secondary">{{ $t('users.form.system_role') }}</Badge>
                            </Label>
                            <p v-if="!role.grantable" :id="`role-${role.id}-hint`" class="text-xs text-muted-foreground">
                                {{ $t('users.form.role_not_grantable') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Not blocking: a user without roles is allowed, but only sees the Home screen. -->
                <p
                    v-if="form.roles.length === 0"
                    id="roles-warning"
                    class="flex items-start gap-2 text-sm text-amber-700 dark:text-amber-400"
                    role="status"
                >
                    <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    {{ $t('users.form.no_roles_warning') }}
                </p>
            </template>

            <template v-else>
                <div v-if="currentRoles.length > 0" class="flex flex-wrap gap-2">
                    <Badge v-for="role in currentRoles" :key="role.id" variant="secondary">{{ role.name }}</Badge>
                </div>
                <p v-if="rolesReadonlyMessage" class="text-sm text-muted-foreground">{{ rolesReadonlyMessage }}</p>
            </template>

            <InputError :message="rolesError()" />
        </fieldset>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
            <Button variant="outline" as-child>
                <Link :href="cancelHref">{{ $t('ui.common.cancel') }}</Link>
            </Button>
            <Button type="submit" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
