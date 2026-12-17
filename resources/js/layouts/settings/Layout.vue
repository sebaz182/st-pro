<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

defineProps<{ wide?: boolean }>();

const sidebarNavItems = computed<NavItem[]>(() => [
    {
        title: trans('ui.settings.nav.profile'),
        href: route('profile.edit', undefined, false),
    },
    {
        title: trans('ui.settings.nav.password'),
        href: route('password.edit', undefined, false),
    },
    {
        title: trans('ui.settings.nav.appearance'),
        href: route('appearance', undefined, false),
    },
]);

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);
</script>

<template>
    <div class="px-4 py-6">
        <Heading :title="$t('ui.settings.title')" :description="$t('ui.settings.description')" />

        <div class="flex flex-col space-y-8 md:space-y-0 lg:flex-row lg:space-x-12 lg:space-y-0">
            <aside class="w-full max-w-xl lg:w-48">
                <nav class="flex flex-col space-x-0 space-y-1" :aria-label="$t('ui.settings.title')">
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="item.href"
                        variant="ghost"
                        :class="['w-full justify-start', { 'bg-muted': currentPath === item.href }]"
                        as-child
                    >
                        <Link :href="item.href" :aria-current="currentPath === item.href ? 'page' : undefined">
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 md:hidden" />

            <div class="min-w-0 flex-1" :class="wide ? 'md:max-w-3xl' : 'md:max-w-2xl'">
                <section class="space-y-12" :class="wide ? 'max-w-3xl' : 'max-w-xl'">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
