# 12 · Despliegue y entorno

## Desarrollo (esta máquina)
Ruta: `C:\xampp\htdocs\EnvasadoraAndinaERP`.

**Base de datos aislada** (la MariaDB de XAMPP no arranca: tablas de privilegios corruptas; no se tocó):
- Datos `C:\Users\Deko\envasadora-db\data`, config `...\my.ini`, puerto **3307**, solo 127.0.0.1, root sin contraseña (**solo desarrollo**).
- Iniciar: `mysqld.exe --defaults-file=C:\Users\Deko\envasadora-db\my.ini --console`
- BDs: `envasadora_andina` (desarrollo) y `envasadora_andina_test` (pruebas; `php artisan test` la **borra y recrea**, nunca apuntar a datos reales).

Arranque: `php artisan migrate --seed` · `php artisan serve` · `npm run dev` (o `npm run build`).

## Requisitos de producción
PHP 8.2+ (extensiones: gd, zip, xml, mbstring, fileinfo, intl recomendado), Composer 2, Node 22 (solo para compilar), MySQL 8 / MariaDB 10.4+, servidor web con raíz en `public/`, HTTPS.

## Pasos de despliegue
1. Copiar el código (sin `.env`, `node_modules` ni `storage/logs`). `composer install --no-dev --optimize-autoloader`.
2. `npm ci && npm run build` (o subir `public/build` ya compilado).
3. Crear `.env` desde `.env.example` y fijar: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `DB_*` con un usuario propio (no root) y clave fuerte, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `MAIL_*` reales, `INITIAL_ADMIN_EMAIL`/`INITIAL_ADMIN_PASSWORD` (opcional; si se omite se genera y se muestra una vez). `php artisan key:generate`.
4. `php artisan migrate --force --seed` (el sembrado no pisa datos ni parámetros existentes).
5. `php artisan storage:link` (solo si se usan archivos públicos) y `php artisan config:cache route:cache view:cache`.
6. Programador de tareas: ejecutar **cada minuto** `php artisan schedule:run` (cron en Linux; Tarea Programada en Windows). Ejecuta el respaldo diario (02:00) y el recordatorio (08:00, solo si `notifications.auto_enabled`=1).
7. Permisos de escritura solo para `storage/` y `bootstrap/cache/`.
8. Tras cada actualización: `php artisan migrate --force`, `php artisan erp:permissions`, volver a cachear.
9. El primer ingreso del administrador obliga a cambiar la contraseña.

## Respaldos y restauración
- Manual: `php artisan erp:backup [--keep=14]` → `storage/app/private/backups/<bd>-AAAAMMDD-HHMMSS.sql.gz`; depura los de más de `--keep` días. Binario: `DB_DUMP_BINARY_PATH` en `.env` (por defecto `mysqldump` del PATH o el de XAMPP).
- **Copiar los respaldos fuera del servidor** (otro disco/nube): un respaldo en la misma máquina no protege de su pérdida.
- Restaurar: crear una BD vacía y `gunzip -c respaldo.sql.gz | mysql -u USUARIO -p BD`. Probado: un respaldo de desarrollo se restauró en una BD temporal con las 35 tablas y sus datos.
- Recomendado: probar la restauración periódicamente.

## Operación
- Salud: `GET /up`. Logs: `storage/logs/laravel.log` (no registran contraseñas).
- Cambiar un módulo: `config/modules.php` (`enabled`); si hay `route:cache`, regenerarlo.
- Facturación electrónica: `FEATURE_ELECTRONIC_INVOICING=false` (no construida).
