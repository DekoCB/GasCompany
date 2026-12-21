import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Consulta de permisos para la interfaz. IMPORTANTE: esto solo decide qué se
 * muestra. Todas las acciones se vuelven a autorizar en el backend.
 */
export function usePermissions() {
    const page = usePage<SharedData>();
    const granted = computed(() => new Set(page.props.auth.permissions ?? []));

    const can = (permission: string): boolean => granted.value.has(permission);
    const canAny = (...permissions: string[]): boolean => permissions.some(can);

    return { can, canAny };
}
