<script setup lang="ts">
import DateInput from '@/components/DateInput.vue';
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import FormDialog from '@/components/work-orders/FormDialog.vue';
import { formatCents } from '@/lib/quotes';
import { Info } from 'lucide-vue-next';
import { useId } from 'vue';

/** Confirmation to send a draft: validity and estimated delivery date, a summary and what the client will be able to do. */
defineProps<{
    code: string;
    total: bigint;
    due: bigint;
    today: string;
    maxValidUntil: string;
    publicDecision: boolean;
    processing: boolean;
    errors: Record<string, string>;
}>();

const open = defineModel<boolean>('open', { default: false });
const validUntil = defineModel<string>('validUntil', { default: '' });
const delivery = defineModel<string>('delivery', { default: '' });

const emit = defineEmits<{ submit: [] }>();

const id = useId();
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="$t('quotes.send.title')"
        :description="$t('quotes.send.description')"
        :submit-label="$t('quotes.send.submit')"
        :processing="processing"
        @submit="emit('submit')"
    >
        <p v-if="errors.diagnosis || errors.lines" class="text-sm text-red-600 dark:text-red-500" role="alert">
            {{ errors.diagnosis ?? errors.lines }}
        </p>

        <dl class="grid gap-1 rounded-md border bg-muted/30 p-3 text-sm">
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.total') }}</dt>
                <dd class="font-semibold tabular-nums">{{ formatCents(total) }}</dd>
            </div>
            <div v-if="due !== total" class="flex justify-between gap-4">
                <dt class="text-muted-foreground">{{ $t('quotes.totals.amount_due') }}</dt>
                <dd class="font-semibold tabular-nums">{{ formatCents(due) }}</dd>
            </div>
        </dl>

        <div class="grid gap-4 sm:grid-cols-2">
            <FormField
                :id="`${id}-valid`"
                :label="$t('quotes.send.valid_until')"
                :help="$t('quotes.send.valid_until_help')"
                :error="errors.valid_until"
            >
                <template #default="{ describedBy, invalid }">
                    <DateInput
                        :id="`${id}-valid`"
                        v-model="validUntil"
                        class="w-full"
                        :min="today"
                        :max="maxValidUntil"
                        :aria-invalid="invalid ? 'true' : undefined"
                        :aria-describedby="describedBy"
                    />
                </template>
            </FormField>
            <FormField
                :id="`${id}-delivery`"
                :label="$t('quotes.send.delivery')"
                :help="$t('quotes.send.delivery_help')"
                :error="errors.estimated_delivery_on"
            >
                <template #default="{ describedBy, invalid }">
                    <DateInput
                        :id="`${id}-delivery`"
                        v-model="delivery"
                        class="w-full"
                        :min="today"
                        :aria-invalid="invalid ? 'true' : undefined"
                        :aria-describedby="describedBy"
                    />
                </template>
            </FormField>
        </div>

        <Alert>
            <Info aria-hidden="true" />
            <AlertDescription>
                {{ publicDecision ? $t('quotes.send.public_on') : $t('quotes.send.public_off') }}
                {{ $t('quotes.send.mail_later') }}
            </AlertDescription>
        </Alert>
    </FormDialog>
</template>
