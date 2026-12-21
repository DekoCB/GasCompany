<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Acceso de solo lectura a config/modules.php: catálogo de permisos,
 * estado de los módulos y navegación filtrada por permisos.
 */
final class ModuleRegistry
{
    /** @return Collection<string, array<string, mixed>> */
    public static function all(): Collection
    {
        return collect(config('modules.modules', []))
            ->map(fn (array $module, string $key) => $module + ['key' => $key]);
    }

    /** @return Collection<string, array<string, mixed>> */
    public static function enabled(): Collection
    {
        return self::all()->filter(fn (array $module) => (bool) $module['enabled']);
    }

    public static function isEnabled(string $key): bool
    {
        return (bool) (config('modules.modules.'.$key.'.enabled') ?? false);
    }

    /**
     * Catálogo completo de permisos "modulo.accion". Incluye módulos
     * deshabilitados para que los roles queden listos cuando se activen.
     *
     * @return list<string>
     */
    public static function permissionNames(): array
    {
        return self::all()
            ->flatMap(fn (array $module) => array_map(
                fn (string $action) => $module['key'].'.'.$action,
                $module['actions'],
            ))
            ->values()
            ->all();
    }

    /**
     * Navegación lateral agrupada. Un módulo aparece solo si está habilitado,
     * ya tiene ruta de entrada y el usuario posee el permiso "view".
     *
     * @return list<array{key: string, label: string, items: list<array{key: string, title: string, href: string, icon: string}>}>
     */
    public static function navigationFor(User $user): array
    {
        $groups = config('modules.groups', []);

        $visible = self::enabled()
            ->filter(fn (array $m) => $m['route'] !== null && $user->can($m['key'].'.view'))
            ->sortBy('order');

        $navigation = [];

        foreach ($groups as $groupKey => $groupLabel) {
            $items = $visible
                ->where('group', $groupKey)
                ->map(fn (array $m) => [
                    'key' => $m['key'],
                    'title' => $m['label'],
                    'href' => route($m['route'], absolute: false),
                    'icon' => $m['icon'],
                ])
                ->values()
                ->all();

            if ($items !== []) {
                $navigation[] = ['key' => $groupKey, 'label' => $groupLabel, 'items' => $items];
            }
        }

        return $navigation;
    }
}
