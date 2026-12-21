import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * Confirmación para activar / desactivar un registro (PATCH a la ruta indicada).
 * Los registros no se eliminan: se desactivan para conservar el historial.
 */
export function useToggleConfirm<T extends { id: number }>(routeName: string, param: string) {
    const target = ref<T | null>(null);
    const processing = ref(false);

    const confirm = () => {
        if (!target.value) return;
        processing.value = true;
        router.patch(
            route(routeName, { [param]: target.value.id }),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    processing.value = false;
                    target.value = null;
                },
            },
        );
    };

    return { target, processing, confirm };
}
