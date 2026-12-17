<script setup lang="ts">
/**
 * Fields of a device: type -> brand -> model, variant, serial or IMEI, notes.
 * It has no form or buttons, so the device screens and the work order intake
 * (Step 4) can both use it:
 *
 *   <DeviceFields v-model="value" :options="options" :errors="errors" />
 *
 * `value` is a DeviceFormValue edited in place; `options` come from
 * catalog.options (the models of the current brand and type may be included).
 * Brands and models can be added on the fly (catalog.*.quick routes).
 */
import CatalogCombobox from '@/components/devices/CatalogCombobox.vue';
import FormField from '@/components/settings/FormField.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { CatalogRequestError, fetchCatalogOptions, quickCreateBrand, quickCreateModel } from '@/lib/catalog';
import { imeiState } from '@/lib/devices';
import type { CatalogBrand, CatalogModel, CatalogOptions, CatalogType, DeviceFormValue } from '@/types';
import { trans } from 'laravel-vue-i18n';
import { CircleAlert, CircleCheck } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

const NOTES_MAX = 2000;

const props = withDefaults(
    defineProps<{
        options: CatalogOptions;
        errors?: Record<string, string | undefined>;
        /** Prefix of the ids of the controls (several forms on one page). */
        idPrefix?: string;
        autofocus?: boolean;
    }>(),
    { errors: () => ({}), idPrefix: 'device', autofocus: false },
);

const value = defineModel<DeviceFormValue>({ required: true });

const types = ref<CatalogType[]>([...props.options.types]);
const brands = ref<CatalogBrand[]>([...props.options.brands]);
const models = ref<CatalogModel[]>([...(props.options.models ?? [])]);

// Which brand and type pair the loaded models belong to.
const loadedPair = ref<string | null>(
    value.value.device_brand_id && value.value.device_type_id ? `${value.value.device_brand_id}:${value.value.device_type_id}` : null,
);
const loadingModels = ref(false);
const modelsError = ref(false);
const creating = ref<'brand' | 'model' | null>(null);
const quickErrors = ref<{ brand?: string; model?: string }>({});
let requestCounter = 0;

const currentType = computed(() => types.value.find((type) => type.id === value.value.device_type_id) ?? null);
const requiresImei = computed(() => currentType.value?.requires_imei ?? false);
const canPickModel = computed(() => value.value.device_type_id !== null && value.value.device_brand_id !== null);
const modelItems = computed(() =>
    models.value.filter((model) => model.device_brand_id === value.value.device_brand_id && model.device_type_id === value.value.device_type_id),
);

const serialLabel = computed(() => (requiresImei.value ? trans('devices.form.imei_label') : trans('devices.form.serial_label')));
const imei = computed(() => imeiState(value.value.serial_number));
const imeiProblem = computed(() => {
    const keys: Record<string, string> = { checksum: 'imei_checksum', long: 'imei_too_long', letters: 'imei_letters' };

    return keys[imei.value.state] ? trans(`devices.form.${keys[imei.value.state]}`) : null;
});

async function loadModels(): Promise<void> {
    const brand = value.value.device_brand_id;
    const type = value.value.device_type_id;
    const ticket = ++requestCounter;

    modelsError.value = false;

    if (!brand || !type) {
        models.value = [];
        loadedPair.value = null;

        return;
    }

    if (loadedPair.value === `${brand}:${type}`) {
        return;
    }

    loadingModels.value = true;

    try {
        const data = await fetchCatalogOptions({ brand, type });

        if (ticket === requestCounter) {
            models.value = data.models ?? [];
            loadedPair.value = `${brand}:${type}`;
        }
    } catch {
        if (ticket === requestCounter) {
            models.value = [];
            modelsError.value = true;
        }
    } finally {
        if (ticket === requestCounter) {
            loadingModels.value = false;
        }
    }
}

function setType(id: number | null | undefined): void {
    value.value.device_type_id = id ?? null;
    value.value.device_model_id = null;
    quickErrors.value = {};

    if (!types.value.find((type) => type.id === id)?.requires_imei) {
        value.value.imei_unavailable = false;
    }

    loadModels();
}

function setBrand(id: number | null | undefined): void {
    value.value.device_brand_id = id ?? null;
    value.value.device_model_id = null;
    quickErrors.value = {};
    loadModels();
}

