import { ref } from 'vue';

export type CurrencyCode = 'PEN' | 'USD';

const STORAGE_KEY = 'currency';

/** Moneda de visualización. Por defecto soles; la elección se recuerda en el navegador. */
export const currency = ref<CurrencyCode>('PEN');
/** Soles por dólar (tipo de cambio configurable en Configuración → Parámetros). */
export const usdRate = ref(3.75);

if (typeof window !== 'undefined' && window.localStorage?.getItem(STORAGE_KEY) === 'USD') {
    currency.value = 'USD';
}

export function setCurrency(code: CurrencyCode): void {
    currency.value = code;
    try {
        window.localStorage.setItem(STORAGE_KEY, code);
    } catch {
        // sin almacenamiento disponible: la elección vale solo para esta sesión
    }
}

export function setUsdRate(rate: unknown): void {
    const value = Number(rate);
    if (Number.isFinite(value) && value > 0) usdRate.value = value;
}
