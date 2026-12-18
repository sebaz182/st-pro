<script setup lang="ts">
/**
 * Device of the intake: one of the client's devices or a new one. The v-model
 * is the id of the chosen device, "new" for a new one or null when nothing is
 * chosen. The fields of the new device (DeviceFields) show up under "Equipo nuevo".
 */
import DeviceFields from '@/components/devices/DeviceFields.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import type { CatalogOptions, ClientDeviceOption, DeviceFormValue } from '@/types';
import { LoaderCircle } from 'lucide-vue-next';
import { useId } from 'vue';

withDefaults(
    defineProps<{
        devices: ClientDeviceOption[];
        options: CatalogOptions;
        /** Errors of the new device, keyed by field. */
        deviceErrors?: Record<string, string | undefined>;
        error?: string;
        loading?: boolean;
        loadError?: boolean;
        idPrefix?: string;
    }>(),
    { deviceErrors: () => ({}), error: undefined, loading: false, loadError: false, idPrefix: 'intake-device' },
);

const selected = defineModel<number | 'new' | null>({ required: true });
const newDevice = defineModel<DeviceFormValue>('newDevice', { required: true });

const id = useId();

function onChange(value: string | undefined): void {
    selected.value = value === 'new' ? 'new' : value ? Number(value) : null;
}
</script>

<template>
    <div class="grid gap-3">
        <p v-if="loading" class="flex items-center gap-2 text-sm text-muted-foreground" role="status">
            <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
            {{ $t('work_orders.form.device_loading') }}
        </p>
        <p v-if="loadError" class="text-sm text-destructive" role="alert">{{ $t('work_orders.form.device_load_error') }}</p>

        <fieldset v-if="!loading" class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">{{ $t('work_orders.form.device_existing') }}</legend>
            <p v-if="devices.length === 0" class="text-sm text-muted-foreground">{{ $t('work_orders.form.device_none') }}</p>

            <RadioGroup
                :model-value="selected === null ? undefined : String(selected)"
                class="grid gap-2"
                @update:model-value="(v) => onChange(v as string)"
            >
                <div
                    v-for="device in devices"
                    :key="device.id"
                    class="flex items-start gap-3 rounded-md border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                >
                    <RadioGroupItem :id="`${id}-${device.id}`" :value="String(device.id)" class="mt-0.5" />
                    <Label :for="`${id}-${device.id}`" class="grid cursor-pointer gap-0.5 font-normal">
                        <span class="font-medium">{{ device.name }}</span>
                        <span class="text-sm text-muted-foreground">
                            {{
                                [device.type, device.variant, device.serial_number ? `${device.serial_label}: ${device.serial_number}` : null]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </span>
                    </Label>
                </div>
                <div class="flex items-start gap-3 rounded-md border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                    <RadioGroupItem :id="`${id}-new`" value="new" class="mt-0.5" />
                    <Label :for="`${id}-new`" class="cursor-pointer font-medium">{{ $t('work_orders.form.device_new') }}</Label>
                </div>
            </RadioGroup>
            <InputError :message="error" />
        </fieldset>

        <div v-if="selected === 'new'" class="rounded-md border p-4">
            <DeviceFields v-model="newDevice" :options="options" :errors="deviceErrors" :id-prefix="idPrefix" />
        </div>
    </div>
</template>
