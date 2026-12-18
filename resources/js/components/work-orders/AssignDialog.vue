<script setup lang="ts">
import FormField from '@/components/settings/FormField.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, useId, watch } from 'vue';

const props = defineProps<{
    orderNumber: number;
    technicians: { id: number; name: string }[];
    current: number | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const NONE = 'none';
const id = useId();
const form = useForm<{ technician_id: number | null }>({ technician_id: props.current });

watch(open, (isOpen) => {
    if (isOpen) {
        form.technician_id = props.current;
        form.clearErrors();
    }
});

const selected = computed({
    get: () => (form.technician_id === null ? NONE : String(form.technician_id)),
    set: (value: string) => (form.technician_id = value === NONE ? null : Number(value)),
});

function submit(): void {
    form.post(route('work-orders.assign', props.orderNumber), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="$t('work_orders.dialogs.assign_title')"
        :description="$t('work_orders.dialogs.assign_description')"
        :submit-label="$t('work_orders.dialogs.assign_submit')"
        :processing="form.processing"
        @submit="submit"
    >
        <p v-if="technicians.length === 0" class="text-sm text-muted-foreground">{{ $t('work_orders.dialogs.assign_empty') }}</p>
        <FormField :id="`${id}-tech`" :label="$t('work_orders.dialogs.assign_label')" :error="form.errors.technician_id">
            <Select v-model="selected">
                <SelectTrigger :id="`${id}-tech`">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="NONE">{{ $t('work_orders.dialogs.assign_none') }}</SelectItem>
                    <SelectItem v-for="technician in technicians" :key="technician.id" :value="String(technician.id)">{{
                        technician.name
                    }}</SelectItem>
                </SelectContent>
            </Select>
        </FormField>
    </FormDialog>
</template>
