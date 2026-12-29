<?php

use App\Modules\Notifications\NotificationsServiceProvider;

/*
|--------------------------------------------------------------------------
| Registro de módulos del ERP
|--------------------------------------------------------------------------
|
| Fuente única de verdad de los módulos funcionales. De aquí se derivan:
|   - el catálogo de permisos ("modulo.accion"),
|   - la navegación lateral (solo módulos habilitados, con ruta y con permiso),
|   - la carga de rutas/providers de cada módulo (solo si está habilitado).
|
| Campos:
|   label    Nombre visible.
|   group    Grupo de navegación (clave de "groups").
|   icon     Nombre del ícono Lucide (se resuelve en resources/js/lib/icons.ts).
|   route    Nombre de la ruta de entrada. NULL = módulo aún no construido:
|            sus permisos existen, pero no aparece en el menú.
|   folder   Carpeta en app/Modules/. Si existe routes.php se carga solo si
|            el módulo está habilitado.
|   provider (opcional) ServiceProvider del módulo; se registra solo si está
|            habilitado.
|   enabled  Interruptor del módulo. Los módulos deshabilitados no registran
|            rutas, no aparecen en el menú y no ejecutan ninguna lógica.
|   actions  Acciones de permiso aplicables al módulo.
|   order    Orden dentro del grupo.
|
*/

