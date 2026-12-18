<script setup lang="ts">
import FormField from '@/components/settings/FormField.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { useId, watch } from 'vue';

const props = defineProps<{
    orderNumber: number;
    outcomes: { value: string; label: string }[];
    workPerformed: string | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const id = useId();
const form = useForm({ outcome: '', work_performed: props.workPerformed ?? '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.outcome = props.outcomes.length === 1 ? props.outcomes[0].value : '';
        form.work_performed = props.workPerformed ?? '';
        form.clearErrors();
    }
});

function submit(): void {
    form.post(route('work-orders.ready', props.orderNumber), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="$t('work_orders.dialogs.ready_title')"
        :description="$t('work_orders.dialogs.ready_description')"
        :submit-label="$t('work_orders.dialogs.ready_submit')"
        :processing="form.processing"
        @submit="submit"
    >
        <FormField :id="`${id}-outcome`" :label="$t('work_orders.dialogs.ready_outcome')" :error="form.errors.outcome" required>
            <Select v-model="form.outcome">
                <SelectTrigger :id="`${id}-outcome`" :aria-invalid="form.errors.outcome ? 'true' : undefined">
                    <SelectValue :placeholder="$t('work_orders.dialogs.ready_outcome_placeholder')" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem v-for="outcome in outcomes" :key="outcome.value" :value="outcome.value">{{ outcome.label }}</SelectItem>
                </SelectContent>
            </Select>
        </FormField>
        <FormField
            :id="`${id}-work`"
            :label="$t('work_orders.dialogs.ready_work')"
            :help="$t('work_orders.dialogs.ready_work_help')"
            :error="form.errors.work_performed"
        >
            <template #default="{ describedBy, invalid }">
                <Textarea
                    :id="`${id}-work`"
                    v-model="form.work_performed"
                    rows="4"
                    maxlength="5000"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>
    </FormDialog>
</template>
