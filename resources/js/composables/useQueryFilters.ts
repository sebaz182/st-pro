import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch, type Ref } from 'vue';

type FilterValue = string | number | null | undefined;

interface Options {
    /** Milliseconds to wait after the last change before reloading. */
    debounce?: number;
    /** Props to reload (partial reload). By default the whole page. */
    only?: string[];
}

/**
 * Keeps a set of list filters in the query string. Every change reloads the
 * page from the server (debounced), keeping state and scroll and replacing the
 * history entry. Empty values are removed from the URL and the page resets to 1.
 */
export function useQueryFilters<T extends Record<string, FilterValue>>(url: () => string, initial: T, options: Options = {}) {
    const filters = ref({ ...initial }) as Ref<T>;
    const loading = ref(false);

    const query = (): Record<string, string | number> =>
        Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value !== null && value !== undefined && value !== '')) as Record<
            string,
            string | number
        >;

    const reload = () => {
        router.get(url(), query(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // Inertia expects an array: passing `only: undefined` makes it crash
            // reading `only.length` before sending the request.
            ...(options.only ? { only: options.only } : {}),
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
        });
    };

    const debouncedReload = useDebounceFn(reload, options.debounce ?? 300);

    watch(filters, () => debouncedReload(), { deep: true });

    const reset = (values: Partial<T>) => {
        filters.value = { ...filters.value, ...values };
    };

    return { filters, loading, reset, reload };
}
