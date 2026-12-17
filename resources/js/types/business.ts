import type { Option, ThemeVariables, UserTheme } from './index';

export type ThemeBase = 'light' | 'dark';

export const THEME_COLOR_KEYS = ['primary', 'secondary', 'background', 'card', 'sidebar', 'sidebar_active'] as const;
export type ThemeColorKey = (typeof THEME_COLOR_KEYS)[number];

/** Company theme: base and the six editable colors ("#rrggbb"). */
export type CompanyTheme = { base: ThemeBase } & Record<ThemeColorKey, string>;

export interface ThemeWarning {
    code: string;
    color: string | null;
    ratio: number;
    required: number;
    message: string;
}

export interface ThemePreviewData {
    variables: ThemeVariables;
    warnings: ThemeWarning[];
}

/** Answer of business.theme-preview. */
export interface ThemePreviewResponse {
    brand: { light: ThemeVariables; dark: ThemeVariables } | null;
    theme: ThemePreviewData;
}

export interface BusinessProfileData {
    name: string;
    legal_name: string | null;
    tax_id: string | null;
    tax_condition: string | null;
    street: string | null;
    city: string | null;
    province: string | null;
    postal_code: string | null;
    phone: string | null;
    whatsapp: string | null;
    email: string | null;
    website: string | null;
    social_media: Record<string, string | null>;
    opening_hours_text: string | null;
    document_footer: string | null;
    brand_color: string | null;
    theme: CompanyTheme;
    theme_enabled: boolean;
    timezone: string;
    currency_code: string;
    currency_symbol: string;
    logo_url: string | null;
    has_logo_raster: boolean;
    is_configured: boolean;
}

export type BusinessFormData = {
    name: string;
    legal_name: string;
    tax_id: string;
    tax_condition: string;
    street: string;
    city: string;
    province: string;
    postal_code: string;
    phone: string;
    whatsapp: string;
    email: string;
    website: string;
    social_media: Record<string, string>;
    opening_hours_text: string;
    document_footer: string;
    brand_color: string;
    theme_enabled: boolean;
    theme: CompanyTheme;
    default_theme: string;
    timezone: string;
    currency_code: string;
    currency_symbol: string;
};

export interface BusinessDetailItem {
    key: string;
    label: string;
    value: string;
    href: string | null;
}

export interface BusinessDetailBlock {
    key: string;
    title: string;
    items: BusinessDetailItem[];
}

export interface BusinessOptions {
    provinces: Option[];
    tax_conditions: Option[];
    timezones: string[];
    user_themes: Option<UserTheme>[];
    palettes: { key: string; label: string; theme: CompanyTheme }[];
    brand_colors: string[];
    social_networks: Option[];
}

export interface ModuleInfo {
    key: string;
    label: string;
    description: string;
    available: boolean;
    enabled: boolean;
    dependencies: { key: string; label: string }[];
    can_enable: boolean;
    can_disable: boolean;
    blocked_reason: string | null;
}

export interface ThemeChoice {
    value: UserTheme;
    label: string;
    available: boolean;
}
