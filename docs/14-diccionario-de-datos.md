# 14 · Diccionario de datos

- `users`: id, name, email (único), password (hash), phone, is_active, last_login_at.
- `activity_logs`: user_id, event, description, subject_type/subject_id, properties (JSON, sin secretos), ip_address, user_agent, created_at (sin updated_at; inmutable).
- `company_settings`: ruc (11), legal_name, trade_name, fiscal_address, phone, email, website, logo_path, currency (PEN), updated_by.
- `system_parameters`: key (único), value (texto), type (string/integer/decimal/boolean/json), group, label, description, updated_by.
  - `tax.igv_rate` = 18.00 (provisional) · `inventory.allow_negative_stock` = 0 · `credit.allow_exceed_limit_with_approval` = 1.

## Ampliación (Fases 3–7)
- `users.must_change_password` (bool): obliga a cambiar la contraseña antes de usar el sistema.
- Maestros y stock: `customers` (credit_limit), `suppliers`, `products` (sku, sale_price, is_inventoried, min_stock), `product_categories`, `units`, `warehouses`, `stock_levels` (saldo por almacén/producto), `stock_movements` (kardex inmutable, `reverses_id` para compensaciones), `purchases` / `purchase_items`.
- Ventas y cartera: `sales`, `sale_items`, `installments`, `collections`, `collection_allocations` (ver doc 04).
- Caja: `cash_sessions`, `cash_movements`. Notificaciones: `notification_logs`.
- Montos: DECIMAL(14,2); cantidades: DECIMAL(14,3). Sin IGV calculado.
