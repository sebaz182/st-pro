import type { Option, SortDirection } from '.';

export type ClientType = 'individual' | 'business';
export type ClientSort = 'name' | 'created_at';

export interface ClientListItem {
    id: number;
    name: string;
    type: ClientType;
    type_label: string;
    mobile_phone: string | null;
    email: string | null;
    /** Document type and number, ready to show ("DNI 30123456"). */
    document: string | null;
    city: string | null;
    created_at: string | null;
}

export interface ClientFilters {
    q: string;
    type: ClientType | null;
    sort: ClientSort;
    direction: SortDirection;
}

export interface ClientOptions {
    types: Option[];
    document_types: Option[];
    tax_conditions: Option[];
}

/** Editable fields of a client as the backend sends them. */
export interface ClientFields {
    type: ClientType;
    name: string;
    document_type: string | null;
    document_number: string | null;
    tax_condition: string | null;
    mobile_phone: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    notes: string | null;
}

/** Form state: empty text instead of null (type alias so it satisfies useForm's constraint). */
export type ClientFormData = {
    type: ClientType;
    name: string;
    document_type: string;
    document_number: string;
    tax_condition: string;
    mobile_phone: string;
    phone: string;
    email: string;
    address: string;
    city: string;
    notes: string;
};

export interface ClientDetail extends ClientFields {
    id: number;
    type_label: string;
    document_type_label: string | null;
    tax_condition_label: string | null;
    created_at: string | null;
    updated_at: string | null;
    created_by: string | null;
    updated_by: string | null;
}

/** Possible duplicate of a client being saved. */
export interface ClientDuplicate {
    id: number;
    name: string;
    mobile_phone: string | null;
    document: string | null;
    email: string | null;
    url: string;
}

/** Minimum data of a client, emitted by the quick-add dialog. */
export interface ClientSummary {
    id: number;
    name: string;
    mobile_phone: string | null;
    email: string | null;
    document: string | null;
}

export interface ClientDeviceTabItem {
    id: number;
}

export interface ClientTab {
    status: 'pending';
    items: unknown[];
}

export interface ClientHistoryItem {
    id: number;
    event: string | null;
    event_label: string | null;
    created_at: string | null;
    causer: string | null;
    changes: { field: string; label: string; old: unknown; new: unknown }[];
}
