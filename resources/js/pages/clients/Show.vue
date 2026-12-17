<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ClientDetail, ClientTab } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { History, MessageCircle, Pencil, Phone, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    client: ClientDetail;
    whatsapp_url: string | null;
    tel_url: string | null;
    tabs: {
        equipment: ClientTab;
        work_orders: ClientTab;
        appointments: ClientTab | null;
    };
    open_work_orders_count: number;
    history_url: string | null;
    can: {
        update: boolean;
        delete: boolean;
        history: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: trans('ui.nav.clients'), href: route('clients.index') },
    { title: props.client.name, href: route('clients.show', props.client.id) },
];

const tabList = computed(() => {
    const list = [
        { key: 'equipment', label: trans('clients.tabs.equipment'), empty: trans('clients.tabs.equipment_empty'), tab: props.tabs.equipment },
        { key: 'work_orders', label: trans('clients.tabs.work_orders'), empty: trans('clients.tabs.work_orders_empty'), tab: props.tabs.work_orders },
    ];

    // The Agenda tab only exists while that module is switched on.
    if (props.tabs.appointments !== null) {
        list.push({
            key: 'appointments',
            label: trans('clients.tabs.appointments'),
            empty: trans('clients.tabs.appointments_empty'),
            tab: props.tabs.appointments,
        });
    }

    return list;
});

const confirmOpen = ref(false);
const deleting = ref(false);

const deleteDescription = computed(() =>
    props.open_work_orders_count > 0
        ? trans('clients.delete.description_open_orders', { count: String(props.open_work_orders_count) })
        : trans('clients.delete.description'),
);

function destroy(): void {
    router.delete(route('clients.destroy', props.client.id), {
        onStart: () => {
            deleting.value = true;
        },
        onFinish: () => {
            deleting.value = false;
            confirmOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="client.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
            <PageHeader :title="client.name">
                <template #actions>
                    <Button v-if="whatsapp_url" variant="outline" as-child>
                        <a :href="whatsapp_url" target="_blank" rel="noopener">
                            <MessageCircle aria-hidden="true" />
                            {{ $t('clients.show.whatsapp') }}
                        </a>
                    </Button>
                    <Button v-if="tel_url" variant="outline" as-child>
                        <a :href="tel_url">
                            <Phone aria-hidden="true" />
                            {{ $t('clients.show.call') }}
                        </a>
                    </Button>
                    <Button v-if="can.update" as-child>
                        <Link :href="route('clients.edit', client.id)">
                            <Pencil aria-hidden="true" />
                            {{ $t('clients.show.edit') }}
                        </Link>
                    </Button>
                    <Button v-if="can.history && history_url" variant="outline" as-child>
                        <Link :href="history_url">
                            <History aria-hidden="true" />
                            {{ $t('clients.show.history') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="can.delete"
                        variant="outline"
                        class="text-destructive hover:text-destructive dark:text-red-400"
                        @click="confirmOpen = true"
                    >
                        <Trash2 aria-hidden="true" />
                        {{ $t('clients.show.delete') }}
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-2 text-sm">
                <Badge variant="secondary">{{ client.type_label }}</Badge>
                <Badge v-if="open_work_orders_count > 0" variant="warning">{{
                    $t('clients.show.open_orders', { count: String(open_work_orders_count) })
                }}</Badge>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('clients.show.card_identity') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.document') }}</dt>
                                <dd>
                                    <template v-if="client.document_number">{{ client.document_type_label }} {{ client.document_number }}</template>
                                    <span v-else class="text-muted-foreground">{{ $t('clients.show.not_provided') }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.tax_condition') }}</dt>
                                <dd>{{ client.tax_condition_label ?? $t('clients.show.not_provided') }}</dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('clients.show.card_contact') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.mobile_phone') }}</dt>
                                <dd>{{ client.mobile_phone ?? $t('clients.show.not_provided') }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.phone') }}</dt>
                                <dd>{{ client.phone ?? $t('clients.show.not_provided') }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.email') }}</dt>
                                <dd class="break-all">
                                    <a v-if="client.email" :href="`mailto:${client.email}`" class="underline-offset-4 hover:underline">{{
                                        client.email
                                    }}</a>
                                    <template v-else>{{ $t('clients.show.not_provided') }}</template>
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('clients.show.card_address') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.address') }}</dt>
                                <dd>{{ client.address ?? $t('clients.show.not_provided') }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">{{ $t('clients.show.city') }}</dt>
                                <dd>{{ client.city ?? $t('clients.show.not_provided') }}</dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ $t('clients.show.card_notes') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4 text-sm">
                        <p v-if="client.notes" class="whitespace-pre-line break-words">{{ client.notes }}</p>
                        <p v-else class="text-muted-foreground">{{ $t('clients.show.no_notes') }}</p>
                        <p class="border-t pt-3 text-xs text-muted-foreground">
                            {{ $t('clients.show.created') }}: {{ formatDateTime(client.created_at) }}
                            <template v-if="client.created_by">{{ $t('clients.show.by', { name: client.created_by }) }}</template>
                            <br />
                            {{ $t('clients.show.updated') }}: {{ formatDateTime(client.updated_at) }}
                            <template v-if="client.updated_by">{{ $t('clients.show.by', { name: client.updated_by }) }}</template>
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Tabs default-value="equipment" class="w-full">
                <TabsList class="h-auto w-full justify-start overflow-x-auto sm:w-auto" :aria-label="$t('clients.tabs.label')">
                    <TabsTrigger v-for="item in tabList" :key="item.key" :value="item.key">{{ item.label }}</TabsTrigger>
                </TabsList>
                <TabsContent v-for="item in tabList" :key="item.key" :value="item.key">
                    <Card>
                        <CardContent class="p-0">
                            <ul v-if="item.tab.items.length > 0" class="divide-y" />
                            <p v-else class="px-4 py-12 text-center text-muted-foreground">{{ item.empty }}</p>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </div>

        <ConfirmDialog
            v-model:open="confirmOpen"
            :title="$t('clients.delete.title', { name: client.name })"
            :description="deleteDescription"
            :confirm-label="$t('clients.delete.confirm')"
            destructive
            :processing="deleting"
            @confirm="destroy"
        />
    </AppLayout>
</template>
