import type { CatalogBrand, CatalogModel, CatalogOptions } from '@/types';

/** Laravel sets the XSRF-TOKEN cookie; it is sent back as a header on same-origin requests. */
export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export class CatalogRequestError extends Error {
    constructor(
        public status: number,
        /** First validation message of the server, when there is one. */
        public detail: string | null = null,
    ) {
        super(`Catalog request failed (${status})`);
    }
}

async function request<T>(method: 'GET' | 'POST', url: string, body?: Record<string, unknown>): Promise<{ status: number; data: T }> {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        let detail: string | null = null;

        if (response.status === 422) {
            const data = (await response.json().catch(() => null)) as { errors?: Record<string, string[]> } | null;
            detail = Object.values(data?.errors ?? {})[0]?.[0] ?? null;
        }

        throw new CatalogRequestError(response.status, detail);
    }

    return { status: response.status, data: (await response.json()) as T };
}

/** Types and brands, plus the models of a brand and type pair, and the faults of the type. */
export async function fetchCatalogOptions(params: { brand?: number | null; type?: number | null } = {}): Promise<CatalogOptions> {
    const query = new URLSearchParams();

    if (params.brand) {
        query.set('brand', String(params.brand));
    }

    if (params.type) {
        query.set('type', String(params.type));
    }

    const suffix = query.toString() === '' ? '' : `?${query.toString()}`;

    return (await request<CatalogOptions>('GET', `${route('catalog.options')}${suffix}`)).data;
}

/** Creates a brand on the fly (or returns the existing one). */
export async function quickCreateBrand(name: string): Promise<{ brand: CatalogBrand; created: boolean }> {
    return (await request<{ brand: CatalogBrand; created: boolean }>('POST', route('catalog.brands.quick'), { name })).data;
}

/** Creates a model of a brand and type on the fly (or returns the existing one). */
export async function quickCreateModel(brandId: number, typeId: number, name: string): Promise<{ model: CatalogModel; created: boolean }> {
    return (
        await request<{ model: CatalogModel; created: boolean }>('POST', route('catalog.models.quick'), {
            device_brand_id: brandId,
            device_type_id: typeId,
            name,
        })
    ).data;
}
