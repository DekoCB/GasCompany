<?php

declare(strict_types=1);

namespace App\Modules\Users\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Users\Requests\UpdateRolePermissionsRequest;
use App\Shared\Enums\PermissionAction;
use App\Shared\Enums\RoleName;
use App\Shared\Services\AuditLogger;
use App\Shared\Support\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => RoleName::tryFrom($role->name)?->label() ?? $role->name,
                'users_count' => $role->users_count,
                'permissions_count' => $role->permissions_count,
                'is_system' => RoleName::tryFrom($role->name) !== null,
                'is_locked' => $role->name === RoleName::Superadmin->value,
            ]);

        return Inertia::render('Roles/Index', ['roles' => $roles]);
    }

    public function edit(Role $role): Response
    {
        $matrix = ModuleRegistry::all()
            ->map(fn (array $module) => [
                'key' => $module['key'],
                'label' => $module['label'],
                'group' => config('modules.groups.'.$module['group']),
                'enabled' => $module['enabled'],
                'actions' => array_map(
                    fn (string $action) => [
                        'permission' => $module['key'].'.'.$action,
                        'label' => PermissionAction::from($action)->label(),
                    ],
                    $module['actions'],
                ),
            ])
            ->values();

        return Inertia::render('Roles/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => RoleName::tryFrom($role->name)?->label() ?? $role->name,
                'is_locked' => $role->name === RoleName::Superadmin->value,
                'permissions' => $role->permissions->pluck('name')->values(),
            ],
            'matrix' => $matrix,
        ]);
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role): RedirectResponse
    {
        // El superadministrador siempre conserva todos los permisos.
        abort_if($role->name === RoleName::Superadmin->value, 403, 'El rol de superadministrador no se puede modificar.');

        $new = collect($request->validated('permissions'))->unique()->sort()->values();

        DB::transaction(function () use ($role, $new): void {
            $before = $role->permissions->pluck('name')->sort()->values();

            $role->syncPermissions($new->all());

            $this->audit->log('role.permissions_updated', "Actualizó los permisos del rol {$role->name}", $role, [
                'added' => $new->diff($before)->values()->all(),
                'removed' => $before->diff($new)->values()->all(),
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('success', 'Permisos del rol actualizados.');
    }
}
