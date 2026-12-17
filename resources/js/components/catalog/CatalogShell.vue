<script setup lang="ts">
/** Header and tabs shared by the four screens of Configuración > Equipos. */
import PageHeader from '@/components/PageHeader.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    title: string;
    description: string;
}>();

const sections = [
    { key: 'types', route: 'catalog.types.index' },
    { key: 'brands', route: 'catalog.brands.index' },
    { key: 'models', route: 'catalog.models.index' },
    { key: 'faults', route: 'catalog.faults.index' },
] as const;

const page = usePage();
const path = computed(() => page.url.split('?')[0]);
const items = computed(() => sections.map((section) => ({ ...section, href: route(section.route, undefined, false) })));
</script>

<template>
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :title="title" :description="description">
            <template v-if="$slots.actions" #actions>
                <slot name="actions" />
            </template>
        </PageHeader>

        <nav :aria-label="$t('catalog.ui.nav_label')" class="-mx-1 overflow-x-auto px-1">
            <ul class="inline-flex min-w-full gap-1 rounded-lg bg-muted p-1 text-muted-foreground sm:min-w-0">
                <li v-for="item in items" :key="item.key">
                    <Link
                        :href="item.href"
                        :aria-current="path === item.href ? 'page' : undefined"
                        class="inline-flex items-center whitespace-nowrap rounded-md px-3 py-1.5 text-sm font-medium transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="path === item.href ? 'bg-background text-foreground shadow' : ''"
                    >
                        {{ $t(`catalog.ui.tabs.${item.key}`) }}
                    </Link>
                </li>
            </ul>
        </nav>

        <slot />
    </div>
</template>
