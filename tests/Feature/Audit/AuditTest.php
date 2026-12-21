<?php

namespace Tests\Feature\Audit;

use App\Models\ActivityLog;
use App\Shared\Enums\RoleName;
use App\Shared\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_los_registros_de_auditoria_son_inmutables(): void
    {
        $log = app(AuditLogger::class)->log('test.event', 'Evento de prueba');

        try {
            $log->update(['description' => 'alterado']);
            $this->fail('Se permitió modificar un registro de auditoría.');
        } catch (LogicException) {
            $this->assertSame('Evento de prueba', $log->fresh()->description);
        }

        try {
            $log->delete();
            $this->fail('Se permitió eliminar un registro de auditoría.');
        } catch (LogicException) {
            $this->assertDatabaseHas('activity_logs', ['id' => $log->id]);
        }
    }

    public function test_nunca_se_guardan_secretos_en_las_propiedades(): void
    {
        $log = app(AuditLogger::class)->log('test.secrets', 'Con secretos', properties: [
            'password' => 'secreto',
            'new_password_confirmation' => 'secreto',
            'api_token' => 'abc',
            'nested' => ['private_key' => 'xyz', 'certificate_pem' => 'cert', 'ok' => 'visible'],
            'email' => 'visible@example.com',
        ]);

        $props = $log->fresh()->properties;

        $this->assertSame('[protegido]', $props['password']);
        $this->assertSame('[protegido]', $props['new_password_confirmation']);
        $this->assertSame('[protegido]', $props['api_token']);
        $this->assertSame('[protegido]', $props['nested']['private_key']);
        $this->assertSame('[protegido]', $props['nested']['certificate_pem']);
        $this->assertSame('visible', $props['nested']['ok']);
        $this->assertSame('visible@example.com', $props['email']);
    }

    public function test_registra_el_usuario_la_ip_y_el_agente(): void
    {
        $user = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($user)->withHeader('User-Agent', 'PruebaNavegador/1.0')
            ->post('/usuarios', [
                'name' => 'Nuevo', 'email' => 'nuevo@example.com', 'password' => 'Contrasena-Segura-2026',
                'password_confirmation' => 'Contrasena-Segura-2026', 'roles' => ['cajero'],
            ]);

        $log = ActivityLog::where('event', 'user.created')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame('PruebaNavegador/1.0', $log->user_agent);
    }

    public function test_solo_quien_tiene_audit_view_ve_la_auditoria(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get('/auditoria')->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))->get('/auditoria')->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Administrador))->get('/auditoria')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Audit/Index')->has('logs.data'));
    }

    public function test_filtra_por_tipo_de_evento_y_busca_por_texto(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $audit = app(AuditLogger::class);
        $audit->log('user.created', 'Creó un usuario');
        $audit->log('role.permissions_updated', 'Cambió permisos');

        $this->actingAs($admin)->get('/auditoria?event=role')
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.event', 'role.permissions_updated'));

        $this->actingAs($admin)->get('/auditoria?search=Creó')
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.event', 'user.created'));
    }

    public function test_no_hay_rutas_para_editar_o_borrar_la_auditoria(): void
    {
        $super = $this->userWithRole(RoleName::Superadmin);
        $log = app(AuditLogger::class)->log('test.event', 'x');

        $this->actingAs($super)->delete("/auditoria/{$log->id}")->assertStatus(404);
        $this->actingAs($super)->put("/auditoria/{$log->id}")->assertStatus(404);
        $this->assertDatabaseHas('activity_logs', ['id' => $log->id]);
    }
}
