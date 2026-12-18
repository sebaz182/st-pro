<script setup lang="ts">
/** Change history (activity log) of a record: one entry per change, with before and after of each field. */
import { Badge } from '@/components/ui/badge';
import { formatDateTime, isIsoDateTime } from '@/composables/useFormat';
import type { ClientHistoryItem } from '@/types';
import { trans } from 'laravel-vue-i18n';
import { ArrowRight } from 'lucide-vue-next';

defineProps<{ activities: ClientHistoryItem[] }>();

/** Human readable value of a logged field. */
function display(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return trans('ui.common.empty_value');
    }

    if (typeof value === 'boolean') {
        return value ? trans('ui.common.yes') : trans('ui.common.no');
    }

    if (isIsoDateTime(value)) {
        return formatDateTime(value) ?? value;
    }

    return typeof value === 'object' ? JSON.stringify(value) : String(value);
}

function eventVariant(event: string | null): 'success' | 'destructive' | 'secondary' {
    if (event === 'created') {
        return 'success';
    }

    return event === 'deleted' ? 'destructive' : 'secondary';
}
</script>

<template>
    <ol v-if="activities.length > 0" class="divide-y">
        <li v-for="activity in activities" :key="activity.id" class="flex flex-col gap-3 p-4">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge :variant="eventVariant(activity.event)">{{ activity.event_label ?? $t('ui.common.unknown') }}</Badge>
                    <span class="text-sm text-muted-foreground">
                        {{ activity.causer ? $t('ui.history.by', { name: activity.causer }) : $t('ui.history.no_causer') }}
                    </span>
                </div>
                <time :datetime="activity.created_at ?? undefined" class="whitespace-nowrap text-sm text-muted-foreground">
                    {{ formatDateTime(activity.created_at) }}
                </time>
            </div>

            <dl v-if="activity.changes.length > 0" class="grid gap-2 text-sm lg:grid-cols-2">
                <div v-for="change in activity.changes" :key="change.field" class="grid gap-1 rounded-md border bg-muted/30 p-3">
                    <dt class="font-medium">{{ change.label }}</dt>
                    <dd class="flex flex-wrap items-center gap-2">
                        <span class="sr-only">{{ $t('ui.history.before') }}:</span>
                        <span class="break-all rounded bg-red-50 px-1.5 py-0.5 text-red-800 line-through dark:bg-red-500/10 dark:text-red-300">
                            {{ display(change.old) }}
                        </span>
                        <ArrowRight class="size-4 text-muted-foreground" aria-hidden="true" />
                        <span class="sr-only">{{ $t('ui.history.after') }}:</span>
                        <span class="break-all rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">
                            {{ display(change.new) }}
                        </span>
                    </dd>
                </div>
            </dl>
        </li>
    </ol>
    <p v-else class="px-4 py-12 text-center text-muted-foreground">{{ $t('ui.history.empty') }}</p>
</template>
