import { currency, usdRate } from '@/composables/useCurrency';

const TIME_ZONE = 'America/Lima';

/** "16 dic 2026, 15:30" en hora de Lima. Devuelve "—" si no hay fecha. */
export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Intl.DateTimeFormat('es-PE', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: TIME_ZONE,
    }).format(new Date(iso));
}

/** "16 dic 2026" en hora de Lima. */
export function formatDate(iso: string | null | undefined): string {
    if (!iso) return '—';
    const value = /^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso}T12:00:00` : iso;
    return new Intl.DateTimeFormat('es-PE', { day: '2-digit', month: 'short', year: 'numeric', timeZone: TIME_ZONE }).format(new Date(value));
}

/**
 * "S/ 1,500.50" o "US$ 400.13" según la moneda elegida. Los montos se guardan y calculan
 * siempre en soles en el servidor; la conversión a dólares es solo de visualización.
 */
export function formatMoney(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') return '—';
    const usd = currency.value === 'USD';
    const amount = usd ? Number(value) / usdRate.value : Number(value);

    return `${usd ? 'US$' : 'S/'} ${new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)}`;
}

/** Cantidades con hasta 3 decimales, sin ceros sobrantes: "12.5", "3". */
export function formatQuantity(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') return '—';
    return new Intl.NumberFormat('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(Number(value));
}
