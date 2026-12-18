import type { LucideIcon } from 'lucide-vue-next';
import type { CatalogFault, SortDirection } from '.';

export type WorkOrderStatus =
    | 'received'
    | 'in_diagnosis'
    | 'awaiting_approval'
    | 'in_repair'
    | 'waiting_parts'
    | 'ready_for_pickup'
    | 'delivered'
    | 'abandoned'
    | 'cancelled';

export type ChecklistResult = 'works' | 'fails' | 'untested';
export type PasswordType = 'pin' | 'password' | 'pattern';

export interface WorkOrderListItem {
    id: number;
    number: number;
    code: string;
    url: string;
    client: string | null;
    client_mobile: string | null;
    device: string | null;
    device_type: string | null;
    technician: string | null;
    status: WorkOrderStatus;
    status_label: string;
    outcome: string | null;
    outcome_label: string | null;
    received_at: string | null;
    estimated_delivery_on: string | null;
    overdue: boolean;
    quote_expired: boolean;
    days_in_status: number;
}

export interface WorkOrderFilters {
    q: string;
    tab: string;
    technician_id: number | null;
    mine: boolean;
    overdue: boolean;
    quote_expired: boolean;
    from: string | null;
    to: string | null;
    sort: string;
    direction: SortDirection;
}

/** Checklist entry as saved in the work order (with its label) and as edited in the form. */
export interface ChecklistEntry {
    key: string;
    label: string;
    result: ChecklistResult | null;
    note: string | null;
}

export type FormChecklistEntry = {
    key: string;
    label: string;
    result: ChecklistResult | '';
    note: string;
};

/** The intake fields shared by the intake and the edit screens (a type alias so it satisfies useForm). */
export type IntakeFormData = {
    problem_description: string;
    reported_fault_ids: number[];
    intake_checklist: FormChecklistEntry[];
    accessories: string[];
    accessories_other: string;
    physical_condition: string;
    data_backup_authorized: boolean;
    device_password_type: PasswordType | '';
    device_password: string;
    remove_device_password: boolean;
    brought_by_name: string;
    brought_by_phone: string;
    notify_client: boolean;
};

export interface ClientDeviceOption {
    id: number;
    name: string;
    type: string | null;
    device_type_id: number;
    variant: string | null;
    serial_label: string;
    serial_number: string | null;
}

export interface WorkOrderClientSummary {
    id: number;
    name: string;
    mobile_phone: string | null;
}

export interface WorkOrderShowData {
    id: number;
    number: number;
    code: string;
    status: WorkOrderStatus;
    status_label: string;
    outcome: string | null;
    outcome_label: string | null;
    overdue: boolean;
    status_changed_at: string | null;
    received_at: string | null;
    received_by: string | null;
    brought_by_name: string | null;
    brought_by_phone: string | null;
    problem_description: string;
    reported_faults: CatalogFault[];
    intake_checklist: ChecklistEntry[];
    accessories: string[];
    accessories_other: string | null;
    physical_condition: string | null;
    data_backup_authorized: boolean;
    has_password: boolean;
    password_type: PasswordType | null;
    password_erased_at: string | null;
    diagnosis_fee: number;
    diagnosis_fee_note: string | null;
    diagnosis: string | null;
    diagnosed_at: string | null;
    diagnosed_by: string | null;
    estimated_delivery_on: string | null;
    work_performed: string | null;
    ready_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    notify_client: boolean;
    technician: { id: number; name: string } | null;
}

export interface WorkOrderActions {
    update: boolean;
    assign: boolean;
    start_diagnosis: boolean;
    save_diagnosis: boolean;
    estimated_delivery: boolean;
    pause: boolean;
    resume: boolean;
    mark_ready: boolean;
    withdraw: boolean;
    cancel: boolean;
    view_password: boolean;
    history: boolean;
    add_note: boolean;
    create_quote: boolean;
    create_extension: boolean;
    edit_quote: boolean;
    discard_quote: boolean;
    revise_quote: boolean;
    decide_quote: boolean;
}

export interface WorkOrderTimelineItem {
    id: number;
    from: string | null;
    to: string;
    to_label: string;
    outcome_label: string | null;
    reason: string | null;
    by: string | null;
    at: string | null;
}

export interface WorkOrderNoteItem {
    id: number;
    body: string;
    by: string | null;
    created_at: string | null;
    updated_at: string | null;
    can_update: boolean;
    can_delete: boolean;
}

export interface WorkOrderDocument {
    id: number;
    type: string;
    label: string;
    current: boolean;
    created_at: string | null;
    by: string | null;
    size: number | null;
    url: string;
    download_url: string;
}

export interface WorkOrderUrls {
    edit: string | null;
    history: string | null;
    label: string;
    label_pdf: string;
    regenerate_receipt: string | null;
    public_link: string | null;
    regenerate_public_link: string | null;
    internal: string;
}

export interface WorkOrderTabItem {
    id: number;
    number: number;
    code: string;
    status: WorkOrderStatus;
    status_label: string;
    overdue: boolean;
    device: string | null;
    received_at: string | null;
    url: string;
}

export interface WorkOrdersTab {
    status: string;
    items: WorkOrderTabItem[];
    total: number;
    create_url: string | null;
}

export interface WorkshopSettingsData {
    work_order_prefix: string;
    work_order_start: number;
    diagnosis_fee: number;
    diagnosis_fee_deductible: boolean;
    intake_checklist_required: boolean;
    label_width_mm: number;
    label_height_mm: number;
    pickup_code_enabled: boolean;
    intake_terms: string | null;
    pickup_info: string | null;
    quote_prefix: string;
    quote_validity_days: number;
    vat_mode: 'included' | 'itemized';
    vat_rate: string;
    prices_text: string | null;
    public_quote_decision: boolean;
}

/** Action of the action bar of the work order card. */
export interface BarAction {
    key: string;
    label: string;
    icon: LucideIcon;
    /** Shown on the phone bar itself instead of the "Más" menu. */
    primary?: boolean;
    destructive?: boolean;
    /** Link instead of a button. */
    href?: string;
    onClick?: () => void;
}
