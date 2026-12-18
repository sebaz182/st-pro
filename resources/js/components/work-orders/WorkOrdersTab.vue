<script setup lang="ts">
/** "Órdenes de trabajo" tab of the client and device cards: latest orders with their state and a link to create a new one. */
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import StatusBadge from '@/components/work-orders/StatusBadge.vue';
import { formatDay } from '@/composables/useFormat';
import type { WorkOrdersTab } from '@/types';
import { Link } from '@inertiajs/vue3';
import { ClipboardList, Plus } from 'lucide-vue-next';

defineProps<{ tab: WorkOrdersTab; empty: string; emptyHint?: string }>();
</script>

<template>
    <div>
        <div v-if="tab.create_url" class="flex justify-end border-b p-3">
            <Button size="sm" as-child>
                <Link :href="tab.create_url">
                    <Plus aria-hidden="true" />
                    {{ $t('work_orders.index.new') }}
                </Link>
            </Button>
        </div>

        <ul v-if="tab.items.length > 0" class="divide-y">
            <li v-for="item in tab.items" :key="item.id" class="flex flex-col gap-1 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="item.url" class="font-medium underline-offset-4 hover:underline focus-visible:underline">{{ item.code }}</Link>
                    <StatusBadge :status="item.status" :label="item.status_label" />
                    <Badge v-if="item.overdue" variant="destructive">{{ $t('work_orders.index.overdue_badge') }}</Badge>
                </div>
                <p class="text-sm text-muted-foreground">{{ [item.device, formatDay(item.received_at)].filter(Boolean).join(' · ') }}</p>
            </li>
        </ul>
        <p v-if="tab.total > tab.items.length" class="border-t px-4 py-2 text-center text-xs text-muted-foreground">
            {{ $t('work_orders.index.tab_more', { shown: String(tab.items.length), total: String(tab.total) }) }}
        </p>

        <div v-if="tab.items.length === 0" class="flex flex-col items-center gap-2 px-4 py-12 text-center">
            <ClipboardList class="size-8 text-muted-foreground" aria-hidden="true" />
            <p class="font-medium">{{ empty }}</p>
            <p v-if="emptyHint" class="text-sm text-muted-foreground">{{ emptyHint }}</p>
        </div>
    </div>
</template>
