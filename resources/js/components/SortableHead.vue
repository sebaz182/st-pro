<script setup lang="ts">
import { TableHead } from '@/components/ui/table';
import type { SortDirection } from '@/types';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    active: boolean;
    direction: SortDirection;
}>();

const emit = defineEmits<{
    sort: [];
}>();

const ariaSort = computed(() => {
    if (!props.active) {
        return 'none';
    }

    return props.direction === 'asc' ? 'ascending' : 'descending';
});
</script>

<template>
    <TableHead :aria-sort="ariaSort">
        <button
            type="button"
            class="-ml-2 inline-flex items-center gap-1 rounded-md px-2 py-1 hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :class="{ 'text-foreground': active }"
            @click="emit('sort')"
        >
            {{ label }}
            <span class="sr-only">
                ({{ $t('ui.table.sort_by', { column: label })
                }}<template v-if="active">, {{ direction === 'asc' ? $t('ui.table.sorted_asc') : $t('ui.table.sorted_desc') }}</template
                >)
            </span>
            <ArrowUp v-if="active && direction === 'asc'" class="size-3.5" aria-hidden="true" />
            <ArrowDown v-else-if="active && direction === 'desc'" class="size-3.5" aria-hidden="true" />
            <ArrowUpDown v-else class="size-3.5 opacity-50" aria-hidden="true" />
        </button>
    </TableHead>
</template>
