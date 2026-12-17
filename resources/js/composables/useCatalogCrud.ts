import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Section = 'types' | 'brands' | 'models' | 'faults';

interface Row {
    id: number;
    is_active: boolean;
    in_use: boolean;
}

/**
 * Toggle (active / inactive) and delete with confirmation of a catalog list.
 * The routes are catalog.<section>.toggle and catalog.<section>.destroy; the
 * server answers with a flash message that is shown as a toast.
 */
export function useCatalogCrud<T extends Row>(section: Section) {
    const togglingId = ref<number | null>(null);
    const deleteTarget = ref<T | null>(null);
    const deleteOpen = ref(false);
    const deleting = ref(false);

    function toggle(row: T, isActive: boolean): void {
        togglingId.value = row.id;

        router.patch(
            route(`catalog.${section}.toggle`, row.id),
            { is_active: isActive },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    togglingId.value = null;
                },
            },
        );
    }

    function askDelete(row: T): void {
        deleteTarget.value = row;
        deleteOpen.value = true;
    }

    function confirmDelete(): void {
        if (!deleteTarget.value) {
            return;
        }

        router.delete(route(`catalog.${section}.destroy`, deleteTarget.value.id), {
            preserveScroll: true,
            onStart: () => {
                deleting.value = true;
            },
            onFinish: () => {
                deleting.value = false;
                deleteOpen.value = false;
            },
        });
    }

    return { togglingId, deleteTarget, deleteOpen, deleting, toggle, askDelete, confirmDelete };
}
