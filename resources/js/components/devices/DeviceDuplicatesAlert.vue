<script setup lang="ts">
/** Notice of devices with the same serial or IMEI: it never blocks, the person can load the device anyway. */
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { DeviceDuplicate } from '@/types';
import { ExternalLink, LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    duplicates: DeviceDuplicate[];
    processing?: boolean;
}>();

const emit = defineEmits<{
    review: [];
    'load-anyway': [];
}>();

const sameClient = computed(() => props.duplicates.some((duplicate) => duplicate.same_client));
</script>

<template>
    <section
        class="grid gap-3 rounded-md border border-amber-300 bg-amber-50 p-4 dark:border-amber-500/40 dark:bg-amber-500/10"
        role="alert"
        data-duplicates-alert
    >
        <div>
            <h2 class="text-sm font-semibold">{{ sameClient ? $t('devices.alert.title_same_client') : $t('devices.alert.title') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ sameClient ? $t('devices.alert.description_same_client') : $t('devices.alert.description') }}
            </p>
        </div>

        <ul class="grid max-h-64 gap-2 overflow-y-auto">
            <li v-for="duplicate in duplicates" :key="duplicate.id" class="rounded-md border bg-background p-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        v-if="duplicate.url"
                        :href="duplicate.url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex max-w-full items-center gap-1.5 font-medium underline-offset-4 hover:underline focus-visible:underline"
                        :aria-label="$t('devices.alert.open', { name: duplicate.name })"
                    >
                        <span class="truncate">{{ duplicate.name }}</span>
                        <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
                    </a>
                    <span v-else class="font-medium">{{ duplicate.name }}</span>
                    <Badge v-if="duplicate.same_client" variant="warning">{{ $t('devices.alert.same_client_badge') }}</Badge>
                </div>
                <p class="text-muted-foreground">
                    {{
                        [
                            duplicate.type,
                            duplicate.serial_number,
                            duplicate.same_client || !duplicate.client ? null : $t('devices.alert.of_client', { client: duplicate.client }),
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
            </li>
        </ul>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button type="button" variant="outline" @click="emit('review')">{{ $t('devices.alert.review') }}</Button>
            <Button type="button" :disabled="processing" @click="emit('load-anyway')">
                <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ $t('devices.alert.load_anyway') }}
            </Button>
        </div>
    </section>
</template>
