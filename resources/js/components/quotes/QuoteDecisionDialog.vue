<script setup lang="ts">
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Textarea } from '@/components/ui/textarea';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { formatCents, toCents } from '@/lib/quotes';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { TriangleAlert } from 'lucide-vue-next';
import { computed, ref, useId, watch } from 'vue';

/** Registers the answer of the client given at the counter, by phone, WhatsApp or mail. */
const props = defineProps<{
    code: string;
    total: string;
    amountDue: string;
    expired: boolean;
    channels: { value: string; label: string }[];
    acceptUrl: string;
    rejectUrl: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const id = useId();
const answer = ref<'accept' | 'reject'>('accept');
const form = useForm({ channel: 'counter', accept_late: false as boolean, reason: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        answer.value = 'accept';
        form.reset();
        form.clearErrors();
    }
});

const accepting = computed(() => answer.value === 'accept');

function submit(): void {
    if (accepting.value && props.expired && !form.accept_late) {
        form.setError('accept_late', trans('quotes.decision.late_required'));

        return;
    }

    form.clearErrors();
    form.transform((data) =>
        accepting.value
            ? { channel: data.channel, ...(props.expired ? { accept_late: data.accept_late } : {}) }
            : { channel: data.channel, reason: data.reason },
    ).post(accepting.value ? props.acceptUrl : props.rejectUrl, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="$t('quotes.decision.title', { code })"
        :description="$t('quotes.decision.description')"
        :submit-label="accepting ? $t('quotes.decision.submit_accept') : $t('quotes.decision.submit_reject')"
        :processing="form.processing"
        :destructive="!accepting"
        @submit="submit"
    >
        <dl class="grid gap-1 rounded-md border bg-muted/30 p-3 text-sm">
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.total') }}</dt>
                <dd class="font-semibold tabular-nums">{{ formatCents(toCents(total) ?? 0n) }}</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.amount_due') }}</dt>
                <dd class="font-semibold tabular-nums">{{ formatCents(toCents(amountDue) ?? 0n) }}</dd>
            </div>
        </dl>

        <fieldset class="grid gap-2">
            <legend class="text-sm font-medium">{{ $t('quotes.decision.answer') }}</legend>
            <RadioGroup v-model="answer" class="grid gap-2 sm:grid-cols-2">
                <div class="flex items-center gap-3 rounded-md border p-3">
                    <RadioGroupItem :id="`${id}-accept`" value="accept" />
                    <Label :for="`${id}-accept`" class="flex-1 cursor-pointer">{{ $t('quotes.decision.accepted') }}</Label>
                </div>
                <div class="flex items-center gap-3 rounded-md border p-3">
                    <RadioGroupItem :id="`${id}-reject`" value="reject" />
                    <Label :for="`${id}-reject`" class="flex-1 cursor-pointer">{{ $t('quotes.decision.rejected') }}</Label>
                </div>
            </RadioGroup>
        </fieldset>

        <fieldset class="grid gap-2">
            <legend class="text-sm font-medium">{{ $t('quotes.decision.channel') }}</legend>
            <RadioGroup v-model="form.channel" class="grid gap-2 sm:grid-cols-2">
                <div v-for="channel in channels" :key="channel.value" class="flex items-center gap-3 rounded-md border p-3">
                    <RadioGroupItem :id="`${id}-channel-${channel.value}`" :value="channel.value" />
                    <Label :for="`${id}-channel-${channel.value}`" class="flex-1 cursor-pointer">{{ channel.label }}</Label>
                </div>
            </RadioGroup>
            <p v-if="form.errors.channel" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.channel }}</p>
        </fieldset>

        <template v-if="accepting && expired">
            <Alert variant="warning">
                <TriangleAlert aria-hidden="true" />
                <AlertDescription>{{ $t('quotes.decision.expired_warning') }}</AlertDescription>
            </Alert>
            <div class="grid gap-1.5">
                <div class="flex items-start gap-2">
                    <Checkbox
                        :id="`${id}-late`"
                        :checked="form.accept_late"
                        :aria-invalid="form.errors.accept_late ? 'true' : undefined"
                        @update:checked="(checked) => (form.accept_late = checked === true)"
                    />
                    <Label :for="`${id}-late`" class="cursor-pointer font-normal">{{ $t('quotes.decision.accept_late') }}</Label>
                </div>
                <p v-if="form.errors.accept_late" class="text-sm text-red-600 dark:text-red-500" role="alert">{{ form.errors.accept_late }}</p>
            </div>
        </template>

        <FormField v-if="!accepting" :id="`${id}-reason`" :label="$t('quotes.decision.reason')" :error="form.errors.reason">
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
