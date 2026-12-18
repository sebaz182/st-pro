<script setup lang="ts">
/** Checklist of the device type: each item works, fails or could not be tested, with an optional note. */
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import type { ChecklistResult, FormChecklistEntry } from '@/types';
import { PowerOff } from 'lucide-vue-next';
import { useId } from 'vue';

defineProps<{ required?: boolean }>();

const entries = defineModel<FormChecklistEntry[]>({ required: true });

const id = useId();
const results: ChecklistResult[] = ['works', 'fails', 'untested'];

function markAllUntested(): void {
    entries.value.forEach((entry) => (entry.result = 'untested'));
}
</script>

<template>
    <div class="grid gap-3">
        <div class="flex justify-end">
            <Button type="button" variant="outline" size="sm" @click="markAllUntested">
                <PowerOff aria-hidden="true" />
                {{ $t('work_orders.form.checklist_no_power') }}
            </Button>
        </div>

        <ul class="divide-y rounded-md border">
            <li v-for="(entry, index) in entries" :key="entry.key" class="grid gap-2 p-3">
                <fieldset class="grid gap-2">
                    <legend class="font-medium">
                        {{ entry.label }}
                        <span v-if="required && entry.result === ''" class="ml-1 text-xs font-normal text-muted-foreground">*</span>
                    </legend>
                    <RadioGroup
                        :model-value="entry.result === '' ? undefined : entry.result"
                        class="flex flex-wrap gap-x-4 gap-y-2"
                        :aria-label="$t('work_orders.form.checklist_item', { item: entry.label })"
                        @update:model-value="(value) => (entry.result = value as ChecklistResult)"
                    >
                        <div v-for="result in results" :key="result" class="flex items-center gap-2">
                            <RadioGroupItem :id="`${id}-${index}-${result}`" :value="result" />
                            <Label :for="`${id}-${index}-${result}`" class="cursor-pointer font-normal">{{
                                $t(`work_orders.checklist_results.${result}`)
                            }}</Label>
                        </div>
                    </RadioGroup>
                </fieldset>
                <Input
                    v-model="entry.note"
                    maxlength="255"
                    :placeholder="$t('work_orders.form.checklist_note')"
                    :aria-label="$t('work_orders.form.checklist_note_for', { item: entry.label })"
                />
            </li>
        </ul>
    </div>
</template>
