# 13 · Manual de usuario (versión demo)

1. **Ingreso:** correo y contraseña. Si tu contraseña la asignó un administrador, el sistema te pedirá cambiarla antes de continuar (mínimo 10 caracteres, con mayúsculas, minúsculas y números).
2. **Menú:** solo ves los módulos que tu rol permite. **Apariencia:** claro / oscuro / sistema (Cuenta).
3. **Clientes, Proveedores, Productos:** altas y ediciones con validación de RUC/DNI; un cliente tiene un **límite de crédito** (0 = sin crédito).
4. **Compras e Inventarios:** la compra queda en borrador hasta **recibirla** (ahí entra al stock). El stock nunca queda negativo; las correcciones son ajustes o anulaciones que dejan movimiento en el kardex.
5. **Ventas:** al contado o a crédito (cuotas iguales, sin interés). Descuenta stock al registrarse. Si supera el límite del cliente, solo un usuario con permiso de aprobar créditos puede autorizarlo (queda marcado). Anular devuelve el stock.
6. **Créditos y Cobranzas:** la cartera muestra saldos y vencidos. Una cobranza se aplica a las cuotas más antiguas y no puede exceder el saldo. Para anular una venta con cobranzas, primero anula las cobranzas.
7. **Estados de cuenta:** cargos, abonos y saldo por cliente; imprime o exporta a PDF/Excel.
8. **Caja:** abre el turno con el efectivo inicial, registra ingresos/egresos manuales y cierra con el efectivo contado; el sistema muestra la diferencia. Las ventas al contado y cobranzas en efectivo se suman solas.
9. **Reportes:** ventas, cobranzas, cuentas por cobrar y stock; exporta a Excel, PDF o CSV.
10. **Notificaciones:** recordatorios de pago por correo a clientes con cuotas vencidas o por vencer; elige a quién enviar. En modo demo el correo no sale a internet.
11. **Administración:** Usuarios (crear, asignar rol, activar/desactivar), Roles y permisos (matriz por módulo; la configuración inicial es provisional), Auditoría (quién hizo qué y cuándo), Configuración (datos de la empresa y parámetros de crédito, inventario y notificaciones).

> Sistema de demostración: las reglas comerciales (cuotas, intereses, IGV, límites) son supuestos mínimos documentados en `docs/07` y `docs/15`, a validar con el cliente.
