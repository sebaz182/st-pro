<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import BrandColorField from '@/components/settings/BrandColorField.vue';
import BusinessDetails from '@/components/settings/BusinessDetails.vue';
import BusinessLogoField from '@/components/settings/BusinessLogoField.vue';
import FormField from '@/components/settings/FormField.vue';
import ThemePreviewCard from '@/components/settings/ThemePreviewCard.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    THEME_COLOR_KEYS,
    type BreadcrumbItem,
    type BusinessDetailBlock,
    type BusinessFormData,
    type BusinessOptions,
    type BusinessProfileData,
    type CompanyTheme,
    type ThemeBase,
    type ThemePreviewData,
    type ThemePreviewResponse,
    type ThemeVariables,
    type UserTheme,
} from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Info, LoaderCircle, RotateCcw, Save, TriangleAlert } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    business: BusinessProfileData;
    default_theme: UserTheme | null;
    effective_default_theme: UserTheme;
    theme_preview: ThemePreviewData;
    details: { blocks: BusinessDetailBlock[]; footer: string | null };
    options: BusinessOptions;
    can: { update: boolean };
}>();

const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [{ title: trans('ui.nav.business'), href: route('business.edit') }];

// Radix Select cannot hold an empty value: "none" stands for "not specified" / "automatic".
const NONE = 'none';

type TextKey =
    | 'name'
    | 'legal_name'
    | 'tax_id'
    | 'street'
    | 'city'
    | 'postal_code'
    | 'phone'
    | 'whatsapp'
    | 'email'
    | 'website'
    | 'currency_code'
    | 'currency_symbol';

interface TextField {
    key: TextKey;
    type?: string;
    autocomplete?: string;
    inputmode?: 'text' | 'numeric' | 'tel' | 'email' | 'url';
    placeholder?: string;
    maxlength?: number;
    required?: boolean;
}

const identityFields: TextField[] = [
    { key: 'name', required: true, autocomplete: 'organization', maxlength: 120 },
    { key: 'legal_name', maxlength: 150 },
];
const fiscalFields: TextField[] = [{ key: 'tax_id', inputmode: 'numeric', placeholder: '20-12345678-3', maxlength: 13 }];
const addressFields: TextField[] = [
    { key: 'street', autocomplete: 'street-address', maxlength: 150 },
    { key: 'city', autocomplete: 'address-level2', maxlength: 100 },
    { key: 'postal_code', autocomplete: 'postal-code', placeholder: '1425', maxlength: 8 },
];
const contactFields: TextField[] = [
    { key: 'phone', type: 'tel', inputmode: 'tel', autocomplete: 'tel', maxlength: 30 },
    { key: 'whatsapp', type: 'tel', inputmode: 'tel', placeholder: '+54 9 11 1234-5678', maxlength: 20 },
    { key: 'email', type: 'email', inputmode: 'email', autocomplete: 'email', maxlength: 255 },
    { key: 'website', inputmode: 'url', placeholder: 'https://', maxlength: 255 },
];
const regionalFields: TextField[] = [
    { key: 'currency_code', placeholder: 'ARS', maxlength: 3 },
    { key: 'currency_symbol', placeholder: '$', maxlength: 5 },
];

function initialForm(): BusinessFormData {
    const b = props.business;

    return {
        name: b.name,
        legal_name: b.legal_name ?? '',
        tax_id: b.tax_id ?? '',
        tax_condition: b.tax_condition ?? '',
        street: b.street ?? '',
        city: b.city ?? '',
        province: b.province ?? '',
        postal_code: b.postal_code ?? '',
        phone: b.phone ?? '',
        whatsapp: b.whatsapp ?? '',
        email: b.email ?? '',
        website: b.website ?? '',
        social_media: Object.fromEntries(props.options.social_networks.map((network) => [network.value, b.social_media?.[network.value] ?? ''])),
        opening_hours_text: b.opening_hours_text ?? '',
        document_footer: b.document_footer ?? '',
        brand_color: b.brand_color ?? '',
        theme_enabled: b.theme_enabled,
        theme: { ...b.theme },
        default_theme: props.default_theme ?? '',
        timezone: b.timezone,
        currency_code: b.currency_code,
        currency_symbol: b.currency_symbol,
    };
}

const form = useForm<BusinessFormData>(initialForm());

const readOnly = computed(() => !props.can.update);

