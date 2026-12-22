import type { SortDirection, TableFilters } from '@/types';
import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';

type Extra = Record<string, string | number | boolean | null | undefined>;

/**
 * Estado y navegación de una tabla paginada, filtrada y ordenada EN EL SERVIDOR.
 * Cada cambio recarga solo las props necesarias (Inertia partial reload) y deja
 * el estado en la URL, de modo que el enlace se puede compartir y el botón
 * "atrás" funciona.
 *
 * @param url      Función que devuelve la URL de la página (p. ej. () => route('users.index')).
 * @param initial  Filtros recibidos del servidor.
 * @param only     Props a recargar (por defecto, todas las de la página).
 */
export function useServerTable<T extends TableFilters & Extra>(url: () => string, initial: T, only?: string[]) {
    const state = reactive({ ...initial }) as T;

    const visit = (overrides: Extra = {}) => {
        const params: Extra = { ...state, ...overrides };

        // No ensucia la URL con valores vacíos.
        Object.keys(params).forEach((key) => {
            if (params[key] === '' || params[key] === null || params[key] === undefined) {
                delete params[key];
            }
        });

        router.get(url(), params as Record<string, string>, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: only ?? [],
        });
    };

    const debouncedSearch = useDebounceFn(() => visit({ page: 1 }), 350);

    watch(
        () => state.search,
        () => debouncedSearch(),
    );

    /** Alterna el orden de una columna (asc → desc → asc). */
    const sortBy = (column: string) => {
        const direction: SortDirection = state.sort === column && state.direction === 'asc' ? 'desc' : 'asc';
        state.sort = column;
        state.direction = direction;
        visit({ page: 1 });
    };

    /** Cambia un filtro adicional y vuelve a la primera página. */
    const setFilter = (key: keyof T & string, value: string) => {
        (state as Record<string, unknown>)[key] = value;
        visit({ page: 1 });
    };

    const goToPage = (page: number) => visit({ page });

    const setPerPage = (perPage: number) => {
        state.per_page = perPage;
        visit({ page: 1 });
    };

    return { state, sortBy, setFilter, goToPage, setPerPage };
}
