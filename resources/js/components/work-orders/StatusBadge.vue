<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/work-orders';
import type { WorkOrderStatus } from '@/types';

defineProps<{ status: WorkOrderStatus; label: string }>();
</script>

<template>
    <Badge :variant="statusVariant(status)">{{ label }}</Badge>
</template>