/** Error of a field, including nested ones ("social_media.instagram"). */
function err(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function optionModel(key: 'province' | 'tax_condition' | 'default_theme') {
    return computed({
        get: () => form[key] || NONE,
        set: (value: string) => {
            form[key] = value === NONE ? '' : value;
        },
    });
}

const province = optionModel('province');
const taxCondition = optionModel('tax_condition');
const defaultTheme = optionModel('default_theme');

const themeLabel = (theme: UserTheme) => props.options.user_themes.find((option) => option.value === theme)?.label ?? theme;

// The company theme cannot be the default of the users while it is off.
watch(
    () => form.theme_enabled,
    (enabled) => {
        if (!enabled && form.default_theme === 'brand') {
            form.default_theme = '';
        }
    },
);

const baseModel = computed({
    get: () => form.theme.base,
    set: (value: string) => {
        form.theme.base = value as ThemeBase;
    },
});

function applyPalette(theme: CompanyTheme): void {
    form.theme = { ...theme };
}

/** Appearance goes back to what is saved (data and regional options are not touched). */
function resetAppearance(): void {
    const saved = initialForm();

    form.brand_color = saved.brand_color;
    form.theme_enabled = saved.theme_enabled;
    form.theme = saved.theme;
    form.default_theme = saved.default_theme;
    form.clearErrors('brand_color', 'theme_enabled', 'theme', 'default_theme');
}

function submit(): void {
    if (!props.can.update || form.processing) {
        return;
    }

    form.put(route('business.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults(initialForm());
            form.reset();
        },
    });
}

function discard(): void {
    form.reset();
    form.clearErrors();
}

// Live preview ---------------------------------------------------------------

const HEX = /^#[0-9a-f]{6}$/i;

const previewBrand = ref<{ light: ThemeVariables | null; dark: ThemeVariables | null }>({
    light: page.props.brand?.light ?? null,
    dark: page.props.brand?.dark ?? null,
});
const previewTheme = ref<ThemePreviewData>(props.theme_preview);
const previewLoading = ref(false);
const previewFailed = ref(false);

let previewTimer: ReturnType<typeof setTimeout> | undefined;
let previewRun = 0;

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function loadPreview(): Promise<void> {
    const run = ++previewRun;
    previewLoading.value = true;

    // Only complete colors travel: the server completes the rest with the neutral ones.
    const theme: Record<string, string> = { base: form.theme.base };

    for (const key of THEME_COLOR_KEYS) {
        if (HEX.test(form.theme[key])) {
            theme[key] = form.theme[key];
        }
    }

    try {
        const response = await fetch(route('business.theme-preview'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ brand_color: HEX.test(form.brand_color) ? form.brand_color : null, theme }),
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const data = (await response.json()) as ThemePreviewResponse;

        // An older answer must not overwrite a newer one.
        if (run === previewRun) {
            previewBrand.value = { light: data.brand?.light ?? null, dark: data.brand?.dark ?? null };
            previewTheme.value = data.theme;
            previewFailed.value = false;
        }
    } catch {
        if (run === previewRun) {
            previewFailed.value = true;
        }
    } finally {
        if (run === previewRun) {
            previewLoading.value = false;
        }
    }
}

watch(
    () => [form.brand_color, form.theme],
    () => {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(loadPreview, 300);
    },
    { deep: true },
);

const warnings = computed(() => (form.theme_enabled ? previewTheme.value.warnings : []));

const previewName = computed(() => form.name.trim() || trans('business.default_name'));
const previewModes = computed(() => props.options.user_themes.map((option) => option.value));
const companyVariables = computed(() => (form.theme_enabled ? previewTheme.value.variables : null));

// Unsaved changes ---------------------------------------------------------------

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (form.isDirty) {
        event.preventDefault();
    }
}

