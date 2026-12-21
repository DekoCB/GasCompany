# 04 · Base de datos

Tablas actuales: `users` (+`is_active`, `last_login_at`, `phone`), Spatie (`roles`, `permissions`, `model_has_*`, `role_has_permissions`), `activity_logs` (inmutable), `company_settings`, `system_parameters`, `sessions`, `cache`, `jobs`.

Convenciones: dinero en `DECIMAL`, nunca float; claves foráneas con índices; auditoría sin secretos.

**Motor:** MariaDB 10.4.32 (el prompt pide MySQL 8). El esquema usa solo SQL compatible con ambos. Ver doc 12.

## Fase 3 (maestros, inventario, compras)
- `customers`, `suppliers`: documento (`document_type` + `document_number`, único por tipo), contacto, `is_active`. Clientes: `credit_limit` DECIMAL(14,2) referencial.
- `product_categories`, `units`, `products` (`sku` único, `sale_price` DECIMAL(14,2), `is_inventoried`, `min_stock` DECIMAL(14,3)).
- `warehouses`; `stock_levels` (saldo único por almacén+producto, DECIMAL(14,3)); `stock_movements` (kardex **inmutable**: dirección, motivo, cantidad positiva, saldo posterior, `reverses_id` para compensaciones).
- `purchases` (`number` correlativo C-000001, estado draft/received/annulled, `total` DECIMAL(14,2)) y `purchase_items` (cantidad DECIMAL(14,3), costo DECIMAL(14,4)).
- Nada se elimina: se desactiva/anula. Claves foráneas `restrict` sobre datos con historial.

## Fase 4 (ventas, créditos, cobranzas)
- `sales` (número V-000001, `payment_type` cash/credit, estado completed/annulled, `total` DECIMAL(14,2), `limit_override`), `sale_items`.
- `installments` (cuota por venta a crédito: `amount`, `paid_amount`, `due_date`; único por venta+número).
- `collections` (número R-000001, medio, referencia, estado active/annulled) y `collection_allocations` (a qué cuotas se aplicó cada pago).
- El saldo de un cliente se calcula siempre desde las cuotas (no se guarda duplicado).

## Fase 5 (caja)
- `cash_sessions`: turno de caja (apertura, estado open/closed, y al cerrar: esperado, contado y diferencia congelados).
- `cash_movements`: ingresos/egresos manuales del turno (anulables mientras el turno esté abierto). Las ventas al contado y cobranzas en efectivo NO se duplican aquí: se calculan desde sus documentos.

## Fase 6 (notificaciones)
- `notification_logs`: historial de recordatorios (cliente, correo destino, monto, nº de cuotas, estado sent/failed/skipped, error resumido, usuario o NULL si fue automático). No guarda el cuerpo del correo ni credenciales.
