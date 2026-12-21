import type { Flash, SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { onMounted, watch } from 'vue';
import { toast } from 'vue-sonner';

/**
 * Convierte los mensajes flash del servidor (->with('success'|'error', ...))
 * en notificaciones toast. Se monta una sola vez, en el layout principal.
 *
 * El mensaje inicial se muestra en `onMounted` (no en `setup`): el <Toaster>
 * hijo se suscribe al montarse y los avisos emitidos antes se pierden. Los
 * mensajes de visitas posteriores llegan por el `watch`.
 */
export function useFlashToasts() {
    const page = usePage<SharedData>();

    const show = (flash: Flash | undefined) => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    };

    onMounted(() => show(page.props.flash));
    watch(() => page.props.flash, show);
}
