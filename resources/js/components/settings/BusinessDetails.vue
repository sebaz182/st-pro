<script setup lang="ts">
import type { BusinessDetailBlock } from '@/types';

/**
 * Prints the blocks exactly as the server filtered them: this component never
 * decides whether a label is shown ("lo que no está cargado no se imprime").
 */
defineProps<{ blocks: BusinessDetailBlock[] }>();
</script>

<template>
    <div class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <section v-for="block in blocks" :key="block.key" :aria-label="block.title">
            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ block.title }}</h3>
            <dl class="space-y-0.5">
                <div v-for="item in block.items" :key="item.key" class="break-words">
                    <template v-if="item.key === 'address'">
                        <dt class="sr-only">{{ item.label }}</dt>
                        <dd>{{ item.value }}</dd>
                    </template>
                    <template v-else>
                        <dt class="inline text-muted-foreground">{{ item.label }}:</dt>
                        {{ ' ' }}
                        <dd class="inline">{{ item.value }}</dd>
                    </template>
                </div>
            </dl>
        </section>
    </div>
</template>
