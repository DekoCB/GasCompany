import type { LucideIcon } from 'lucide-vue-next';

/** Usuario autenticado tal como lo comparte el backend (HandleInertiaRequests). */
export interface User {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    avatar?: string;
    roles?: string[];
}

export interface Auth {
    user: User;
    /** Permisos "modulo.accion". Solo para mostrar/ocultar la interfaz: el backend siempre valida. */
    permissions: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

/** Elemento de menú simple (p. ej. el menú de la cuenta personal). */
export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

/** Entrada de navegación enviada por el servidor (ya filtrada por permisos y por módulo habilitado). */
export interface NavEntry {
    key: string;
    title: string;
    href: string;
    /** Nombre del ícono; se resuelve en lib/icons.ts. */
    icon: string;
}

export interface NavGroup {
    key: string;
    label: string;
    items: NavEntry[];
}

export interface Flash {
    success?: string | null;
    error?: string | null;
}

export interface SharedData {
    // Inertia exige que las props compartidas admitan claves adicionales.
    [key: string]: unknown;
    name: string;
    auth: Auth;
    navigation: NavGroup[];
    flash: Flash;
    currency: { usd_rate: number };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export type BreadcrumbItemType = BreadcrumbItem;

/** Respuesta de paginación de Laravel (LengthAwarePaginator). */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export type SortDirection = 'asc' | 'desc';

/** Estado base de una tabla con búsqueda, orden y paginación en el servidor. */
export interface TableFilters {
    search: string;
    sort: string;
    direction: SortDirection;
    per_page: number;
}

export interface SelectOption {
    value: string;
    label: string;
}
