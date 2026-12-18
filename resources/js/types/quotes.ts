export type QuoteStatus = 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired' | 'superseded';
export type QuoteKind = 'initial' | 'extension';
export type QuoteLineKind = 'labor' | 'part' | 'other';
export type VatMode = 'included' | 'itemized';

/** Amounts always travel as decimal strings ("12469.12"). */
export interface QuoteLineData {
    id: number;
    kind: QuoteLineKind;
    kind_label: string;
    description: string;
    quantity: string;
    unit_price: string;
    line_total: string;
}

export interface QuoteData {
    id: number;
    code: string | null;
    number: number | null;
    revision: number;
    kind: QuoteKind;
    kind_label: string;
    status: QuoteStatus;
    status_label: string;
    expired: boolean;
    vat_mode: VatMode;
    vat_rate: string | null;
    subtotal: string;
    vat_amount: string;
    total: string;
    deduction_amount: string;
    amount_due: string;
    valid_until: string | null;
    estimated_delivery_on: string | null;
    notes_for_client: string | null;
    sent_at: string | null;
    sent_by: string | null;
    decided_at: string | null;
    decided_by: string | null;
    decision_channel: string | null;
    decision_channel_label: string | null;
    accepted_late: boolean;
    rejection_reason: string | null;
    urls: {
        show: string;
        edit: string | null;
        preview: string | null;
        pdf: string | null;
        pdf_download: string | null;
    };
    can: { edit: boolean; accept: boolean; reject: boolean; revise: boolean };
    lines?: QuoteLineData[];
}

export interface QuoteOption {
    value: string;
    label: string;
}

/** Line as edited in the form (amounts are the text the user typed). */
export type QuoteFormLine = {
    uid: number;
    kind: QuoteLineKind;
    description: string;
    quantity: string;
    unit_price: string;
};

export interface QuoteWorkOrderSummary {
    id: number;
    code: string;
    status: string;
    status_label: string;
    client: string | null;
    device: string | null;
    url: string;
}

export interface QuoteTotalsData {
    subtotal: bigint;
    vat: bigint;
    total: bigint;
    deduction: bigint;
    due: bigint;
    lineTotals: (bigint | null)[];
    valid: boolean;
}
