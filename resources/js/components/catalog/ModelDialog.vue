<script setup lang="ts">
import ActiveField from '@/components/catalog/ActiveField.vue';
import CatalogCombobox from '@/components/devices/CatalogCombobox.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { CatalogModelRow, CatalogRef } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, watch } from 'vue';

const props = defineProps<{
    model: CatalogModelRow | null;
    brands: CatalogRef[];
    types: CatalogRef[];
    /** Pre-selected when creating (the filters of the list). */
    defaultBrand?: number | null;
    defaultType?: number | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ device_brand_id: number | null; device_type_id: number | null; name: string; is_active: boolean }>({
    device_brand_id: null,
    device_type_id: null,
    name: '',
    is_active: true,
});

watch(open, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        form.device_brand_id = props.model?.device_brand_id ?? props.defaultBrand ?? null;
        form.device_type_id = props.model?.device_type_id ?? props.defaultType ?? null;
        form.name = props.model?.name ?? '';
        form.is_active = props.model?.is_active ?? true;
    }
});

const suffix = trans('catalog.ui.models.inactive_suffix');
// Inactive brands and types stay in the list only to show the current value of a model being edited.
const brandItems = computed(() =>
    props.brands
        .filter((brand) => brand.is_active || brand.id === props.model?.device_brand_id)
        .map((brand) => ({ id: brand.id, name: brand.is_active ? brand.name : `${brand.name} ${suffix}` })),
);
const typeItems = computed(() => props.types.filter((type) => type.is_active || type.id === props.model?.device_type_id));

const typeValue = computed({
    get: () => (form.device_type_id === null ? '' : String(form.device_type_id)),
    set: (value: string) => {
        form.device_type_id = Number(value);
    },
});

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.model) {
        form.put(route('catalog.models.update', props.model.id), options);
    } else {
        form.post(route('catalog.models.store'), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ model ? $t('catalog.ui.models.edit_title') : $t('catalog.ui.models.create_title') }}</DialogTitle>
                <DialogDescription>{{ $t('catalog.ui.models.description') }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <FormField id="model-brand" :label="$t('catalog.ui.models.brand')" :error="form.errors.device_brand_id" required>
                    <template #default="{ describedBy, invalid }">
                        <CatalogCombobox
                            id="model-brand"
                            v-model="form.device_brand_id"
                            :items="brandItems"
                            :placeholder="$t('catalog.ui.models.choose_brand')"
                            :search-placeholder="$t('devices.form.search_brand')"
                            :empty-text="$t('devices.form.no_results')"
                            :invalid="invalid"
                            :described-by="describedBy"
                        />
                    </template>
                </FormField>

                <FormField id="model-type" :label="$t('catalog.ui.models.type')" :error="form.errors.device_type_id" required>
                    <Select v-model="typeValue">
                        <SelectTrigger id="model-type" :aria-invalid="form.errors.device_type_id ? 'true' : undefined">
                            <SelectValue :placeholder="$t('catalog.ui.models.choose_type')" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="type in typeItems" :key="type.id" :value="String(type.id)">{{
                                type.is_active ? type.name : `${type.name} ${suffix}`
                            }}</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField id="model-name" :label="$t('catalog.ui.name')" :error="form.errors.name" required>
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="model-name"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="off"
                            maxlength="150"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <ActiveField id="model-active" v-model="form.is_active" />

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="form.processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ model ? $t('catalog.ui.save') : $t('catalog.ui.create_submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
