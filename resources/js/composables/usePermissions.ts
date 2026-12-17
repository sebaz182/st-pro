import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Permission checks for showing or hiding UI elements. This is only a
 * convenience: the backend authorizes every request through Policies.
 */
export function usePermissions() {
    const page = usePage();
    const permissions = computed(() => page.props.auth?.permissions ?? []);

    const can = (permission: string): boolean => permissions.value.includes(permission);

    return { permissions, can };
}