function setModel(id: number | null | undefined): void {
    value.value.device_model_id = id ?? null;
}

function setImeiUnavailable(checked: boolean): void {
    value.value.imei_unavailable = checked;

    if (checked) {
        value.value.serial_number = '';
    }
}

function quickErrorMessage(error: unknown): string {
    if (error instanceof CatalogRequestError) {
        if (error.status === 403) {
            return trans('ui.errors.forbidden');
        }

        if (error.status === 429) {
            return trans('ui.errors.throttled');
        }

        if (error.detail) {
            return error.detail;
        }
    }

    return trans('devices.form.quick_error');
}

async function createBrand(name: string): Promise<void> {
    creating.value = 'brand';
    quickErrors.value = {};

    try {
        const { brand, created } = await quickCreateBrand(name);

        if (!brands.value.some((item) => item.id === brand.id)) {
            brands.value = [...brands.value, brand].sort((a, b) => a.name.localeCompare(b.name, 'es'));
        }

        toast.success(trans(created ? 'devices.form.quick_brand_created' : 'devices.form.quick_existing', { name: brand.name }));
        setBrand(brand.id);
    } catch (error) {
        quickErrors.value = { brand: quickErrorMessage(error) };
    } finally {
        creating.value = null;
    }
}

async function createModel(name: string): Promise<void> {
    const brand = value.value.device_brand_id;
    const type = value.value.device_type_id;

    if (!brand || !type) {
        return;
    }

    creating.value = 'model';
    quickErrors.value = {};

    try {
        const { model, created } = await quickCreateModel(brand, type, name);

        if (!models.value.some((item) => item.id === model.id)) {
            models.value = [...models.value, model].sort((a, b) => a.name.localeCompare(b.name, 'es'));
        }

        toast.success(trans(created ? 'devices.form.quick_model_created' : 'devices.form.quick_existing', { name: model.name }));
        setModel(model.id);
    } catch (error) {
        quickErrors.value = { model: quickErrorMessage(error) };
    } finally {
        creating.value = null;
    }
}

const id = (name: string): string => `${props.idPrefix}-${name}`;