return [

    'groups' => [
        'principal' => 'Principal',
        'comercial' => 'Operación comercial',
        'cartera' => 'Cartera y finanzas',
        'analisis' => 'Análisis',
        'cumplimiento' => 'Cumplimiento y comunicación',
        'administracion' => 'Administración',
    ],

    'modules' => [

        'dashboard' => [
            'label' => 'Dashboard',
            'group' => 'principal',
            'icon' => 'LayoutDashboard',
            'route' => 'dashboard',
            'folder' => 'Dashboard',
            'enabled' => true,
            'actions' => ['view'],
            'order' => 10,
        ],

        // ---- Operación comercial -------------------------------------------
        'customers' => [
            'label' => 'Clientes',
            'group' => 'comercial',
            'icon' => 'Users',
            'route' => 'customers.index',
            'folder' => 'Customers',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'export'],
            'order' => 10,
        ],
        'products' => [
            'label' => 'Productos',
            'group' => 'comercial',
            'icon' => 'Package',
            'route' => 'products.index',
            'folder' => 'Products',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'export'],
            'order' => 20,
        ],
        'suppliers' => [
            'label' => 'Proveedores',
            'group' => 'comercial',
            'icon' => 'Truck',
            'route' => 'suppliers.index',
            'folder' => 'Suppliers',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'export'],
            'order' => 30,
        ],
        'purchases' => [
            'label' => 'Compras',
            'group' => 'comercial',
            'icon' => 'ShoppingCart',
            'route' => 'purchases.index',
            'folder' => 'Purchases',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'annul', 'approve', 'export'],
            'order' => 40,
        ],
        'inventory' => [
            'label' => 'Inventarios',
            'group' => 'comercial',
            'icon' => 'Warehouse',
            'route' => 'inventory.stock',
            'folder' => 'Inventory',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'annul', 'approve', 'export', 'configure'],
            'order' => 50,
        ],
        'sales' => [
            'label' => 'Ventas',
            'group' => 'comercial',
            'icon' => 'Receipt',
            'route' => 'sales.index',
            'folder' => 'Sales',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'annul', 'approve', 'export'],
            'order' => 60,
        ],

        'orders' => [
            'label' => 'Pedidos',
            'group' => 'comercial',
            'icon' => 'ClipboardList',
            'route' => 'orders.index',
            'folder' => 'Orders',
            'enabled' => true,
            'actions' => ['view', 'create', 'annul', 'charge'],
            'order' => 65,
        ],

        'plant' => [
            'label' => 'Planta GLP',
            'group' => 'comercial',
            'icon' => 'Factory',
            'route' => 'plant.report',
            'folder' => 'Plant',
            'enabled' => true,
            'actions' => ['view', 'create', 'annul', 'export'],
            'order' => 68,
        ],

        'containers' => [
            'label' => 'Balones prestados',
            'group' => 'comercial',
            'icon' => 'Cylinder',
            'route' => 'containers.index',
            'folder' => 'Containers',
            'enabled' => true,
            'actions' => ['view', 'create', 'export'],
            'order' => 70,
        ],

        // ---- Cartera y finanzas --------------------------------------------
        'credits' => [
            'label' => 'Créditos',
            'group' => 'cartera',
            'icon' => 'CreditCard',
            'route' => 'credits.index',
            'folder' => 'Credits',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'approve', 'export', 'configure'],
            'order' => 10,
        ],
        'collections' => [
            'label' => 'Cobranzas',
            'group' => 'cartera',
            'icon' => 'HandCoins',
            'route' => 'collections.index',
            'folder' => 'Collections',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'annul', 'export'],
            'order' => 20,
        ],
        'account_statements' => [
            'label' => 'Estados de cuenta',
            'group' => 'cartera',
            'icon' => 'FileText',
            'route' => 'statements.index',
            'folder' => 'AccountStatements',
            'enabled' => true,
            'actions' => ['view', 'export'],
            'order' => 30,
        ],
        'cash_register' => [
            'label' => 'Caja',
            'group' => 'cartera',
            'icon' => 'Landmark',
            'route' => 'cash.index',
            'folder' => 'CashRegister',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit', 'annul', 'approve', 'export', 'configure'],
            'order' => 40,
        ],

        'payables' => [
            'label' => 'Cuentas por pagar',
            'group' => 'cartera',
            'icon' => 'Wallet',
            'route' => 'payables.index',
            'folder' => 'Payables',
            'enabled' => true,
            'actions' => ['view', 'create', 'annul', 'export'],
            'order' => 50,
        ],

        // ---- Análisis -------------------------------------------------------
        'statistics' => [
            'label' => 'Estadísticas',
            'group' => 'analisis',
            'icon' => 'ChartLine',
            'route' => 'statistics.index',
            'folder' => 'Statistics',
            'enabled' => true,
            'actions' => ['view'],
            'order' => 5,
        ],

        'reports' => [
            'label' => 'Reportes',
            'group' => 'analisis',
            'icon' => 'BarChart3',
            'route' => 'reports.index',
            'folder' => 'Reports',
            'enabled' => true,
            'actions' => ['view', 'export'],
            'order' => 10,
        ],

        // ---- Cumplimiento y comunicación -----------------------------------
        // Facturación electrónica / SUNAT: DESHABILITADA por decisión del
        // proyecto. Se habilita con FEATURE_ELECTRONIC_INVOICING=true cuando se
        // defina proveedor (PSE/OSE), certificado y ambiente de pruebas.
        // Mientras esté en false: no registra rutas, no aparece en el menú y
        // ninguna venta intenta emitir comprobantes electrónicos.
        'electronic_invoicing' => [
            'label' => 'Facturación electrónica',
            'group' => 'cumplimiento',
            'icon' => 'FileCheck',
            'route' => null,
            'folder' => 'ElectronicInvoicing',
            'enabled' => (bool) env('FEATURE_ELECTRONIC_INVOICING', false),
            'actions' => ['view', 'create', 'annul', 'export', 'configure'],
            'order' => 10,
        ],
        'notifications' => [
            'label' => 'Correo y notificaciones',
            'group' => 'cumplimiento',
            'icon' => 'Mail',
            'route' => 'notifications.index',
            'folder' => 'Notifications',
            'provider' => NotificationsServiceProvider::class,
            'enabled' => true,
            'actions' => ['view', 'create', 'configure'],
            'order' => 20,
        ],

        // ---- Administración -------------------------------------------------
        'users' => [
            'label' => 'Usuarios',
            'group' => 'administracion',
            'icon' => 'UserCog',
            'route' => 'users.index',
            'folder' => 'Users',
            'enabled' => true,
            'actions' => ['view', 'create', 'edit'],
            'order' => 10,
        ],
        'roles' => [
            'label' => 'Roles y permisos',
            'group' => 'administracion',
            'icon' => 'ShieldCheck',
            'route' => 'roles.index',
            'folder' => 'Users',
            'enabled' => true,
            'actions' => ['view', 'configure'],
            'order' => 20,
        ],
        'audit' => [
            'label' => 'Auditoría',
            'group' => 'administracion',
            'icon' => 'ScrollText',
            'route' => 'audit.index',
            'folder' => 'Audit',
            'enabled' => true,
            'actions' => ['view', 'export'],
            'order' => 30,
        ],
        'settings' => [
            'label' => 'Configuración',
            'group' => 'administracion',
            'icon' => 'Settings',
            'route' => 'company.edit',
            'folder' => 'Settings',
            'enabled' => true,
            'actions' => ['view', 'configure'],
            'order' => 40,
        ],
    ],
];
