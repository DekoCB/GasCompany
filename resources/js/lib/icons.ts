import {
    BarChart3,
    CreditCard,
    FileCheck,
    FileText,
    HandCoins,
    Landmark,
    LayoutDashboard,
    Mail,
    Package,
    Receipt,
    ScrollText,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Truck,
    UserCog,
    Users,
    Warehouse,
    type LucideIcon,
} from 'lucide-vue-next';

/**
 * Íconos de navegación por nombre (config/modules.php → "icon").
 * Se importan de forma explícita para que el empaquetador elimine los no usados.
 */
const icons: Record<string, LucideIcon> = {
    BarChart3,
    CreditCard,
    FileCheck,
    FileText,
    HandCoins,
    Landmark,
    LayoutDashboard,
    Mail,
    Package,
    Receipt,
    ScrollText,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Truck,
    UserCog,
    Users,
    Warehouse,
};

export function resolveIcon(name: string): LucideIcon {
    return icons[name] ?? LayoutDashboard;
}
