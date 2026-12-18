<script setup lang="ts">
/** Dialog with a single reason: pause, withdraw without repair and cancel use it. */
import FormField from '@/components/settings/FormField.vue';
import { Textarea } from '@/components/ui/textarea';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { useId, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        url: string;
        title: string;
        description: string;
        label: string;
        submitLabel: string;
        required?: boolean;
        destructive?: boolean;
    }>(),
    { required: false, destructive: false },
);

const open = defineModel<boolean>('open', { default: false });

const id = useId();
const form = useForm({ reason: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

function submit(): void {
    form.post(props.url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="title"
        :description="description"
        :submit-label="submitLabel"
        :processing="form.processing"
        :destructive="destructive"
        @submit="submit"
    >
        <FormField :id="`${id}-reason`" :label="label" :error="form.errors.reason" :required="required">
            <template #default="{ describedBy, invalid }">
                <Textarea
                    :id="`${id}-reason`"
                    v-model="form.reason"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>
    </FormDialog>
</template>
