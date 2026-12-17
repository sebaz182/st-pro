<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PermissionMatrix from '@/components/roles/PermissionMatrix.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PermissionGroup, RoleFormData } from '@/types';
import { Link, useForm, type InertiaForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    initial: RoleFormData;
    groups: PermissionGroup[];
    submitLabel: string;
    cancelHref: string;
}>();

const emit = defineEmits<{
    submit: [form: InertiaForm<RoleFormData>];
}>();

const form = useForm<RoleFormData>({ ...props.initial, permissions: [...props.initial.permissions] });

/** Errors of the permissions array may come as "permissions" or "permissions.0"... */
const permissionsError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.permissions ?? Object.entries(errors).find(([key]) => key.startsWith('permissions.'))?.[1];
});
</script>

<template>
    <form class="space-y-6" @submit.prevent="emit('submit', form)">
        <div class="grid max-w-md gap-2">
            <Label for="name">{{ $t('roles.form.name') }}</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                required
                autofocus
                autocomplete="off"
                maxlength="255"
                :placeholder="$t('roles.form.name_placeholder')"
                :aria-invalid="form.errors.name ? 'true' : undefined"
                aria-describedby="name-error"
            />
            <InputError id="name-error" :message="form.errors.name" />
        </div>

        <div class="grid gap-3">
            <div class="space-y-1">
                <h2 class="text-sm font-medium leading-none">{{ $t('roles.form.permissions') }}</h2>
                <p class="text-sm text-muted-foreground">{{ $t('roles.form.permissions_help') }}</p>
            </div>
            <PermissionMatrix v-model="form.permissions" :groups="groups" />
            <InputError :message="permissionsError" />
        </div>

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
