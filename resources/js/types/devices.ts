export interface ChecklistItem {
    /** Stable key; new items have none until the server saves them. */
    key?: string;
    label: string;
}

export interface CatalogType {
    id: number;
    name: string;
    requires_imei: boolean;
    accessory_options: string[];
    intake_checklist: ChecklistItem[];
}

export interface CatalogBrand {
    id: number;
    name: string;
}

export interface CatalogModel {
    id: number;
    name: string;
    device_brand_id: number;
    device_type_id: number;
}

export interface CatalogFault {
    id: number;
    name: string;
}

/** Answer of catalog.options (models and faults only when asked for). */
export interface CatalogOptions {
    types: CatalogType[];
    brands: CatalogBrand[];
    models?: CatalogModel[];
    faults?: CatalogFault[];
}

/** Value of the device fields: empty text instead of null (a type alias so it satisfies useForm). */
export type DeviceFormValue = {
    device_type_id: number | null;
    device_brand_id: number | null;
    device_model_id: number | null;
    variant: string;
    serial_number: string;
    imei_unavailable: boolean;
    notes: string;
};

/** A device with the same serial or IMEI. */
export interface DeviceDuplicate {
    id: number;
    name: string;
    type: string | null;
    serial_number: string | null;
    same_client: boolean;
    client: string | null;
    url: string | null;
}

export interface DeviceListItem {
    id: number;
    name: string;
    type: string | null;
    variant: string | null;
    serial_label: string;
    serial_number: string | null;
    client: string | null;
    created_at: string | null;
}

export interface DeviceListFilters {
    q: string;
    type: number | null;
}

export interface DeviceDetail {
    id: number;
    name: string;
    type: string | null;
    brand: string | null;
    model: string | null;
    variant: string | null;
    serial_label: string;
    serial_number: string | null;
    requires_imei: boolean;
    notes: string | null;
    created_at: string | null;
    updated_at: string | null;
    created_by: string | null;
    updated_by: string | null;
}

export interface DeviceClientInfo {
    id: number | null;
    name: string | null;
    mobile_phone: string | null;
    deleted: boolean;
    url: string | null;
}

export interface DeviceEditData {
    id: number;
    client: { id: number | null; name: string | null };
    device_type_id: number;
    device_brand_id: number;
    device_model_id: number | null;
    type: string | null;
    brand: string | null;
    model: string | null;
    variant: string | null;
    serial_number: string | null;
    imei_unavailable: boolean;
    notes: string | null;
}

export interface ClientDeviceItem {
    id: number;
    name: string;
    type: string | null;
    variant: string | null;
    serial_label: string;
    serial_number: string | null;
    url: string | null;
}

// ---- Configuración > Equipos ----

export type CatalogStatus = 'active' | 'inactive';

export interface CatalogFilters {
    q: string;
    status: CatalogStatus | null;
}

export interface CatalogTypeRow {
    id: number;
    name: string;
    requires_imei: boolean;
    sort_order: number;
    is_active: boolean;
    accessory_options: string[];
    intake_checklist: ChecklistItem[];
    devices_count: number;
    in_use: boolean;
}

export interface CatalogBrandRow {
    id: number;
    name: string;
    is_active: boolean;
    models_count: number;
    in_use: boolean;
}

export interface CatalogModelRow {
    id: number;
    name: string;
    device_brand_id: number;
    brand: string | null;
    device_type_id: number;
    type: string | null;
    is_active: boolean;
    in_use: boolean;
}

export interface CatalogFaultRow {
    id: number;
    name: string;
    device_type_id: number | null;
    type: string | null;
    sort_order: number;
    is_active: boolean;
    in_use: boolean;
}

export interface CatalogRef {
    id: number;
    name: string;
    is_active: boolean;
}
