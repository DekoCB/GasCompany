# 07 · Reglas de negocio

Implementadas: sin autodesactivación; siempre ≥ 1 superadministrador activo; solo un superadministrador asigna/edita ese rol; desactivar cierra sesiones; superadmin protegido en roles; cuentas inactivas no inician sesión; contraseñas ≥ 10 con mayúsculas, minúsculas y números.

Reglas de diseño para fases futuras (del prompt): sin stock negativo por defecto, anulaciones con movimiento compensatorio, transacciones en operaciones críticas, límites de crédito con aprobación.

**No se inventan reglas tributarias:** IGV 18 % es provisional (`tax.igv_rate`) hasta validación.

## Reglas implementadas en la Fase 3
- **Stock:** solo `StockService` lo modifica, en transacción con bloqueo de fila; aritmética decimal exacta (bcmath); no negativo salvo parámetro `inventory.allow_negative_stock`; productos sin control de stock se rechazan.
- **Kardex inmutable:** un error se corrige con un movimiento compensatorio (`reverses_id`); un movimiento se revierte una sola vez y una reversión no se revierte. Reversión manual solo para ajustes; requiere `inventory.annul` y motivo.
- **Transferencia:** salida + ingreso atómicos; origen ≠ destino.
- **Compras:** borrador (no afecta stock) → recibida (ingresa stock una sola vez) → anulada (compensa el stock; se rechaza si ya fue consumido). Solo el borrador se edita. Sin productos repetidos ni de servicio/inactivos; fecha no futura.
- **Documentos:** DNI 8 dígitos; RUC con dígito verificador; CE 9–12 alfanuméricos; único por tipo+número. Se normaliza (mayúsculas, sin espacios).
- **Almacén** con existencias no se desactiva. **Producto** con movimientos no puede dejar de controlar stock.
- Todo alta/edición/desactivación queda auditado (campos modificados, nunca secretos).

## Reglas de la Fase 4 — SUPUESTOS MÍNIMOS PARA LA DEMO (editables)
El cliente aún no definió sus condiciones comerciales; estos supuestos son provisionales y se aíslan en `SaleService`/`CollectionService` y en parámetros.
- **Venta:** se confirma al registrarla y descuenta stock en el acto (anular devuelve el stock con movimientos compensatorios). Productos sin control de stock (servicios) se venden sin mover inventario. Total > 0.
- **Crédito:** cuotas **iguales, sin interés**, cada N días desde la fecha de venta; la última cuota absorbe el redondeo. Máximo de cuotas: parámetro `credit.max_installments` (12). Días sugeridos: `credit.default_interval_days` (30).
- **Límite de crédito:** saldo pendiente del cliente + la venta nueva ≤ límite. **Límite 0 = sin crédito autorizado.** Superarlo exige que un usuario con `credits.approve` lo autorice expresamente (casilla) y que el parámetro `credit.allow_exceed_limit_with_approval` esté activo; queda marcado en la venta y en auditoría.
- **Cobranza:** solo ventas a crédito vigentes; se aplica a las cuotas más antiguas primero; pagos parciales permitidos; no puede superar el saldo; no hay moras ni intereses.
- **Anulaciones:** una cobranza anulada devuelve el saldo a sus cuotas. Una venta con cobranzas vigentes no se anula hasta anular antes las cobranzas.
- **Vencida:** cuota con saldo y fecha de vencimiento anterior a hoy.
- **Estado de cuenta:** cargos (ventas a crédito) y abonos (cobranzas) con saldo acumulado; excluye documentos anulados.
- Las cobranzas **aún no se vinculan a Caja** (Fase 5).

## Reglas de la Fase 5 — SUPUESTOS MÍNIMOS PARA LA DEMO (editables)
- **Caja:** una sola caja y un turno abierto a la vez. Efectivo esperado = apertura + ventas al contado + cobranzas en efectivo vigentes creadas durante el turno + ingresos manuales − egresos manuales. Se asume que toda venta "al contado" se cobra en efectivo. Al cerrar se guardan esperado, contado y diferencia; un turno cerrado no se modifica ni admite movimientos.
- **Reportes:** ventas y cobranzas por período, cuentas por cobrar por cliente y stock vs. mínimo. Solo documentos vigentes. Sin IGV. Exportación CSV (UTF-8 con BOM, separador ";", celdas que empiezan con = + - @ se neutralizan contra inyección de fórmulas; la exportación queda en auditoría).
- **Dashboard:** ventas de hoy y del mes, serie de 7 días, cobrado del mes, saldo por cobrar y vencido, productos en o bajo su mínimo (solo con mínimo > 0), estado de caja. Cada bloque solo se calcula si el usuario tiene el permiso.

## Reglas de la Fase 6 — SUPUESTOS MÍNIMOS PARA LA DEMO (editables)
- **Recordatorios:** se recuerdan cuotas con saldo vencidas o que vencen dentro de `notifications.due_soon_days` (3) días; un correo por cliente con todas sus cuotas; no se repite al mismo cliente antes de `notifications.min_days_between` (7) días; clientes inactivos o sin correo no reciben (el "sin correo" queda registrado como omitido). Ventas anuladas y cuotas pagadas no se recuerdan.
- **Automático:** apagado por defecto (`notifications.auto_enabled`=0); el envío manual se hace desde Notificaciones eligiendo clientes. Un fallo de envío no detiene a los demás y queda registrado.
- **Correo:** el transporte se configura solo en `.env` (MAIL_*); nunca se guarda en la base ni en el repositorio. En modo `log` el correo no sale a internet.
- **Exportaciones:** CSV, Excel y PDF salen de un único componente (`TabularDocument`). Las celdas que empiezan con = + - @ se neutralizan contra inyección de fórmulas; el PDF incluye empresa/RUC y la leyenda "no es un comprobante de pago". Cada exportación queda en auditoría.
