<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    paginator: Omit<Paginated<unknown>, 'data'>;
}>();

// Laravel's "links" include previous and next at both ends: keep only the pages.
const pages = computed(() => props.paginator.links.slice(1, -1));
</script>

<template>
    <div class="flex flex-col items-center justify-between gap-3 sm:flex-row">
        <p class="text-sm text-muted-foreground" aria-live="polite">
            <template v-if="paginator.total > 0">
                {{ $t('ui.pagination.summary', { from: String(paginator.from), to: String(paginator.to), total: String(paginator.total) }) }}
            </template>
            <template v-else>{{ $t('ui.pagination.summary_empty') }}</template>
        </p>

        <nav v-if="paginator.last_page > 1" :aria-label="$t('ui.pagination.label')" class="flex items-center gap-1">
            <Button v-if="paginator.prev_page_url" variant="outline" size="sm" as-child>
                <Link :href="paginator.prev_page_url" preserve-state rel="prev">
                    <ChevronLeft aria-hidden="true" />
                    <span class="hidden sm:inline">{{ $t('ui.pagination.previous') }}</span>
                    <span class="sr-only sm:hidden">{{ $t('ui.pagination.previous') }}</span>
                </Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                <ChevronLeft aria-hidden="true" />
                <span class="hidden sm:inline">{{ $t('ui.pagination.previous') }}</span>
                <span class="sr-only sm:hidden">{{ $t('ui.pagination.previous') }}</span>
            </Button>

            <!-- Page numbers: hidden on narrow screens, where "page X of Y" is enough. -->
            <div class="hidden items-center gap-1 md:flex">
                <template v-for="(link, index) in pages" :key="index">
                    <span v-if="link.url === null" class="px-2 text-sm text-muted-foreground" aria-hidden="true">…</span>
                    <Button v-else :variant="link.active ? 'default' : 'ghost'" size="sm" class="min-w-8" as-child>
                        <Link
                            :href="link.url"
                            preserve-state
                            :aria-current="link.active ? 'page' : undefined"
                            :aria-label="$t('ui.pagination.page', { page: link.label })"
                        >
                            {{ link.label }}
                        </Link>
                    </Button>
                </template>
            </div>
            <span class="px-2 text-sm text-muted-foreground md:hidden">{{ paginator.current_page }} / {{ paginator.last_page }}</span>

            <Button v-if="paginator.next_page_url" variant="outline" size="sm" as-child>
                <Link :href="paginator.next_page_url" preserve-state rel="next">
                    <span class="hidden sm:inline">{{ $t('ui.pagination.next') }}</span>
                    <span class="sr-only sm:hidden">{{ $t('ui.pagination.next') }}</span>
                    <ChevronRight aria-hidden="true" />
                </Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                <span class="hidden sm:inline">{{ $t('ui.pagination.next') }}</span>
                <span class="sr-only sm:hidden">{{ $t('ui.pagination.next') }}</span>
                <ChevronRight aria-hidden="true" />
            </Button>
        </nav>
    </div>
</template>
