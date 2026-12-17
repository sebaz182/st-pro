<script setup lang="ts">
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import type { UserStatus } from '@/types';
import { computed } from 'vue';

const props = defineProps<{
    status: UserStatus;
    label: string;
}>();

const variant = computed<BadgeVariants['variant']>(() => {
    switch (props.status) {
        case 'active':
            return 'success';
        case 'pending':
            return 'warning';
        default:
            return 'muted';
    }
});
</script>

<template>
    <Badge :variant="variant">{{ label }}</Badge>
</template>
