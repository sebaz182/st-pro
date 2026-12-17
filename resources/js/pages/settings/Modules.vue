<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ModuleInfo } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Info, Lock } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    modules: ModuleInfo[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.modules'), href: route('modules.index') }];

const confirming = ref<ModuleInfo | null>(null);
const confirmOpen = ref(false);
const processing = ref<string | null>(null);
const error = ref<string | null>(null);

function toggleDisabled(module: ModuleInfo): boolean {
    if (processing.value !== null || !module.available) {
        return true;
    }

    return module.enabled ? !module.can_disable : !module.can_enable;
}

function send(module: ModuleInfo, enabled: boolean): void {
    processing.value = module.key;
    error.value = null;

    router.put(
        route('modules.update', module.key),
        { enabled },
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmOpen.value = false;
            },
            onError: (errors) => {
                error.value = errors.module ?? Object.values(errors)[0] ?? trans('ui.errors.server');
                confirmOpen.value = false;
            },
            onFinish: () => {
                processing.value = null;
            },
        },
    );
}

function onToggle(module: ModuleInfo, checked: boolean): void {
    if (checked) {
        send(module, true);

        return;
    }

    // Switching off asks first.
    confirming.value = module;
    confirmOpen.value = true;
}

function status(module: ModuleInfo): string {
    return module.enabled ? trans('settings.modules.on') : trans('settings.modules.off');
}
</script>

<template>
    <Head :title="$t('settings.modules.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="$t('settings.modules.title')" :description="$t('settings.modules.description')" />

            <Alert v-if="error" variant="destructive" role="alert">
                <Info aria-hidden="true" />
                <AlertDescription>{{ error }}</AlertDescription>
            </Alert>

            <ul class="grid gap-4 md:grid-cols-2" :aria-label="$t('settings.modules.title')">
                <li v-for="module in modules" :key="module.key" :data-module="module.key">
                    <Card class="h-full" :class="{ 'opacity-80': !module.available }">
                        <CardHeader class="gap-2">
                            <div class="flex items-start justify-between gap-3">
                                <div class="grid gap-1.5">
                                    <CardTitle as="h2" class="text-lg">
                                        <Label :for="`module-${module.key}`" class="cursor-pointer text-lg font-semibold leading-none">{{
                                            module.label
                                        }}</Label>
                                    </CardTitle>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Badge v-if="!module.available" variant="secondary">{{ $t('modules.coming_soon') }}</Badge>
                                        <Badge v-else :variant="module.enabled ? 'default' : 'outline'">{{ status(module) }}</Badge>
                                    </div>
                                </div>
                                <Switch
                                    :id="`module-${module.key}`"
                                    :checked="module.enabled"
                                    :disabled="toggleDisabled(module)"
                                    :aria-describedby="`module-${module.key}-description`"
                                    @update:checked="(checked: boolean) => onToggle(module, checked)"
                                />
                            </div>
                            <CardDescription :id="`module-${module.key}-description`">{{ module.description }}</CardDescription>
                        </CardHeader>
                        <CardContent v-if="module.dependencies.length || module.blocked_reason" class="grid gap-2 text-sm">
                            <p v-if="module.dependencies.length" class="text-muted-foreground">
                                {{ $t('settings.modules.requires') }}:
                                <span class="font-medium text-foreground">{{
                                    module.dependencies.map((dependency) => dependency.label).join(', ')
                                }}</span>
                            </p>
                            <p v-if="module.blocked_reason && module.available" class="flex items-start gap-1.5 text-amber-700 dark:text-amber-400">
                                <Lock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                {{ module.blocked_reason }}
                            </p>
                        </CardContent>
                    </Card>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            v-model:open="confirmOpen"
            :title="$t('settings.modules.disable_title', { module: confirming?.label ?? '' })"
            :description="$t('settings.modules.disable_description', { module: confirming?.label ?? '' })"
            :confirm-label="$t('settings.modules.disable_confirm')"
            :processing="processing !== null"
            destructive
            @confirm="confirming && send(confirming, false)"
        />
    </AppLayout>
</template>
