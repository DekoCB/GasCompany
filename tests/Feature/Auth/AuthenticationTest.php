<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_la_pantalla_de_login_se_muestra(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_la_raiz_lleva_al_dashboard_y_un_invitado_al_login(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_no_existe_registro_publico(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Abcdefghij1', 'password_confirmation' => 'Abcdefghij1'])->assertStatus(404);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_un_usuario_activo_inicia_sesion_y_queda_auditado(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_el_dashboard_es_accesible_para_todos_los_roles(): void
    {
        foreach (RoleName::cases() as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
    }

    public function test_una_contrasena_incorrecta_falla_y_no_se_audita_la_contrasena(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $log = ActivityLog::where('event', 'auth.failed')->firstOrFail();
        $this->assertSame($user->email, $log->properties['email']);
        $this->assertStringNotContainsString('incorrecta-123', json_encode($log->properties));
    }

    public function test_un_usuario_desactivado_no_puede_iniciar_sesion_y_el_error_no_revela_que_existe(): void
    {
        $inactive = User::factory()->inactive()->create();

        $response = $this->post('/login', ['email' => $inactive->email, 'password' => 'password']);

        $this->assertGuest();
        // Mismo mensaje que para credenciales inválidas.
        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_un_usuario_desactivado_con_sesion_abierta_es_expulsado(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_se_bloquea_tras_demasiados_intentos(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'mal']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.lockout']);

        RateLimiter::clear(strtolower($user->email).'|127.0.0.1');
    }

    public function test_cerrar_sesion_queda_auditado(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($user)->post('/logout')->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.logout', 'user_id' => $user->id]);
    }
}
