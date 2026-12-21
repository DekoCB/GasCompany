<?php

namespace Tests\Feature\Users;

use App\Models\ActivityLog;
use App\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Contrasena-Segura-2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rosa Quispe',
            'email' => 'rosa@example.com',
            'phone' => '987654321',
            'password' => self::STRONG_PASSWORD,
            'password_confirmation' => self::STRONG_PASSWORD,
            'roles' => [RoleName::Cajero->value],
        ], $overrides);
    }

    // ---- Autorización (siempre en el backend) ------------------------------

    public function test_un_invitado_no_accede(): void
    {
        $this->get('/usuarios')->assertRedirect('/login');
    }

    public function test_roles_sin_permiso_reciben_403_en_todas_las_acciones(): void
    {
        $target = User::factory()->create();

        foreach ([RoleName::Cajero, RoleName::EncargadoVentas, RoleName::EncargadoAlmacen] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get('/usuarios')->assertForbidden();
            $this->actingAs($user)->get('/usuarios/crear')->assertForbidden();
            $this->actingAs($user)->post('/usuarios', $this->payload())->assertForbidden();
            $this->actingAs($user)->get("/usuarios/{$target->id}/editar")->assertForbidden();
            $this->actingAs($user)->put("/usuarios/{$target->id}", $this->payload())->assertForbidden();
            $this->actingAs($user)->patch("/usuarios/{$target->id}/estado")->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'rosa@example.com']);
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_un_gerente_solo_lectura_no_puede_crear_ni_editar(): void
    {
        $gerente = $this->userWithRole(RoleName::GerenteGeneral);

        // El gerente no administra usuarios en la matriz por defecto.
        $this->actingAs($gerente)->get('/usuarios')->assertForbidden();
    }

    public function test_el_administrador_ve_el_listado(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $this->userWithRole(RoleName::Cajero, ['name' => 'Zoila Cajera']);

        $this->actingAs($admin)->get('/usuarios')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('users.data', 2)
                ->where('users.data.0.name', fn ($name) => is_string($name))
                ->has('roleOptions'));
    }

    public function test_el_listado_no_expone_contrasenas(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $response = $this->actingAs($admin)->get('/usuarios')->assertOk();

        $this->assertStringNotContainsString('remember_token', $response->getContent());
        $this->assertStringNotContainsString('"password"', $response->getContent());
    }

    // ---- Creación ----------------------------------------------------------

    public function test_el_administrador_crea_un_usuario_con_rol_y_queda_auditado(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->post('/usuarios', $this->payload())->assertRedirect('/usuarios');

        $created = User::where('email', 'rosa@example.com')->firstOrFail();
        $this->assertTrue($created->is_active);
        $this->assertTrue($created->hasRole(RoleName::Cajero->value));
        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $created->password), 'La contraseña debe guardarse cifrada.');
        $this->assertNotSame(self::STRONG_PASSWORD, $created->password);

        $log = ActivityLog::where('event', 'user.created')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($created->id, $log->subject_id);
        $this->assertStringNotContainsString(self::STRONG_PASSWORD, json_encode($log->properties));
    }

    public function test_validaciones_de_creacion(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        User::factory()->create(['email' => 'existe@example.com']);

        $cases = [
            'contraseña débil' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password'],
            'sin mayúsculas ni números' => [['password' => 'sololetrasminusculas', 'password_confirmation' => 'sololetrasminusculas'], 'password'],
            'confirmación distinta' => [['password_confirmation' => 'otra-distinta-123A'], 'password'],
            'correo duplicado' => [['email' => 'existe@example.com'], 'email'],
            'correo inválido' => [['email' => 'usuario con espacios'], 'email'],
            'sin nombre' => [['name' => ''], 'name'],
            'sin roles' => [['roles' => []], 'roles'],
            'rol inexistente' => [['roles' => ['dios']], 'roles.0'],
            'teléfono inválido' => [['phone' => 'abc'], 'phone'],
        ];

        foreach ($cases as $label => [$override, $field]) {
            $this->actingAs($admin)->post('/usuarios', $this->payload($override))
                ->assertSessionHasErrors($field, "Caso: {$label}");
        }

        $this->assertDatabaseMissing('users', ['email' => 'rosa@example.com']);
    }

    public function test_solo_un_superadministrador_puede_asignar_el_rol_superadministrador(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)
            ->post('/usuarios', $this->payload(['roles' => [RoleName::Superadmin->value]]))
            ->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('users', ['email' => 'rosa@example.com']);

        $super = $this->userWithRole(RoleName::Superadmin);
        $this->actingAs($super)
            ->post('/usuarios', $this->payload(['roles' => [RoleName::Superadmin->value]]))
            ->assertRedirect('/usuarios');
        $this->assertTrue(User::where('email', 'rosa@example.com')->firstOrFail()->isSuperadmin());
    }

    public function test_los_campos_de_estado_no_se_pueden_inyectar_por_asignacion_masiva(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->post('/usuarios', $this->payload(['is_active' => false, 'last_login_at' => now()->toDateTimeString()]));

        $created = User::where('email', 'rosa@example.com')->firstOrFail();
        $this->assertTrue($created->is_active);
        $this->assertNull($created->last_login_at);
    }

    // ---- Edición -----------------------------------------------------------

    public function test_editar_sin_contrasena_la_conserva_y_audita_los_campos_cambiados(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $user = $this->userWithRole(RoleName::Cajero, ['name' => 'Antiguo Nombre']);
        $oldHash = $user->password;

        $this->actingAs($admin)->put("/usuarios/{$user->id}", [
            'name' => 'Nuevo Nombre',
            'email' => $user->email,
            'phone' => null,
            'password' => '',
            'password_confirmation' => '',
            'roles' => [RoleName::EncargadoVentas->value],
        ])->assertRedirect('/usuarios');

        $user->refresh();
        $this->assertSame('Nuevo Nombre', $user->name);
        $this->assertSame($oldHash, $user->password);
        $this->assertTrue($user->hasRole(RoleName::EncargadoVentas->value));
        $this->assertFalse($user->hasRole(RoleName::Cajero->value));

        $log = ActivityLog::where('event', 'user.updated')->firstOrFail();
        $this->assertContains('name', $log->properties['changed_fields']);
        $this->assertFalse($log->properties['credentials_changed']);
    }

    public function test_un_administrador_no_puede_editar_ni_desactivar_a_un_superadministrador(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $super = $this->userWithRole(RoleName::Superadmin);

        $this->actingAs($admin)->get("/usuarios/{$super->id}/editar")->assertForbidden();
        $this->actingAs($admin)->put("/usuarios/{$super->id}", $this->payload(['email' => $super->email]))->assertForbidden();
        $this->actingAs($admin)->patch("/usuarios/{$super->id}/estado")->assertForbidden();

        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_el_correo_debe_seguir_siendo_unico_al_editar(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $other = User::factory()->create(['email' => 'otro@example.com']);
        $user = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($admin)->put("/usuarios/{$user->id}", $this->payload(['email' => 'otro@example.com']))
            ->assertSessionHasErrors('email');

        // Conservar el propio correo no es duplicado.
        $this->actingAs($admin)->put("/usuarios/{$user->id}", $this->payload(['email' => $user->email]))
            ->assertSessionHasNoErrors();

        $this->assertNotSame($other->id, $user->id);
    }

    // ---- Activación / desactivación ----------------------------------------

    public function test_desactivar_cierra_las_sesiones_abiertas_y_queda_auditado(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $user = $this->userWithRole(RoleName::Cajero);

        DB::table('sessions')->insert(['id' => 'sesion-de-prueba', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->patch("/usuarios/{$user->id}/estado")->assertRedirect();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-de-prueba']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.deactivated', 'subject_id' => $user->id]);

        $this->actingAs($admin)->patch("/usuarios/{$user->id}/estado")->assertRedirect();
        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.activated', 'subject_id' => $user->id]);
    }

    public function test_nadie_puede_desactivar_su_propia_cuenta(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);

        $this->actingAs($super)->patch("/usuarios/{$super->id}/estado")->assertSessionHasErrors('user');

        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_no_se_puede_dejar_el_sistema_sin_superadministrador_activo(): void
    {
        $only = $this->userWithRole(RoleName::Superadmin);

        // Quitarse a sí mismo el rol siendo el único superadministrador.
        $this->actingAs($only)->put("/usuarios/{$only->id}", [
            'name' => $only->name,
            'email' => $only->email,
            'roles' => [RoleName::Administrador->value],
        ])->assertSessionHasErrors('roles');

        $this->assertTrue($only->fresh()->isSuperadmin());
    }

    public function test_con_dos_superadministradores_uno_puede_desactivar_al_otro_pero_no_al_ultimo(): void
    {
        $a = $this->userWithRole(RoleName::Superadmin);
        $b = $this->userWithRole(RoleName::Superadmin);

        $this->actingAs($a)->patch("/usuarios/{$b->id}/estado")->assertSessionHasNoErrors();
        $this->assertFalse($b->fresh()->is_active);

        // Ahora A es el único activo: B (inactivo) no cuenta, y A no puede desactivarse.
        $this->actingAs($a)->patch("/usuarios/{$a->id}/estado")->assertSessionHasErrors('user');
        $this->assertTrue($a->fresh()->is_active);
    }

    // ---- Tabla del servidor -------------------------------------------------

    public function test_la_tabla_ignora_columnas_de_orden_no_permitidas_y_no_falla(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->get('/usuarios?sort=password&direction=sideways')->assertOk();
        $this->actingAs($admin)->get('/usuarios?sort=id;DROP TABLE users')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_la_busqueda_trata_los_comodines_como_texto_literal(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador, ['name' => 'Admin Uno']);
        User::factory()->create(['name' => '100% Garantizado', 'email' => 'garantia@example.com']);

        $this->actingAs($admin)->get('/usuarios?search='.urlencode('%'))
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.name', '100% Garantizado'));
    }

    public function test_filtros_por_estado_y_rol_y_paginacion_acotada(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $this->userWithRole(RoleName::Cajero, ['is_active' => false]);
        $this->userWithRole(RoleName::Cajero);

        $this->actingAs($admin)->get('/usuarios?status=inactive')
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 1));

        $this->actingAs($admin)->get('/usuarios?role=cajero')
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 2));

        // Un rol inventado se ignora (no devuelve error 500).
        $this->actingAs($admin)->get('/usuarios?role=inventado')->assertOk();

        $this->actingAs($admin)->get('/usuarios?per_page=999999')
            ->assertInertia(fn (Assert $page) => $page->where('users.per_page', 100));
    }
}
