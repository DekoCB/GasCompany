# 03 · Arquitectura

Monolito modular. Laravel **12.77** (Laravel 13 exige PHP ≥ 8.3; el entorno tiene 8.2.12), Vue 3 + TypeScript + Inertia 2 + Tailwind 4 + shadcn-vue.

```
app/Modules/{Modulo}/ Controllers, Requests, Policies, Services, routes.php
app/Shared/           Enums, Rules, Services, Support
resources/js/         components, layouts, pages, composables, types, lib
config/modules.php    registro de módulos (permisos, menú, rutas, flag)
```
- `ModuleServiceProvider` carga rutas/proveedores solo de módulos **habilitados**.
- El menú y los permisos salen del registro; un módulo deshabilitado no registra rutas ni menú.
- Permisos validados en backend (middleware `permission:` + policies). El frontend solo oculta UI.
- Sesión/caché/colas: driver `database` (no hay Redis).
