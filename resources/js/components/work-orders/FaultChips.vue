<script setup lang="ts">
/** Quick faults of the device type as toggle buttons. The parent adds or removes the text. */
import type { CatalogFault } from '@/types';

defineProps<{ faults: CatalogFault[]; labelledby: string }>();

const selected = defineModel<number[]>({ required: true });

const emit = defineEmits<{ added: [fault: CatalogFault]; removed: [fault: CatalogFault] }>();

function toggle(fault: CatalogFault): void {
    if (selected.value.includes(fault.id)) {
        selected.value = selected.value.filter((id) => id !== fault.id);
        emit('removed', fault);
    } else {
        selected.value = [...selected.value, fault.id];
        emit('added', fault);
    }
}
</script>

<template>
    <div class="flex flex-wrap gap-2" role="group" :aria-labelledby="labelledby">
        <button
            v-for="fault in faults"
            :key="fault.id"
            type="button"
            :aria-pressed="selected.includes(fault.id)"
            class="rounded-full border px-3 py-1.5 text-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground"
            @click="toggle(fault)"
        >
            {{ fault.name }}
        </button>
    </div>
</template>
