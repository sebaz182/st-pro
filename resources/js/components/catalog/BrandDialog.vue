<script setup lang="ts">
import ActiveField from '@/components/catalog/ActiveField.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { CatalogBrandRow } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { watch } from 'vue';

const props = defineProps<{
    /** The brand being edited; null to create one. */
    brand: CatalogBrandRow | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ name: string; is_active: boolean }>({ name: '', is_active: true });

watch(open, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        form.name = props.brand?.name ?? '';
        form.is_active = props.brand?.is_active ?? true;
    }
});

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.brand) {
        form.put(route('catalog.brands.update', props.brand.id), options);
    } else {
        form.post(route('catalog.brands.store'), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ brand ? $t('catalog.ui.brands.edit_title') : $t('catalog.ui.brands.create_title') }}</DialogTitle>
                <DialogDescription>{{ $t('catalog.ui.brands.description') }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <FormField id="brand-name" :label="$t('catalog.ui.name')" :error="form.errors.name" required>
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="brand-name"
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

                <ActiveField id="brand-active" v-model="form.is_active" />

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="form.processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ brand ? $t('catalog.ui.save') : $t('catalog.ui.create_submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
