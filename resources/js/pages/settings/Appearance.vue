<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import ThemePreviewCard from '@/components/settings/ThemePreviewCard.vue';
import { Badge } from '@/components/ui/badge';
import { useAppearance } from '@/composables/useAppearance';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem, ThemeChoice, UserTheme } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    /** Effective theme of the user. */
    theme: UserTheme;
    /** Theme the user chose, or null when they still use the default. */
    chosen: UserTheme | null;
    themes: ThemeChoice[];
}>();

const page = usePage();
const { can } = usePermissions();
const { setTheme } = useAppearance();

const breadcrumbItems: BreadcrumbItem[] = [{ title: trans('ui.settings.appearance.head'), href: route('appearance') }];

const brand = computed(() => page.props.brand);
const companyOff = computed(() => props.themes.some((choice) => choice.value === 'brand' && !choice.available));

function select(choice: ThemeChoice): void {
    if (choice.available && choice.value !== props.theme) {
        setTheme(choice.value);
    }
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head :title="$t('ui.settings.appearance.head')" />

        <SettingsLayout wide>
            <div class="space-y-6">
                <HeadingSmall :title="$t('ui.settings.appearance.title')" :description="$t('ui.settings.appearance.description')" />

                <fieldset>
                    <legend class="sr-only">{{ $t('ui.settings.appearance.title') }}</legend>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label
                            v-for="choice in themes"
                            :key="choice.value"
                            class="group relative grid gap-2 rounded-lg border p-3 transition-colors has-[:checked]:border-primary has-[:checked]:ring-2 has-[:focus-visible]:ring-2 has-[:checked]:ring-primary has-[:focus-visible]:ring-ring"
                            :class="choice.available ? 'cursor-pointer hover:bg-muted/50' : 'cursor-not-allowed opacity-70'"
                        >
                            <input
                                type="radio"
                                name="theme"
                                class="sr-only"
                                :value="choice.value"
                                :checked="theme === choice.value"
                                :disabled="!choice.available"
                                :aria-describedby="choice.value === 'brand' && companyOff ? 'theme-brand-off' : undefined"
                                @change="select(choice)"
                            />
                            <span aria-hidden="true">
                                <ThemePreviewCard
                                    :mode="choice.value"
                                    :brand-light="brand.light"
                                    :brand-dark="brand.dark"
                                    :company="brand.company"
                                    :company-base="brand.company_base"
                                    :name="brand.name"
                                    :logo-url="brand.logo_url"
                                />
                            </span>
                            <span class="flex items-center justify-between gap-2 text-sm font-medium">
                                {{ choice.label }}
                                <Check v-if="theme === choice.value" class="size-4 text-primary" aria-hidden="true" />
                                <Badge v-if="theme === choice.value" variant="muted">{{ $t('settings.appearance.current') }}</Badge>
                            </span>
                            <span v-if="choice.value === 'brand' && companyOff" id="theme-brand-off" class="text-xs text-muted-foreground">
                                {{ $t('settings.appearance.company_off') }}
                                <Link v-if="can('settings.business')" :href="route('business.edit')" class="font-medium underline underline-offset-2">
                                    {{ $t('settings.appearance.company_off_link') }}
                                </Link>
                            </span>
                            <span v-else class="text-xs text-muted-foreground">{{ $t(`settings.appearance.descriptions.${choice.value}`) }}</span>
                        </label>
                    </div>
                </fieldset>

                <p v-if="!chosen" class="text-sm text-muted-foreground">{{ $t('settings.appearance.using_default') }}</p>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
