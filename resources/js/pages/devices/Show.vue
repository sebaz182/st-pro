<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, DeviceClientInfo, DeviceDetail } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Check, ClipboardList, Copy, Pencil } from 'lucide-vue-next';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    device: DeviceDetail;
    client: DeviceClientInfo;
    work_orders: { status: 'pending'; items: unknown[] };
    can: { update: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.devices'), href: route('devices.index') },
    { title: props.device.name, href: route('devices.show', props.device.id) },
];

const copied = ref(false);

async function copySerial(): Promise<void> {
    if (!props.device.serial_number) {
        return;
    }

    try {
        await navigator.clipboard.writeText(props.device.serial_number);
        copied.value = true;
        toast.success(trans('devices.show.copied', { label: props.device.serial_label }));
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        toast.error(trans('devices.show.copy_failed'));
    }
}

const dash = (value: string | null) => value ?? trans('devices.show.not_provided');
</script>

<template>
    <Head :title="device.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="device.name">
                <template v-if="can.update" #actions>
                    <Button as-child>
                        <Link :href="route('devices.edit', device.id)">
                            <Pencil aria-hidden="true" />
                            {{ $t('devices.show.edit') }}
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                <Badge v-if="device.type" variant="secondary">{{ device.type }}</Badge>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-muted-foreground">{{ device.serial_label }}:</span>
                    <template v-if="device.serial_number">
                        <span class="font-mono font-medium" data-serial>{{ device.serial_number }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="size-8"
                            :aria-label="$t('devices.show.copy_label', { label: device.serial_label })"
                            @click="copySerial"
                        >
                            <Check v-if="copied" class="size-4 text-emerald-600" aria-hidden="true" />
                            <Copy v-else class="size-4" aria-hidden="true" />
                        </Button>
                    </template>
                    <span v-else class="text-muted-foreground">
                        {{ device.requires_imei ? $t('devices.show.serial_pending') : $t('devices.show.serial_none') }}
                    </span>
                </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('devices.show.card_data') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">{{ $t('devices.show.brand') }}</dt>
                                <dd>{{ dash(device.brand) }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('devices.show.model') }}</dt>
                                <dd>{{ dash(device.model) }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('devices.show.variant') }}</dt>
                                <dd>{{ dash(device.variant) }}</dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('devices.show.card_client') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="sr-only">{{ $t('devices.show.card_client') }}</dt>
                                <dd class="flex flex-wrap items-center gap-2">
                                    <Link
                                        v-if="client.url"
                                        :href="client.url"
                                        class="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {{ client.name }}
                                    </Link>
                                    <span v-else class="font-medium">{{ client.name }}</span>
                                    <Badge v-if="client.deleted" variant="muted">{{ $t('devices.show.client_removed') }}</Badge>
                                </dd>
                            </div>
                            <div v-if="client.mobile_phone">
                                <dt class="text-muted-foreground">{{ $t('devices.show.mobile_phone') }}</dt>
                                <dd>
                                    <a
                                        :href="`tel:${client.mobile_phone.replace(/[^\d+]/g, '')}`"
                                        class="underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {{ client.mobile_phone }}
                                    </a>
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card class="md:col-span-2">
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('devices.show.card_notes') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4 text-sm">
                        <p v-if="device.notes" class="whitespace-pre-line break-words">{{ device.notes }}</p>
                        <p v-else class="text-muted-foreground">{{ $t('devices.show.no_notes') }}</p>
                        <p class="border-t pt-3 text-xs text-muted-foreground">
                            {{ $t('devices.show.created') }}: {{ formatDateTime(device.created_at) }}
                            <template v-if="device.created_by"> {{ $t('devices.show.by', { name: device.created_by }) }}</template>
                            <br />
                            {{ $t('devices.show.updated') }}: {{ formatDateTime(device.updated_at) }}
                            <template v-if="device.updated_by"> {{ $t('devices.show.by', { name: device.updated_by }) }}</template>
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Tabs default-value="work_orders" class="w-full">
                <TabsList class="h-auto w-full justify-start overflow-x-auto sm:w-auto" :aria-label="$t('devices.show.tab_label')">
                    <TabsTrigger value="work_orders">{{ $t('devices.show.tab_work_orders') }}</TabsTrigger>
                </TabsList>
                <TabsContent value="work_orders">
                    <Card>
                        <CardContent class="p-0">
                            <ul v-if="work_orders.items.length > 0" class="divide-y" />
                            <div v-else class="flex flex-col items-center gap-2 px-4 py-12 text-center">
                                <ClipboardList class="size-8 text-muted-foreground" aria-hidden="true" />
                                <p class="font-medium">{{ $t('devices.show.work_orders_empty') }}</p>
                                <p class="text-sm text-muted-foreground">{{ $t('devices.show.work_orders_empty_hint') }}</p>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </div>
    </AppLayout>
</template>
