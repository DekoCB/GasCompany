<?php

namespace Tests\Feature\Users;

use App\Models\ActivityLog;
use App\Shared\Enums\RoleName;
use App\Shared\Services\PermissionSynchronizer;
use App\Shared\Support\ModuleRegistry;
use App\Shared\Support\RoleMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_se_crean_los_8_roles_y_todo_el_catalogo_de_permisos(): void
    {
        $this->assertSame(8, Role::count());
        $this->assertSame(count(ModuleRegistry::permissionNames()), Permission::count());

        foreach (RoleName::cases() as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role->value]);
        }
    }

    public function test_el_superadministrador_tiene_todos_los_permisos(): void
    {
        $this->assertCount(Permission::count(), Role::findByName('superadmin')->permissions);
    }

    public function test_todo_rol_puede_entrar_al_panel_para_no_caer_en_un_403_tras_el_login(): void
    {
        foreach (RoleName::cases() as $role) {
            $this->assertContains('dashboard.view', RoleMatrix::permissionsFor($role), $role->value);
        }
    }

    public function test_el_cajero_no_administra_usuarios_ni_roles(): void
    {
        $permissions = RoleMatrix::permissionsFor(RoleName::Cajero);

        $this->assertNotContains('users.view', $permissions);
        $this->assertNotContains('roles.view', $permissions);
        $this->assertNotContains('audit.view', $permissions);
        $this->assertNotContains('settings.configure', $permissions);
    }

    public function test_la_sincronizacion_es_idempotente_y_respeta_los_ajustes_del_cliente(): void
    {
        $role = Role::findByName('encargado_ventas');
        $role->givePermissionTo('audit.view'); // ajuste manual del cliente

        $result = app(PermissionSynchronizer::class)->sync();

        $this->assertSame(['permissions_created' => 0, 'roles_created' => 0, 'roles_reset' => 0], $result);
        $this->assertTrue($role->fresh()->hasPermissionTo('audit.view'), 'Se pisó un ajuste manual.');
    }

    public function test_reset_de_roles_vuelve_a_los_valores_por_defecto(): void
    {
        $role = Role::findByName('encargado_ventas');
        $role->givePermissionTo('audit.view');

        app(PermissionSynchronizer::class)->sync(resetRoles: true);

        $this->assertFalse($role->fresh()->hasPermissionTo('audit.view'));
        $this->assertSame(
            collect(RoleMatrix::permissionsFor(RoleName::EncargadoVentas))->sort()->values()->all(),
            $role->fresh()->permissions->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_un_permiso_faltante_se_crea_al_sincronizar(): void
    {
        Permission::where('name', 'sales.annul')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $result = app(PermissionSynchronizer::class)->sync();

        $this->assertSame(1, $result['permissions_created']);
        $this->assertDatabaseHas('permissions', ['name' => 'sales.annul']);
    }

    // ---- Pantallas ----------------------------------------------------------

    public function test_solo_quien_tiene_roles_view_ve_el_listado(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get('/roles')->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Administrador))->get('/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Roles/Index')->has('roles', 8));
    }

    public function test_el_administrador_ve_pero_no_puede_modificar_permisos(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $role = Role::findByName('cajero');

        $this->actingAs($admin)->get("/roles/{$role->id}/editar")->assertOk();
        $this->actingAs($admin)->put("/roles/{$role->id}", ['permissions' => ['users.view']])->assertForbidden();

        $this->assertFalse($role->fresh()->hasPermissionTo('users.view'));
    }

    public function test_el_superadministrador_actualiza_permisos_y_queda_auditado_con_el_detalle(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);
        $role = Role::findByName('cajero');
        $before = $role->permissions->pluck('name');

        $this->actingAs($super)->put("/roles/{$role->id}", ['permissions' => ['dashboard.view', 'reports.view']])
            ->assertRedirect('/roles');

        $this->assertEqualsCanonicalizing(['dashboard.view', 'reports.view'], $role->fresh()->permissions->pluck('name')->all());

        $log = ActivityLog::where('event', 'role.permissions_updated')->firstOrFail();
        $this->assertContains('reports.view', $log->properties['added']);
        $this->assertEqualsCanonicalizing($before->diff(['dashboard.view'])->values()->all(), $log->properties['removed']);
    }

    public function test_el_rol_superadministrador_no_se_puede_modificar(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);
        $role = Role::findByName('superadmin');
        $count = $role->permissions->count();

        $this->actingAs($super)->put("/roles/{$role->id}", ['permissions' => []])->assertForbidden();

        $this->assertCount($count, $role->fresh()->permissions);
    }

    public function test_no_se_aceptan_permisos_fuera_del_catalogo(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);
        $role = Role::findByName('cajero');

        $this->actingAs($super)->put("/roles/{$role->id}", ['permissions' => ['hackear.todo']])
            ->assertSessionHasErrors('permissions.0');

        $this->assertDatabaseMissing('permissions', ['name' => 'hackear.todo']);
    }

    public function test_el_cambio_de_permisos_aplica_de_inmediato_sin_cache_obsoleta(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);
        $cashier = $this->userWithRole(RoleName::Cajero);
        $role = Role::findByName('cajero');

        $this->actingAs($cashier)->get('/auditoria')->assertForbidden();

        $this->actingAs($super)->put("/roles/{$role->id}", ['permissions' => ['dashboard.view', 'audit.view']]);

        $this->actingAs($cashier->fresh())->get('/auditoria')->assertOk();
    }
}
