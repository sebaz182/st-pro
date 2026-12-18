<script setup lang="ts">
import DateInput from '@/components/DateInput.vue';
import FormField from '@/components/settings/FormField.vue';
import { Textarea } from '@/components/ui/textarea';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { useId, watch } from 'vue';

const props = defineProps<{
    orderNumber: number;
    diagnosis: string | null;
    estimatedDeliveryOn: string | null;
    today: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const id = useId();
const form = useForm({ diagnosis: props.diagnosis ?? '', estimated_delivery_on: props.estimatedDeliveryOn ?? '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.diagnosis = props.diagnosis ?? '';
        form.estimated_delivery_on = props.estimatedDeliveryOn ?? '';
        form.clearErrors();
    }
});

function submit(): void {
    form.put(route('work-orders.diagnosis', props.orderNumber), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="$t('work_orders.dialogs.diagnosis_title')"
        :description="$t('work_orders.dialogs.diagnosis_description')"
        :submit-label="$t('work_orders.dialogs.diagnosis_submit')"
        :processing="form.processing"
        @submit="submit"
    >
        <FormField
            :id="`${id}-diagnosis`"
            :label="$t('work_orders.dialogs.diagnosis_label')"
            :help="$t('work_orders.dialogs.diagnosis_help')"
            :error="form.errors.diagnosis"
            required
        >
            <template #default="{ describedBy, invalid }">
                <Textarea
                    :id="`${id}-diagnosis`"
                    v-model="form.diagnosis"
                    rows="5"
                    maxlength="5000"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>
        <FormField :id="`${id}-date`" :label="$t('work_orders.dialogs.estimated_label')" :error="form.errors.estimated_delivery_on" required>
            <template #default="{ describedBy, invalid }">
                <DateInput
                    :id="`${id}-date`"
                    v-model="form.estimated_delivery_on"
                    :min="today"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>
    </FormDialog>
</template>
