# 15 · Decisiones pendientes y supuestos

**Desviaciones del prompt (por el entorno):** Laravel 12 (PHP 8.2), MariaDB 10.4 en vez de MySQL 8, sin Redis, PHPUnit en vez de Pest, Tailwind plugin de Prettier retirado por incompatibilidad.

**A validar con el cliente:** matriz de permisos por rol; IGV 18 %; funciones propias del gas (balones, envases retornables, SCOP/FISE); guías de remisión electrónicas; plazos, hosting, soporte; vigencia de la cotización (venció 02/12/2026).

**Técnicas pendientes:** respaldos automáticos, forzar cambio de contraseña inicial, campana de notificaciones y búsqueda global (a propósito omitidas hasta que sean funcionales), reparar o retirar la MariaDB de XAMPP.

## Pendientes de la Fase 3 (validar con el cliente)
- **IGV en precios y compras:** el precio de venta y el costo de compra se guardan tal como se ingresan; no se calcula IGV hasta definir si los precios lo incluyen.
- **Costeo:** el kardex guarda el costo unitario de cada ingreso, pero no hay valorización (promedio/PEPS) hasta definirla.
- **Permisos de compras e inventario:** quién confirma la recepción (hoy `purchases.approve`: Gerente y Administrador), quién ajusta/revierte stock y quién configura almacenes son propuestas provisionales.
- **Productos propios del gas** (balones, envases retornables/canje, precios por tipo de cliente) no están modelados; el catálogo es genérico.
- Unidades iniciales (UND, KG, LT, CJA) y almacén "Principal" son valores neutros editables.
- Pendiente técnico: exportaciones (Excel/PDF) de listados y kardex; compras de ítems sin control de stock (servicios).

## Pendientes de la Fase 4 (a definir con el cliente tras la demo)
- Condiciones de crédito reales: interés/mora, cuotas desiguales o fechas libres, plazos permitidos, tratamiento de clientes en mora.
- Política del límite de crédito: ¿0 = sin crédito?, ¿quién autoriza excesos?, ¿bloqueo por cuotas vencidas?
- Venta: ¿borrador/pedido previo?, descuentos, IGV, comprobantes (la facturación electrónica sigue deshabilitada), venta con stock negativo.
- Cobranza: pagos a cuenta no asignados, adelantos, aplicación por cuota específica, vínculo con caja.
- Notas de crédito/devoluciones parciales, cuentas por pagar a proveedores, exportación del estado de cuenta (PDF/Excel; hoy se imprime desde el navegador).

## Pendientes de la Fase 5
- Caja: ¿varias cajas/cajeros simultáneos?, medios de pago de ventas al contado (hoy se asume efectivo), arqueo con billetes, cierre con aprobación de diferencias, vínculo de cobranzas por transferencia/depósito con bancos.
- Reportes: formatos oficiales del cliente, exportación PDF/Excel (hoy solo CSV), antigüedad de cartera por tramos, utilidad/costos (requiere definir costeo).
- Dashboard: metas, comparativos y KPIs que el cliente considere gerenciales.

## Pendientes de la Fase 6
- Correo real: proveedor SMTP/API, remitente y dominio autenticado (SPF/DKIM); hasta entonces, modo `log`.
- Texto, tono y frecuencia oficial de los recordatorios; escalamiento (2.º aviso, llamada); ¿copia al vendedor?; adjuntar estado de cuenta en PDF.
- WhatsApp/SMS (no incluido), campana de notificaciones internas, plantillas editables por el usuario.
- Formato oficial de reportes/estado de cuenta (logo, firmas). Facturación electrónica sigue deshabilitada.

## Pendientes de la Fase 7 (para pasar de demo a producción)
- Hosting definitivo (servidor propio/nube), dominio, HTTPS y política de copia de respaldos fuera del servidor.
- 2FA para administradores, expiración de contraseñas, CSP.
- Migración de datos reales (clientes, productos, saldos iniciales de stock y cartera) y carga masiva (importación Excel no incluida).
- Capacitación, soporte y acuerdos de nivel de servicio.
- Dependencias de desarrollo con avisos moderados (`minimatch`): actualizar `vue-tsc` a una versión mayor.
- Reglas comerciales ya listadas en las secciones anteriores y facturación electrónica (deshabilitada).
