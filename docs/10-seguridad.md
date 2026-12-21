# 10 · Seguridad

- Contraseñas con hash; sin credenciales, SMTP, certificados ni llaves en el repositorio (`.env` fuera de control de versiones).
- Auditoría inmutable (el modelo rechaza update/delete); `AuditLogger` redacta claves password/token/secret/api_key/private_key/certificate.
- Permisos en backend; superadmin vía `Gate::before`; invariantes en `UserService`.
- Login: throttle, mensaje único para credencial inválida o cuenta inactiva; sin registro público.
- Tablas: orden por lista blanca, LIKE escapado, tamaño de página máximo 100.
- Asignación masiva: `is_active`/`last_login_at` no son asignables.

## Endurecimiento (Fase 7)
- **Contraseña inicial obligatoria:** el administrador sembrado, los usuarios creados por un administrador y las contraseñas restablecidas por otro administrador quedan con `must_change_password`; el middleware `EnforcePasswordChange` solo deja cambiar la contraseña o cerrar sesión. La nueva debe ser distinta de la actual.
- **Cabeceras:** `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` y HSTS (solo bajo HTTPS) vía `SecurityHeaders`. Content-Security-Policy queda pendiente: depende del servidor final.
- **Respaldos:** `erp:backup` guarda en `storage/app/private/backups` (fuera de `public/`, ignorado por git). La clave de BD se pasa con un archivo temporal 0600, nunca en la línea de comandos ni en logs.
- **Exportaciones:** neutralización de fórmulas (= + - @) y auditoría de cada descarga.
- **Correo:** credenciales solo en `.env`; el historial no guarda cuerpo ni claves.
- **Dependencias:** ver doc 11.
- **Pendiente para producción:** HTTPS obligatorio, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, CSP, 2FA para administradores (decisión del cliente), política de expiración de contraseñas.
