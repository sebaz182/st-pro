<script setup lang="ts">
import { formatDateTime } from '@/composables/useFormat';
import type { WorkOrderTimelineItem } from '@/types';

defineProps<{ items: WorkOrderTimelineItem[] }>();
</script>

<template>
    <ol v-if="items.length > 0" class="relative ml-2 grid gap-4 border-l pl-5">
        <li v-for="(item, index) in items" :key="item.id" class="relative">
            <span
                class="absolute -left-[1.6rem] top-1.5 size-2.5 rounded-full border-2 border-background"
                :class="index === items.length - 1 ? 'bg-primary' : 'bg-muted-foreground/50'"
                aria-hidden="true"
            />
            <p class="text-sm font-medium">
                {{ item.to_label }}
                <span v-if="index === items.length - 1" class="sr-only">({{ $t('work_orders.show.timeline_current') }})</span>
            </p>
            <p v-if="item.outcome_label" class="text-sm">{{ item.outcome_label }}</p>
            <p v-if="item.reason" class="whitespace-pre-line break-words text-sm text-muted-foreground">{{ item.reason }}</p>
            <p class="text-xs text-muted-foreground">
                <time :datetime="item.at ?? undefined">{{ formatDateTime(item.at) }}</time>
                <template v-if="item.by"> · {{ $t('work_orders.show.timeline_by', { name: item.by }) }}</template>
            </p>
        </li>
    </ol>
    <p v-else class="text-sm text-muted-foreground">{{ $t('work_orders.show.timeline_empty') }}</p>
</template>
