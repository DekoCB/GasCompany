# 08 · Flujos

- **Acceso:** login (throttle) → sesión → `EnsureUserIsActive` → `/dashboard`.
- **Permisos:** cambio de matriz en `/roles/{rol}` → caché de Spatie se limpia → efecto inmediato; auditado con detalle.
- **Futuro (Fase 4):** venta → (contado: caja) | (crédito: cronograma de cuotas) → cobranza → estado de cuenta.

## Flujos implementados
- **Primer ingreso:** login → (si `must_change_password`) cambiar contraseña → dashboard.
- **Compra:** borrador → recibir (entra stock, kardex) → anular (movimiento compensatorio).
- **Venta a crédito:** valida límite (y autorización) → descuenta stock → genera cuotas → cobranza FIFO → estado de cuenta. Anulación: cobranzas primero, luego venta (devuelve stock).
- **Caja:** abrir turno → ventas contado/cobranzas efectivo/movimientos manuales → cerrar (esperado vs contado).
- **Recordatorios:** candidatos (vencidas o por vencer, con correo, sin aviso reciente) → envío manual o programado → historial.
- **Respaldo:** `schedule:run` 02:00 → `erp:backup` → archivo comprimido → retención.
