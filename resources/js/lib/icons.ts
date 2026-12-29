import {
    BarChart3,
    ClipboardList,
    Factory,
    ChartLine,
    CreditCard,
    Cylinder,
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
    Wallet,
    Warehouse,
    type LucideIcon,
} from 'lucide-vue-next';

/**
 * Íconos de navegación por nombre (config/modules.php → "icon").
 * Se importan de forma explícita para que el empaquetador elimine los no usados.
 */
const icons: Record<string, LucideIcon> = {
    BarChart3,
    ClipboardList,
    Factory,
    ChartLine,
    CreditCard,
    Cylinder,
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
    Wallet,
    Warehouse,
};

export function resolveIcon(name: string): LucideIcon {
    return icons[name] ?? LayoutDashboard;
}
