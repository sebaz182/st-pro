import { xsrfToken } from '@/lib/catalog';
import type { ClientDeviceOption, ClientSummary, PasswordType, WorkOrderStatus } from '@/types';

export class WorkOrderRequestError extends Error {
    constructor(public status: number) {
        super(`Work order request failed (${status})`);
    }
}

async function json<T>(url: string, init: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(init.method === 'POST' ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new WorkOrderRequestError(response.status);
    }

    return (await response.json()) as T;
}

/** Clients that match a text (the server answers up to 10). */
export async function lookupClients(term: string, signal?: AbortSignal): Promise<ClientSummary[]> {
    const data = await json<{ clients: ClientSummary[] }>(`${route('work-orders.lookup.clients')}?q=${encodeURIComponent(term)}`, { signal });

    return data.clients;
}

/** Devices of a client, for the intake selector. */
export async function lookupDevices(clientId: number): Promise<ClientDeviceOption[]> {
    const data = await json<{ devices: ClientDeviceOption[] }>(`${route('work-orders.lookup.devices')}?client=${clientId}`);

    return data.devices;
}

/** The only way to read the device password. Every call is logged by the server. */
export async function revealPassword(orderNumber: number): Promise<{ type: PasswordType; value: string }> {
    return json(route('work-orders.password.reveal', orderNumber), { method: 'POST' });
}

/** Badge variant of each state of a work order. */
export function statusVariant(status: WorkOrderStatus): 'default' | 'secondary' | 'outline' | 'success' | 'warning' | 'muted' | 'destructive' {
    switch (status) {
        case 'received':
            return 'secondary';
        case 'in_diagnosis':
        case 'in_repair':
            return 'default';
        case 'awaiting_approval':
        case 'waiting_parts':
            return 'warning';
        case 'ready_for_pickup':
        case 'delivered':
            return 'success';
        case 'abandoned':
            return 'destructive';
        default:
            return 'muted';
    }
}

/** Removes `name` from a comma separated text (what a fault chip added). */
export function removeFaultText(text: string, name: string): string {
    const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    return text
        .replace(new RegExp(`(^|,\\s*)${escaped}(?=,|$)`, 'i'), '')
        .replace(/^\s*,\s*/, '')
        .trim();
}

/** Adds `name` to a comma separated text, unless it is already there. */
export function addFaultText(text: string, name: string): string {
    if (text.toLowerCase().includes(name.toLowerCase())) {
        return text;
    }

    const trimmed = text.trim().replace(/,\s*$/, '');

    return trimmed === '' ? name : `${trimmed}, ${name}`;
}
