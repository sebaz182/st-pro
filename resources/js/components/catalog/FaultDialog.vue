<script setup lang="ts">
import ActiveField from '@/components/catalog/ActiveField.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { CatalogFaultRow, CatalogRef } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, watch } from 'vue';

const GENERAL = 'general';

const props = defineProps<{
    fault: CatalogFaultRow | null;
    types: CatalogRef[];
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ name: string; device_type_id: number | null; sort_order: number | string; is_active: boolean }>({
    name: '',
    device_type_id: null,
    sort_order: 0,
    is_active: true,
});

watch(open, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        form.name = props.fault?.name ?? '';
        form.device_type_id = props.fault?.device_type_id ?? null;
        form.sort_order = props.fault?.sort_order ?? 0;
        form.is_active = props.fault?.is_active ?? true;
    }
});

// Radix Select does not accept empty values: "general" stands for "every type".
const typeValue = computed({
    get: () => (form.device_type_id === null ? GENERAL : String(form.device_type_id)),
    set: (value: string) => {
        form.device_type_id = value === GENERAL ? null : Number(value);
    },
});

const typeLabel = (type: CatalogRef) => (type.is_active ? type.name : `${type.name} ${trans('catalog.ui.faults.inactive_suffix')}`);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.fault) {
        form.put(route('catalog.faults.update', props.fault.id), options);
    } else {
        form.post(route('catalog.faults.store'), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ fault ? $t('catalog.ui.faults.edit_title') : $t('catalog.ui.faults.create_title') }}</DialogTitle>
                <DialogDescription>{{ $t('catalog.ui.faults.description') }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <FormField id="fault-name" :label="$t('catalog.ui.name')" :error="form.errors.name" required>
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="fault-name"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="off"
                            maxlength="100"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField
                    id="fault-type"
                    :label="$t('catalog.ui.faults.type')"
                    :error="form.errors.device_type_id"
                    :help="$t('catalog.ui.faults.general_help')"
                >
                    <Select v-model="typeValue">
                        <SelectTrigger id="fault-type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="GENERAL">{{ $t('catalog.ui.faults.general') }}</SelectItem>
                            <SelectItem v-for="type in types" :key="type.id" :value="String(type.id)">{{ typeLabel(type) }}</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField
                    id="fault-sort"
                    :label="$t('catalog.ui.sort_order')"
                    :error="form.errors.sort_order"
                    :help="$t('catalog.ui.sort_order_help')"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="fault-sort"
                            v-model="form.sort_order"
                            type="number"
                            inputmode="numeric"
                            min="0"
                            max="65535"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <ActiveField id="fault-active" v-model="form.is_active" />

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="form.processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ fault ? $t('catalog.ui.save') : $t('catalog.ui.create_submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
