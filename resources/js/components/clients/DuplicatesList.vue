<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { ClientDuplicate } from '@/types';
import { ExternalLink } from 'lucide-vue-next';

/**
 * Possible duplicates of a client. Each one links to its record in a new tab;
 * with `selectable` it also offers a "Usar este" button (quick-add dialog).
 */
defineProps<{
    duplicates: ClientDuplicate[];
    selectable?: boolean;
}>();

const emit = defineEmits<{
    select: [duplicate: ClientDuplicate];
}>();
</script>

<template>
    <ul class="grid max-h-64 gap-2 overflow-y-auto">
        <li
            v-for="duplicate in duplicates"
            :key="duplicate.id"
            class="flex flex-col gap-2 rounded-md border p-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="min-w-0 space-y-0.5 text-sm">
                <a
                    :href="duplicate.url"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex max-w-full items-center gap-1.5 font-medium underline-offset-4 hover:underline focus-visible:underline"
                    :aria-label="$t('clients.duplicates.open', { name: duplicate.name })"
                >
                    <span class="truncate">{{ duplicate.name }}</span>
                    <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
                </a>
                <p class="truncate text-muted-foreground">
                    {{ [duplicate.mobile_phone, duplicate.document, duplicate.email].filter(Boolean).join(' · ') }}
                </p>
            </div>
            <Button v-if="selectable" type="button" variant="secondary" size="sm" class="shrink-0" @click="emit('select', duplicate)">
                {{ $t('clients.duplicates.use_this') }}
            </Button>
        </li>
    </ul>
</template>
