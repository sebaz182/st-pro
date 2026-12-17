<script setup lang="ts">
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

defineProps<{ id: string }>();

const model = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="flex items-center gap-3">
        <Switch :id="id" :checked="model" @update:checked="(value: boolean) => (model = value)" />
        <Label :for="id" class="cursor-pointer">{{ $t('catalog.ui.is_active') }}</Label>
    </div>
</template>