const modelHelp = computed(() => {
    if (loadingModels.value) {
        return trans('devices.form.loading_models');
    }

    if (modelsError.value) {
        return trans('devices.form.models_error');
    }

    return canPickModel.value ? trans('devices.form.model_help') : trans('devices.form.model_need_brand');
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <FormField :id="id('type')" :label="$t('devices.form.type')" :error="errors.device_type_id" required>
            <template #default="{ describedBy, invalid }">
                <CatalogCombobox
                    :id="id('type')"
                    :model-value="value.device_type_id"
                    :items="types"
                    :placeholder="$t('devices.form.placeholder_type')"
                    :search-placeholder="$t('devices.form.search_type')"
                    :empty-text="$t('devices.form.no_results')"
                    :invalid="invalid"
                    :described-by="describedBy"
                    @update:model-value="setType"
                />
            </template>
        </FormField>

        <FormField :id="id('brand')" :label="$t('devices.form.brand')" :error="errors.device_brand_id ?? quickErrors.brand" required>
            <template #default="{ describedBy, invalid }">
                <CatalogCombobox
                    :id="id('brand')"
                    :model-value="value.device_brand_id"
                    :items="brands"
                    :placeholder="$t('devices.form.placeholder_brand')"
                    :search-placeholder="$t('devices.form.search_brand')"
                    :empty-text="$t('devices.form.no_results')"
                    :create-label="(text) => $t('devices.form.add_option', { text })"
                    creatable
                    :creating="creating === 'brand'"
                    :invalid="invalid"
                    :described-by="describedBy"
                    @update:model-value="setBrand"
                    @create="createBrand"
                />
            </template>
        </FormField>

        <FormField
            :id="id('model')"
            :label="$t('devices.form.model')"
            :error="errors.device_model_id ?? quickErrors.model"
            :help="modelHelp"
            class="sm:col-span-2"
        >
            <template #default="{ describedBy, invalid }">
                <CatalogCombobox
                    :id="id('model')"
                    :model-value="value.device_model_id"
                    :items="modelItems"
                    :placeholder="$t('devices.form.placeholder_model')"
                    :search-placeholder="$t('devices.form.search_model')"
                    :empty-text="$t('devices.form.no_results')"
                    :create-label="(text) => $t('devices.form.add_option', { text })"
                    clearable
                    creatable
                    :creating="creating === 'model'"
                    :disabled="!canPickModel || loadingModels"
                    :invalid="invalid"
                    :described-by="describedBy"
                    @update:model-value="setModel"
                    @create="createModel"
                />
            </template>
        </FormField>

        <FormField :id="id('variant')" :label="$t('devices.form.variant')" :error="errors.variant" :help="$t('devices.form.variant_help')">
            <template #default="{ describedBy, invalid }">
                <Input
                    :id="id('variant')"
                    v-model="value.variant"
                    type="text"
                    autocomplete="off"
                    maxlength="150"
                    :placeholder="$t('devices.form.variant_placeholder')"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                />
            </template>
        </FormField>

        <div class="grid content-start gap-1.5">
            <Label :for="id('serial')">
                {{ serialLabel }}
                <span v-if="requiresImei && !value.imei_unavailable" class="text-destructive" aria-hidden="true"> *</span>
            </Label>
            <Input
                :id="id('serial')"
                v-model="value.serial_number"
                type="text"
                :inputmode="requiresImei ? 'numeric' : 'text'"
                autocomplete="off"
                :maxlength="requiresImei ? 24 : 60"
                :disabled="requiresImei && value.imei_unavailable"
                :aria-invalid="errors.serial_number ? 'true' : undefined"
                :aria-describedby="
                    [`${id('serial')}-help`, errors.serial_number ? `${id('serial')}-error` : null, requiresImei ? `${id('serial')}-status` : null]
                        .filter(Boolean)
                        .join(' ')
                "
            />
            <p :id="`${id('serial')}-help`" class="text-xs text-muted-foreground">
                {{ requiresImei ? $t('devices.form.imei_help') : $t('devices.form.serial_help') }}
            </p>
            <p v-if="errors.serial_number" :id="`${id('serial')}-error`" class="text-sm text-red-600 dark:text-red-500">{{ errors.serial_number }}</p>

            <!-- Visual check of the IMEI while typing (the server validates again). -->
            <p
                v-if="requiresImei"
                :id="`${id('serial')}-status`"
                class="flex items-center gap-1.5 text-xs"
                :class="imei.state === 'valid' ? 'text-emerald-700 dark:text-emerald-400' : 'text-muted-foreground'"
                aria-live="polite"
            >
                <template v-if="value.imei_unavailable" />
                <template v-else-if="imei.state === 'valid'">
                    <CircleCheck class="size-4" aria-hidden="true" />
                    {{ $t('devices.form.imei_valid') }}
                </template>
                <template v-else-if="imeiProblem">
                    <CircleAlert class="size-4 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                    {{ imeiProblem }}
                </template>
                <template v-else-if="imei.state === 'short'">{{ $t('devices.form.imei_digits', { count: String(imei.count) }) }}</template>
            </p>

            <div v-if="requiresImei" class="mt-1 flex items-start gap-3 rounded-md border p-3">
                <Checkbox
                    :id="id('imei-unavailable')"
                    class="mt-0.5"
                    :checked="value.imei_unavailable"
                    :aria-describedby="`${id('imei-unavailable')}-help`"
                    @update:checked="(checked) => setImeiUnavailable(checked === true)"
                />
                <div class="grid gap-0.5">
                    <Label :for="id('imei-unavailable')" class="cursor-pointer">{{ $t('devices.form.imei_unavailable') }}</Label>
                    <p :id="`${id('imei-unavailable')}-help`" class="text-xs text-muted-foreground">{{ $t('devices.form.imei_unavailable_help') }}</p>
                </div>
            </div>
        </div>

        <FormField
            :id="id('notes')"
            :label="$t('devices.form.notes')"
            :error="errors.notes"
            :help="$t('devices.form.notes_help')"
            class="sm:col-span-2"
        >
            <template #default="{ describedBy, invalid }">
                <Textarea
                    :id="id('notes')"
                    v-model="value.notes"
                    rows="3"
                    :maxlength="NOTES_MAX"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="`${describedBy ?? ''} ${id('notes')}-counter`.trim()"
                />
                <p :id="`${id('notes')}-counter`" class="text-right text-xs text-muted-foreground">
                    {{ $t('devices.form.notes_counter', { count: String(value.notes.length), max: String(NOTES_MAX) }) }}
                </p>
            </template>
        </FormField>
    </div>
</template>
