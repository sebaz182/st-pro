<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { PermissionGroup } from '@/types';
import { Check, Minus } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        /** Permissions grouped by resource. */
        groups: PermissionGroup[];
        /** Read-only view (system roles, or just showing a role). */
        readonly?: boolean;
        /** Prefix for element ids, to allow several matrices on a page. */
        idPrefix?: string;
    }>(),
    {
        readonly: false,
        idPrefix: 'permission',
    },
);

const selected = defineModel<string[]>({ required: true });

function isSelected(name: string): boolean {
    return selected.value.includes(name);
}

function toggle(name: string, checked: boolean): void {
    const others = selected.value.filter((permission) => permission !== name);

    selected.value = checked ? [...others, name] : others;
}

function grantableIn(group: PermissionGroup): string[] {
    return group.permissions.filter((permission) => permission.grantable).map((permission) => permission.name);
}

function groupState(group: PermissionGroup): boolean | 'indeterminate' {
    const names = group.permissions.map((permission) => permission.name);
    const count = names.filter((name) => isSelected(name)).length;

    if (count === 0) {
        return false;
    }

    return count === names.length ? true : 'indeterminate';
}

/** Selects or clears every permission of the group the user may grant. */
function toggleGroup(group: PermissionGroup, checked: boolean): void {
    const grantable = grantableIn(group);
    const others = selected.value.filter((permission) => !grantable.includes(permission));

    selected.value = checked ? [...others, ...grantable] : others;
}

function slug(value: string): string {
    return `${props.idPrefix}-${value.replace(/[^a-z0-9]+/gi, '-')}`;
}
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <fieldset v-for="group in groups" :key="group.group" class="rounded-lg border p-4">
            <legend class="sr-only">{{ group.label }}</legend>

            <div class="mb-3 flex items-center justify-between gap-3 border-b pb-3">
                <span class="font-medium" aria-hidden="true">{{ group.label }}</span>
                <span class="text-xs text-muted-foreground">
                    {{
                        $t('roles.form.selected', {
                            count: String(group.permissions.filter((permission) => isSelected(permission.name)).length),
                            total: String(group.permissions.length),
                        })
                    }}
                </span>
                <Checkbox
                    v-if="!readonly"
                    :checked="groupState(group)"
                    :disabled="grantableIn(group).length === 0"
                    :aria-label="$t('roles.form.select_all', { group: group.label })"
                    @update:checked="(checked: boolean | 'indeterminate') => toggleGroup(group, checked === true)"
                >
                    <Minus v-if="groupState(group) === 'indeterminate'" class="size-3.5 stroke-[3]" />
                    <Check v-else class="size-3.5 stroke-[3]" />
                </Checkbox>
            </div>

            <!-- Read-only: a plain list with a check mark for each granted permission -->
            <ul v-if="readonly" class="grid gap-2">
                <li v-for="permission in group.permissions" :key="permission.name" class="flex items-start gap-2 text-sm">
                    <Check
                        v-if="isSelected(permission.name)"
                        class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                        aria-hidden="true"
                    />
                    <Minus v-else class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span :class="{ 'text-muted-foreground line-through decoration-muted-foreground/40': !isSelected(permission.name) }">
                        {{ permission.label }}
                        <span class="sr-only">: {{ isSelected(permission.name) ? $t('ui.common.yes') : $t('ui.common.no') }}</span>
                    </span>
                </li>
            </ul>

            <div v-else class="grid gap-3">
                <div v-for="permission in group.permissions" :key="permission.name" class="flex items-start gap-3">
                    <Checkbox
                        :id="slug(permission.name)"
                        :checked="isSelected(permission.name)"
                        :disabled="!permission.grantable"
                        :aria-describedby="!permission.grantable ? `${slug(permission.name)}-hint` : undefined"
                        @update:checked="(checked: boolean | 'indeterminate') => toggle(permission.name, checked === true)"
                    />
                    <div class="grid gap-1">
                        <Label :for="slug(permission.name)" class="font-normal leading-snug">{{ permission.label }}</Label>
                        <p v-if="!permission.grantable" :id="`${slug(permission.name)}-hint`" class="text-xs text-muted-foreground">
                            {{ $t('roles.form.not_grantable') }}
                        </p>
                    </div>
                </div>
            </div>
        </fieldset>
    </div>
</template>
