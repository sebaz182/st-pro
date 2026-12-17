<script setup lang="ts">
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: trans('ui.dashboard.title'),
        href: route('dashboard'),
    },
];

const page = usePage();
const userName = computed(() => page.props.auth.user?.name ?? '');
</script>

<template>
    <Head :title="$t('ui.dashboard.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4 md:p-6">
            <Card class="max-w-2xl">
                <CardHeader>
                    <CardTitle>{{ $t('ui.dashboard.welcome', { name: userName }) }}</CardTitle>
                    <CardDescription>{{ $t('ui.dashboard.welcome_description', { app: page.props.name }) }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <p class="text-sm text-muted-foreground">{{ $t('ui.dashboard.coming_soon') }}</p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
