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

/** "S/ 1,500.50". Solo para mostrar: los cálculos se hacen siempre en el servidor. */
export function formatMoney(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') return '—';
    return `S/ ${new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value))}`;
}

/** Cantidades con hasta 3 decimales, sin ceros sobrantes: "12.5", "3". */
export function formatQuantity(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') return '—';
    return new Intl.NumberFormat('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(Number(value));
}
