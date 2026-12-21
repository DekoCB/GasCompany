# 06 · Módulos

| Módulo | Estado | Ruta | Permisos |
|---|---|---|---|
| dashboard | listo | /dashboard | dashboard.view |
| users | listo | /users | users.* |
| roles | listo | /roles | roles.view/edit |
| audit | listo | /audit | audit.view/export |
| settings | listo | /settings/company, /settings/parameters | settings.* |
| customers, products, suppliers, purchases, inventory, sales, credits, collections, account_statements, cash_register, reports, notifications | pendiente | — | definidos (71 en total) |
| electronic_invoicing | **deshabilitado** | — | 5 definidos, sin uso |

Permisos `modulo.accion`: view, create, edit, annul, approve, export, configure.

## Rutas de la Fase 3
| Módulo | Rutas | Permisos |
|---|---|---|
| Clientes | /clientes | customers.view/create/edit |
| Proveedores | /proveedores | suppliers.view/create/edit |
| Productos | /productos, /productos/catalogos (categorías y unidades) | products.view/create/edit |
| Inventarios | /inventario (existencias), /inventario/kardex, /inventario/ajustes, /inventario/transferencias, /inventario/almacenes | inventory.view; create = ajustes y transferencias; annul = revertir ajustes; configure = almacenes |
| Compras | /compras | purchases.view/create/edit; **approve = confirmar recepción**; annul = anular |

## Rutas de la Fase 4
| Módulo | Rutas | Permisos |
|---|---|---|
| Ventas | /ventas | sales.view/create/annul |
| Créditos | /creditos (cartera: saldos y vencidos) | credits.view; **credits.approve = autorizar exceso de límite** |
| Cobranzas | /cobranzas | collections.view/create/annul |
| Estados de cuenta | /estados-de-cuenta | account_statements.view |

## Rutas de la Fase 5
| Módulo | Rutas | Permisos |
|---|---|---|
| Caja | /caja (abrir, movimientos, cerrar) | cash_register.view/create; anular movimiento = cash_register.annul |
| Reportes | /reportes, /reportes/exportar (CSV) | reports.view; exportar = reports.export |
| Dashboard | /dashboard | dashboard.view; cada indicador exige además el permiso de su módulo (sales/collections/credits/inventory/cash_register .view) |

## Rutas de la Fase 6 y exportaciones
| Módulo | Rutas | Permisos |
|---|---|---|
| Notificaciones | /notificaciones (lista y envío de recordatorios) | notifications.view; enviar = notifications.create |
| Reportes | /reportes/exportar?format=csv\|xlsx\|pdf | reports.export |
| Estados de cuenta | /estados-de-cuenta/exportar?customer=ID&format=pdf\|xlsx\|csv | account_statements.export |
Comando: `php artisan erp:send-reminders [--dry-run] [--force]`; el programador diario (08:00) lo invoca y el comando solo envía si el parámetro `notifications.auto_enabled` está activo.
