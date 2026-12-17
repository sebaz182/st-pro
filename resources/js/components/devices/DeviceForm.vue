<script setup lang="ts">
import DeviceDuplicatesAlert from '@/components/devices/DeviceDuplicatesAlert.vue';
import DeviceFields from '@/components/devices/DeviceFields.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { CatalogOptions, DeviceDuplicate, DeviceFormValue } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    /** Client the device belongs to: shown, never editable. */
    client: { id: number | null; name: string | null };
    initial: DeviceFormValue;
    options: CatalogOptions;
    /** Devices with the same serial found by the last save attempt (flash). */
    duplicates: DeviceDuplicate[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
}>();

const form = useForm<DeviceFormValue & { confirm_duplicate: boolean }>({
    ...props.initial,
    confirm_duplicate: false,
});

const errors = computed(() => form.errors as Record<string, string | undefined>);

const showDuplicates = ref(false);

watch(
    () => errors.value.duplicates,
    (message) => {
        showDuplicates.value = !!message && props.duplicates.length > 0;
    },
);

function submit(confirmDuplicate = false): void {
    form.confirm_duplicate = confirmDuplicate;
    showDuplicates.value = false;
    form.submit(props.method, props.url, { preserveScroll: true });
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit(false)">
        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('devices.form.section_client') }}</CardTitle>
            </CardHeader>
            <CardContent class="space-y-1 text-sm">
                <p class="text-base font-medium">{{ client.name }}</p>
                <p class="text-muted-foreground">{{ $t('devices.form.client_fixed') }}</p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('devices.form.section_device') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <DeviceFields v-model="form" :options="options" :errors="errors" autofocus />
            </CardContent>
        </Card>

        <DeviceDuplicatesAlert
            v-if="showDuplicates"
            :duplicates="duplicates"
            :processing="form.processing"
            @review="showDuplicates = false"
            @load-anyway="submit(true)"
        />

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
            <Button variant="outline" as-child>
                <Link :href="cancelHref">{{ $t('ui.common.cancel') }}</Link>
            </Button>
            <Button type="submit" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
