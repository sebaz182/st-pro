<script setup lang="ts">
/**
 * Lock of the device: none, PIN, password or pattern. When the order already
 * has one (edit), the value is never shown: it can be kept, replaced or removed.
 */
import InputError from '@/components/InputError.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PatternGrid from '@/components/work-orders/PatternGrid.vue';
import type { PasswordType } from '@/types';
import { Lock } from 'lucide-vue-next';
import { computed, ref, useId } from 'vue';

const props = withDefaults(
    defineProps<{
        /** Type of the lock already saved (edit), null when there is none. */
        existingType?: PasswordType | null;
        error?: string;
        typeError?: string;
    }>(),
    { existingType: null, error: undefined, typeError: undefined },
);

const type = defineModel<PasswordType | ''>('type', { required: true });
const value = defineModel<string>('value', { required: true });
const remove = defineModel<boolean>('remove', { default: false });

const id = useId();
const NONE = 'none';
const types: PasswordType[] = ['pin', 'password', 'pattern'];

// With a saved lock, the fields only show when the person chooses to replace it.
const replacing = ref(false);
const showFields = computed(() => props.existingType === null || replacing.value);

const typeModel = computed({
    get: () => (type.value === '' ? NONE : type.value),
    set: (next: string) => {
        type.value = next === NONE ? '' : (next as PasswordType);
        value.value = '';
    },
});

function replace(): void {
    replacing.value = true;
    remove.value = false;
}

function keep(): void {
    replacing.value = false;
    remove.value = false;
    type.value = '';
    value.value = '';
}

function markRemove(): void {
    replacing.value = false;
    remove.value = true;
    type.value = '';
    value.value = '';
}
</script>

<template>
    <div class="grid gap-3">
        <div v-if="existingType !== null" class="grid gap-3 rounded-md border bg-muted/30 p-3">
            <p class="flex items-center gap-2 text-sm">
                <Lock class="size-4 shrink-0" aria-hidden="true" />
                {{ $t('work_orders.form.password_loaded', { type: $t(`work_orders.password_types.${existingType}`) }) }}
            </p>
            <p v-if="remove" class="text-sm text-amber-700 dark:text-amber-400" role="status">{{ $t('work_orders.form.password_will_remove') }}</p>
            <div class="flex flex-wrap gap-2">
                <Button type="button" size="sm" :variant="replacing ? 'default' : 'outline'" :aria-pressed="replacing" @click="replace">
                    {{ $t('work_orders.form.password_replace') }}
                </Button>
                <Button type="button" size="sm" :variant="remove ? 'default' : 'outline'" :aria-pressed="remove" @click="markRemove">
                    {{ $t('work_orders.form.password_remove') }}
                </Button>
                <Button v-if="replacing || remove" type="button" size="sm" variant="ghost" @click="keep">
                    {{ $t('work_orders.form.password_keep') }}
                </Button>
            </div>
        </div>

        <template v-if="showFields">
            <FormField :id="`${id}-type`" :label="$t('work_orders.form.password_type')" :error="typeError">
                <Select v-model="typeModel">
                    <SelectTrigger :id="`${id}-type`">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="NONE">{{ $t('work_orders.form.password_none') }}</SelectItem>
                        <SelectItem v-for="option in types" :key="option" :value="option">{{ $t(`work_orders.form.password_${option}`) }}</SelectItem>
                    </SelectContent>
                </Select>
            </FormField>

            <div v-if="type === 'pattern'" class="grid gap-2">
                <p :id="`${id}-pattern`" class="text-sm font-medium">{{ $t('work_orders.form.password_pattern') }}</p>
                <p class="text-xs text-muted-foreground">{{ $t('work_orders.form.pattern_help') }}</p>
                <PatternGrid v-model="value" :labelledby="`${id}-pattern`" />
                <InputError :message="error" />
            </div>

            <div v-else-if="type === 'pin' || type === 'password'" class="grid gap-1.5">
                <Label :for="`${id}-value`">{{
                    type === 'pin' ? $t('work_orders.form.password_pin_value') : $t('work_orders.form.password_value')
                }}</Label>
                <Input
                    :id="`${id}-value`"
                    v-model="value"
                    type="text"
                    :inputmode="type === 'pin' ? 'numeric' : undefined"
                    :maxlength="type === 'pin' ? 16 : 255"
                    autocomplete="off"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="error ? `${id}-value-error` : undefined"
                />
                <InputError :id="`${id}-value-error`" :message="error" />
            </div>
        </template>

        <p class="text-xs text-muted-foreground">{{ $t('work_orders.form.password_help') }}</p>
    </div>
</template>
