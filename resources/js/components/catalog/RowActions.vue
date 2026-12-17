<script setup lang="ts">
/** Active switch and edit / delete buttons of a catalog row. */
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Pencil, Trash2 } from 'lucide-vue-next';

defineProps<{
    name: string;
    isActive: boolean;
    busy?: boolean;
}>();

const emit = defineEmits<{
    toggle: [value: boolean];
    edit: [];
    delete: [];
}>();
</script>

<template>
    <div class="flex items-center justify-end gap-1">
        <Switch
            :checked="isActive"
            :disabled="busy"
            :aria-label="$t('catalog.ui.toggle_label', { name })"
            @update:checked="(value: boolean) => emit('toggle', value)"
        />
        <Button type="button" variant="ghost" size="icon" :aria-label="$t('catalog.ui.edit_named', { name })" @click="emit('edit')">
            <Pencil class="size-4" aria-hidden="true" />
        </Button>
        <Button
            type="button"
            variant="ghost"
            size="icon"
            class="text-destructive hover:text-destructive dark:text-red-400"
            :aria-label="$t('catalog.ui.delete_named', { name })"
            @click="emit('delete')"
        >
            <Trash2 class="size-4" aria-hidden="true" />
        </Button>
    </div>
</template>
