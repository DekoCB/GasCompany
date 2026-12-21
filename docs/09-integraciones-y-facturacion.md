# 09 · Integraciones y extensión de facturación electrónica

**Estado: deshabilitada y no construida**, por pedido del cliente.

Costura dejada lista:
- Flag `FEATURE_ELECTRONIC_INVOICING=false` → `config/modules.php` (`electronic_invoicing.enabled`).
- 5 permisos `electronic_invoicing.*` ya en el catálogo (sin rutas ni menú).
- `ModuleServiceProvider` carga `provider` y `routes.php` del módulo solo si el flag está activo.
- Test `ElectronicInvoicingDisabledTest` garantiza 0 rutas y menú sin facturación.

Para implementarla después: crear `app/Modules/ElectronicInvoicing/`, definir proveedor (OSE/PSE) y certificados **fuera del repositorio**, y activar el flag. Pendiente validar: guías de remisión electrónicas.
