# 05 · Modelo entidad-relación (vigente)

```
users ──< model_has_roles >── roles ──< role_has_permissions >── permissions
users ──< activity_logs (causer)
company_settings (1 fila)      system_parameters (clave/valor tipado)
```
Se ampliará en Fase 3–5 (clientes, productos, almacenes, movimientos, ventas, créditos, cuotas, cobros, caja).