let removeVisitGuard: (() => void) | undefined;

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);

    // Only navigation away (GET) is asked about: saving and the logo are not.
    removeVisitGuard = router.on('before', (event) => {
        if (event.detail.visit.method === 'get' && form.isDirty && !window.confirm(trans('settings.business.leave_confirm'))) {
            event.preventDefault();
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    removeVisitGuard?.();
    clearTimeout(previewTimer);
});

const hasDetails = computed(() => props.details.blocks.length > 0 || !!props.details.footer);
</script>

<template>
    <Head :title="$t('settings.business.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6" novalidate @submit.prevent="submit">
            <PageHeader :title="$t('settings.business.title')" :description="$t('settings.business.description')" />

            <Alert v-if="!business.is_configured" variant="warning">
                <Info aria-hidden="true" />
                <AlertDescription>{{ $t('settings.business.not_configured') }}</AlertDescription>
            </Alert>
            <Alert v-if="readOnly">
                <Info aria-hidden="true" />
                <AlertDescription>{{ $t('settings.business.read_only') }}</AlertDescription>
            </Alert>

            <fieldset :disabled="readOnly" class="contents">
                <!-- 1. Data -->
                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('settings.business.sections.data') }}</CardTitle>
                        <CardDescription>{{ $t('settings.business.sections.data_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-8">
                        <section class="grid gap-4" :aria-labelledby="'group-identity'">
                            <h4 id="group-identity" class="text-sm font-semibold">{{ $t('settings.business.groups.identity') }}</h4>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    v-for="field in identityFields"
                                    :id="`business-${field.key}`"
                                    :key="field.key"
                                    :label="$t(`settings.business.fields.${field.key}`)"
                                    :error="err(field.key)"
                                    :required="field.required"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            :id="`business-${field.key}`"
                                            v-model="form[field.key]"
                                            :type="field.type ?? 'text'"
                                            :autocomplete="field.autocomplete ?? 'off'"
                                            :maxlength="field.maxlength"
                                            :required="field.required"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                            </div>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-fiscal">
                            <h4 id="group-fiscal" class="text-sm font-semibold">{{ $t('settings.business.groups.fiscal') }}</h4>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    v-for="field in fiscalFields"
                                    :id="`business-${field.key}`"
                                    :key="field.key"
                                    :label="$t(`settings.business.fields.${field.key}`)"
                                    :error="err(field.key)"
                                    :help="$t('settings.business.help.tax_id')"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            :id="`business-${field.key}`"
                                            v-model="form[field.key]"
                                            :inputmode="field.inputmode"
                                            :placeholder="field.placeholder"
                                            :maxlength="field.maxlength"
                                            autocomplete="off"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                                <FormField
                                    id="business-tax_condition"
                                    :label="$t('settings.business.fields.tax_condition')"
                                    :error="err('tax_condition')"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Select v-model="taxCondition">
                                            <SelectTrigger
                                                id="business-tax_condition"
                                                :aria-invalid="invalid || undefined"
                                                :aria-describedby="describedBy"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem :value="NONE">{{ $t('settings.business.not_specified') }}</SelectItem>
                                                <SelectItem v-for="option in options.tax_conditions" :key="option.value" :value="option.value">
                                                    {{ option.label }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </template>
                                </FormField>
                            </div>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-address">
                            <h4 id="group-address" class="text-sm font-semibold">{{ $t('settings.business.groups.address') }}</h4>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    id="business-street"
                                    :label="$t('settings.business.fields.street')"
                                    :error="err('street')"
                                    class="sm:col-span-2"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            id="business-street"
                                            v-model="form.street"
                                            autocomplete="street-address"
                                            maxlength="150"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                                <FormField
                                    v-for="field in addressFields.slice(1)"
                                    :id="`business-${field.key}`"
                                    :key="field.key"
                                    :label="$t(`settings.business.fields.${field.key}`)"
                                    :error="err(field.key)"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            :id="`business-${field.key}`"
                                            v-model="form[field.key]"
                                            :autocomplete="field.autocomplete"
                                            :placeholder="field.placeholder"
                                            :maxlength="field.maxlength"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                                <FormField id="business-province" :label="$t('settings.business.fields.province')" :error="err('province')">
                                    <template #default="{ describedBy, invalid }">
                                        <Select v-model="province">
                                            <SelectTrigger
                                                id="business-province"
                                                :aria-invalid="invalid || undefined"
                                                :aria-describedby="describedBy"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem :value="NONE">{{ $t('settings.business.not_specified') }}</SelectItem>
                                                <SelectItem v-for="option in options.provinces" :key="option.value" :value="option.value">
                                                    {{ option.label }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </template>
                                </FormField>
                            </div>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-contact">
                            <h4 id="group-contact" class="text-sm font-semibold">{{ $t('settings.business.groups.contact') }}</h4>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    v-for="field in contactFields"
                                    :id="`business-${field.key}`"
                                    :key="field.key"
                                    :label="$t(`settings.business.fields.${field.key}`)"
                                    :error="err(field.key)"
                                    :help="field.key === 'whatsapp' ? $t('settings.business.help.whatsapp') : undefined"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            :id="`business-${field.key}`"
                                            v-model="form[field.key]"
                                            :type="field.type ?? 'text'"
                                            :inputmode="field.inputmode"
                                            :autocomplete="field.autocomplete ?? 'off'"
                                            :placeholder="field.placeholder"
                                            :maxlength="field.maxlength"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                                <FormField
                                    id="business-opening_hours_text"
                                    :label="$t('settings.business.fields.opening_hours_text')"
                                    :error="err('opening_hours_text')"
                                    :help="$t('settings.business.help.opening_hours_text')"
                                    class="sm:col-span-2"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Textarea
                                            id="business-opening_hours_text"
                                            v-model="form.opening_hours_text"
                                            rows="2"
                                            maxlength="500"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                            </div>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-social">
                            <div>
                                <h4 id="group-social" class="text-sm font-semibold">{{ $t('settings.business.groups.social') }}</h4>
                                <p class="text-xs text-muted-foreground">{{ $t('settings.business.help.social') }}</p>
                            </div>
                            <p v-if="err('social_media')" class="text-sm text-red-600 dark:text-red-500" role="alert">{{ err('social_media') }}</p>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    v-for="network in options.social_networks"
                                    :id="`business-social-${network.value}`"
                                    :key="network.value"
                                    :label="network.label"
                                    :error="err(`social_media.${network.value}`)"
                                >
                                    <template #default="{ describedBy, invalid }">
                                        <Input
                                            :id="`business-social-${network.value}`"
                                            v-model="form.social_media[network.value]"
                                            autocomplete="off"
                                            maxlength="150"
                                            :placeholder="$t('settings.business.social_placeholder')"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        />
                                    </template>
                                </FormField>
                            </div>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-footer">
                            <h4 id="group-footer" class="text-sm font-semibold">{{ $t('settings.business.groups.footer') }}</h4>
                            <FormField
                                id="business-document_footer"
                                :label="$t('settings.business.fields.document_footer')"
                                :error="err('document_footer')"
                                :help="$t('settings.business.help.document_footer')"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Textarea
                                        id="business-document_footer"
                                        v-model="form.document_footer"
                                        rows="3"
                                        maxlength="2000"
                                        :aria-invalid="invalid || undefined"
                                        :aria-describedby="describedBy"
                                    />
                                </template>
                            </FormField>
                        </section>
                    </CardContent>
                </Card>
            </fieldset>

            <!-- 2. Logo (saved as soon as it is chosen, with its own routes) -->
            <Card>
                <CardHeader>
                    <CardTitle as="h2">{{ $t('settings.business.sections.logo') }}</CardTitle>
                    <CardDescription>{{ $t('settings.business.sections.logo_description') }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <BusinessLogoField id="business-logo" :current-url="business.logo_url" :disabled="readOnly" />
                </CardContent>
            </Card>

            <fieldset :disabled="readOnly" class="contents">
                <!-- 3. Appearance -->
                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('settings.business.sections.appearance') }}</CardTitle>
                        <CardDescription>{{ $t('settings.business.sections.appearance_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-8">
                        <section class="grid gap-3" aria-labelledby="group-brand-color">
                            <div>
                                <h4 id="group-brand-color" class="text-sm font-semibold">{{ $t('settings.business.groups.brand_color') }}</h4>
                                <p id="brand-color-help" class="text-xs text-muted-foreground">{{ $t('settings.business.help.brand_color') }}</p>
                            </div>
                            <BrandColorField
                                id="business-brand_color"
                                v-model="form.brand_color"
                                :label="$t('settings.business.groups.brand_color')"
                                :suggestions="options.brand_colors"
                                :invalid="!!err('brand_color')"
                                described-by="brand-color-help business-brand_color-error"
                                clearable
                            />
                            <p v-if="err('brand_color')" id="business-brand_color-error" class="text-sm text-red-600 dark:text-red-500">
                                {{ err('brand_color') }}
                            </p>
                        </section>

                        <section class="grid gap-4" aria-labelledby="group-company-theme">
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-0.5">
                                    <Label for="business-theme_enabled" id="group-company-theme" class="text-sm font-semibold">{{
                                        $t('settings.business.groups.company_theme')
                                    }}</Label>
                                    <p id="company-theme-help" class="text-xs text-muted-foreground">
                                        {{ $t('settings.business.help.company_theme') }}
                                    </p>
                                </div>
                                <Switch
                                    id="business-theme_enabled"
                                    :checked="form.theme_enabled"
                                    aria-describedby="company-theme-help"
                                    @update:checked="(value: boolean) => (form.theme_enabled = value)"
                                />
                            </div>
                            <p v-if="err('theme') || err('theme_enabled')" class="text-sm text-red-600 dark:text-red-500" role="alert">
                                {{ err('theme') ?? err('theme_enabled') }}
                            </p>

                            <div v-if="form.theme_enabled" class="grid gap-6 rounded-lg border bg-muted/30 p-4">
                                <div class="grid gap-2">
                                    <span class="text-sm font-medium">{{ $t('settings.business.palettes.title') }}</span>
                                    <p class="text-xs text-muted-foreground">{{ $t('settings.business.palettes.help') }}</p>
                                    <div class="flex flex-wrap gap-2">
                                        <Button
                                            v-for="palette in options.palettes"
                                            :key="palette.key"
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            @click="applyPalette(palette.theme)"
                                        >
                                            <span class="flex" aria-hidden="true">
                                                <span
                                                    v-for="key in ['primary', 'background', 'sidebar'] as const"
                                                    :key="key"
                                                    class="-ml-1 size-4 rounded-full border first:ml-0"
                                                    :style="{ backgroundColor: palette.theme[key] }"
                                                />
                                            </span>
                                            {{ palette.label }}
                                        </Button>
                                    </div>
                                </div>

                                <fieldset class="grid gap-2">
                                    <legend class="text-sm font-medium">{{ $t('settings.business.theme.base') }}</legend>
                                    <p class="text-xs text-muted-foreground">{{ $t('settings.business.theme.base_help') }}</p>
                                    <RadioGroup v-model="baseModel" class="flex flex-wrap gap-4">
                                        <div v-for="base in ['light', 'dark'] as const" :key="base" class="flex items-center gap-2">
                                            <RadioGroupItem :id="`business-theme-base-${base}`" :value="base" />
                                            <Label :for="`business-theme-base-${base}`">{{ $t(`settings.business.theme.base_${base}`) }}</Label>
                                        </div>
                                    </RadioGroup>
                                    <p v-if="err('theme.base')" class="text-sm text-red-600 dark:text-red-500">{{ err('theme.base') }}</p>
                                </fieldset>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        v-for="key in THEME_COLOR_KEYS"
                                        :id="`business-theme-${key}`"
                                        :key="key"
                                        :label="$t(`business.theme_colors.${key}`)"
                                        :help="$t(`settings.business.theme.help_${key}`)"
                                        :error="err(`theme.${key}`)"
                                    >
                                        <template #default="{ describedBy, invalid }">
                                            <BrandColorField
                                                :id="`business-theme-${key}`"
                                                v-model="form.theme[key]"
                                                :label="$t(`business.theme_colors.${key}`)"
                                                :invalid="invalid"
                                                :described-by="describedBy"
                                            />
                                        </template>
                                    </FormField>
                                </div>

                                <p class="text-xs text-muted-foreground">{{ $t('settings.business.theme.automatic') }}</p>
                            </div>

                            <div v-if="warnings.length" class="grid gap-2" role="status" aria-live="polite">
                                <Alert v-for="warning in warnings" :key="`${warning.code}-${warning.color}`" variant="warning">
                                    <TriangleAlert aria-hidden="true" />
                                    <AlertDescription>{{ warning.message }}</AlertDescription>
                                </Alert>
                                <p class="text-xs text-muted-foreground">{{ $t('settings.business.theme.warnings_note') }}</p>
                            </div>
                        </section>

                        <section class="grid gap-3" aria-labelledby="group-default-theme">
                            <h4 id="group-default-theme" class="text-sm font-semibold">{{ $t('settings.business.groups.default_theme') }}</h4>
                            <FormField
                                id="business-default_theme"
                                :label="$t('settings.business.fields.default_theme')"
                                :error="err('default_theme')"
                                :help="$t('settings.business.help.default_theme', { theme: themeLabel(effective_default_theme) })"
                                class="max-w-sm"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <Select v-model="defaultTheme">
                                        <SelectTrigger
                                            id="business-default_theme"
                                            :aria-invalid="invalid || undefined"
                                            :aria-describedby="describedBy"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="NONE">{{ $t('settings.business.default_theme_auto') }}</SelectItem>
                                            <SelectItem
                                                v-for="option in options.user_themes"
                                                :key="option.value"
                                                :value="option.value"
                                                :disabled="option.value === 'brand' && !form.theme_enabled"
                                            >
                                                {{ option.label }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </template>
                            </FormField>
                        </section>

                        <section class="grid gap-3" aria-labelledby="group-preview">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h4 id="group-preview" class="text-sm font-semibold">{{ $t('settings.business.groups.preview') }}</h4>
                                    <p class="text-xs text-muted-foreground">{{ $t('settings.business.help.preview') }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span v-if="previewLoading" class="flex items-center gap-1 text-xs text-muted-foreground" role="status">
                                        <LoaderCircle class="size-3 animate-spin" aria-hidden="true" />
                                        {{ $t('settings.business.preview_updating') }}
                                    </span>
                                    <Button type="button" variant="outline" size="sm" @click="resetAppearance">
                                        <RotateCcw aria-hidden="true" />
                                        {{ $t('settings.business.reset') }}
                                    </Button>
                                </div>
                            </div>
                            <p v-if="previewFailed" class="text-xs text-amber-700 dark:text-amber-400" role="status">
                                {{ $t('settings.business.preview_failed') }}
                            </p>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <figure v-for="mode in previewModes" :key="mode" class="grid gap-1.5">
                                    <div aria-hidden="true">
                                        <ThemePreviewCard
                                            :mode="mode"
                                            :brand-light="previewBrand.light"
                                            :brand-dark="previewBrand.dark"
                                            :company="companyVariables"
                                            :company-base="form.theme.base"
                                            :name="previewName"
                                            :logo-url="business.logo_url"
                                        />
                                    </div>
                                    <figcaption class="text-sm font-medium">{{ themeLabel(mode) }}</figcaption>
                                </figure>
                            </div>
                        </section>
                    </CardContent>
                </Card>

                <!-- 4. Regional -->
                <Card>
                    <CardHeader>
                        <CardTitle as="h2">{{ $t('settings.business.sections.regional') }}</CardTitle>
                        <CardDescription>{{ $t('settings.business.sections.regional_description') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="business-timezone"
                            :label="$t('settings.business.fields.timezone')"
                            :error="err('timezone')"
                            class="sm:col-span-2"
                            required
                        >
                            <template #default="{ describedBy, invalid }">
                                <Select v-model="form.timezone">
                                    <SelectTrigger id="business-timezone" :aria-invalid="invalid || undefined" :aria-describedby="describedBy">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="zone in options.timezones" :key="zone" :value="zone">{{ zone }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </template>
                        </FormField>
                        <FormField
                            v-for="field in regionalFields"
                            :id="`business-${field.key}`"
                            :key="field.key"
                            :label="$t(`settings.business.fields.${field.key}`)"
                            :error="err(field.key)"
                            required
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    :id="`business-${field.key}`"
                                    v-model="form[field.key]"
                                    autocomplete="off"
                                    :placeholder="field.placeholder"
                                    :maxlength="field.maxlength"
                                    :aria-invalid="invalid || undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>
                    </CardContent>
                </Card>
            </fieldset>

            <!-- Printable data -->
            <Card v-if="hasDetails">
                <CardHeader>
                    <CardTitle as="h2">{{ $t('settings.business.sections.details') }}</CardTitle>
                    <CardDescription>{{ $t('settings.business.sections.details_description') }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <BusinessDetails :blocks="details.blocks" />
                    <p v-if="details.footer" class="whitespace-pre-line border-t pt-3 text-sm text-muted-foreground">{{ details.footer }}</p>
                </CardContent>
            </Card>

            <!-- One save button for the whole form -->
            <div
                v-if="!readOnly"
                class="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-end gap-3 border-t bg-background/95 px-4 py-3 backdrop-blur md:-mx-6 md:px-6"
            >
                <p v-if="form.isDirty" class="mr-auto text-sm text-muted-foreground" role="status">{{ $t('settings.business.unsaved') }}</p>
                <Button v-if="form.isDirty" type="button" variant="ghost" :disabled="form.processing" @click="discard">
                    {{ $t('settings.business.discard') }}
                </Button>
                <Button type="submit" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                    <Save v-else aria-hidden="true" />
                    {{ form.processing ? $t('ui.common.saving') : $t('ui.common.save') }}
                </Button>
            </div>
        </form>
    </AppLayout>
</template>
