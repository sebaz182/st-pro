<script setup lang="ts">
/** Accessories of the device type as checkboxes, plus a free "Otros" field. */
import FormField from '@/components/settings/FormField.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useId } from 'vue';

defineProps<{ options: string[]; otherError?: string }>();

const selected = defineModel<string[]>({ required: true });
const other = defineModel<string>('other', { required: true });

const id = useId();

function toggle(name: string, checked: boolean): void {
    selected.value = checked ? [...selected.value, name] : selected.value.filter((item) => item !== name);
}
</script>

<template>
    <div class="grid gap-4">
        <fieldset v-if="options.length > 0" class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">{{ $t('work_orders.form.accessories_label') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                <div v-for="(name, index) in options" :key="name" class="flex items-center gap-2">
                    <Checkbox
                        :id="`${id}-${index}`"
                        :checked="selected.includes(name)"
                        @update:checked="(checked) => toggle(name, checked === true)"
                    />
                    <Label :for="`${id}-${index}`" class="cursor-pointer font-normal">{{ name }}</Label>
                </div>
            </div>
        </fieldset>
        <p v-else class="text-sm text-muted-foreground">{{ $t('work_orders.form.accessories_none') }}</p>

        <FormField
            :id="`${id}-other`"
            :label="$t('work_orders.form.accessories_other')"
            :help="$t('work_orders.form.accessories_other_help')"
            :error="otherError"
        >
            <template #default="{ describedBy, invalid }">
                <Input
                    :id="`${id}-other`"
                    v-model="other"
                    maxlength="255"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>
    </div>
</template>
