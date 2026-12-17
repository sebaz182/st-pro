<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { computed } from 'vue';

/** Label + control + help + error, with the label and the messages tied to the control. */
const props = defineProps<{
    id: string;
    label: string;
    error?: string;
    help?: string;
    required?: boolean;
}>();

const describedBy = computed(
    () => [props.help ? `${props.id}-help` : null, props.error ? `${props.id}-error` : null].filter(Boolean).join(' ') || undefined,
);
</script>

<template>
    <div class="grid content-start gap-1.5">
        <Label :for="id"
            >{{ label }}<span v-if="required" class="text-destructive" aria-hidden="true"> *</span></Label
        >
        <slot :described-by="describedBy" :invalid="!!error" />
        <p v-if="help" :id="`${id}-help`" class="text-xs text-muted-foreground">{{ help }}</p>
        <InputError :id="`${id}-error`" :message="error" />
    </div>
</template>
