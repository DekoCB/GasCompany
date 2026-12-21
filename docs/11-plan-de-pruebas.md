# 11 · Plan de pruebas

PHPUnit (Pest no instalado) contra la BD `envasadora_andina_test` (puerto 3307).
Cobertura actual: **160 pruebas / 1321 aserciones** — base (auth, usuarios, roles, auditoría, empresa, cuenta, RUC, facturación deshabilitada) , Fase 3 (servicio de stock, compras, maestros, inventario) , Fase 4 (ventas, límite de crédito, cuotas, cobranzas, anulaciones, estado de cuenta) , Fase 5 (caja, reportes, dashboard por permisos) Fase 7 (cambio obligatorio de contraseña, cabeceras de seguridad, respaldo y retención) y Fase 6 (exportaciones PDF/Excel/CSV seguras, recordatorios por correo con frecuencia, fallos aislados y comando programado). Además se verificó el flujo completo en navegador (Playwright): cliente → proveedor → producto → compra → recepción → stock/kardex → anulación, en claro, oscuro y móvil (390 px), sin errores de consola.

Comandos: `php artisan test` · `vendor/bin/pint` · `npx eslint .` · `npx vue-tsc --noEmit` · `npm run build`.

## Verificación manual en navegador (Playwright, BD de pruebas)
Flujos recorridos sin errores de consola y sin desborde horizontal a 390 px: maestros → compra → stock → venta a crédito con límite y autorización → cobranza parcial/excedida → estado de cuenta → anulaciones (Fase 4); apertura/cierre de caja, reportes y dashboard (Fase 5); recordatorios por correo y descargas PDF/Excel/CSV (Fase 6).

## Auditoría de dependencias
`composer audit`: sin avisos. `npm audit --omit=dev`: sin avisos de producción tras `npm audit fix`; quedan avisos moderados de `minimatch` en herramientas de desarrollo (ESLint/TypeScript), que no se empaquetan; su corrección exige actualización mayor de `vue-tsc` y se deja pendiente.
