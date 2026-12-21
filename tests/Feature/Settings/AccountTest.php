<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_el_usuario_edita_su_nombre_y_telefono_pero_no_su_correo(): void
    {
        $user = $this->userWithRole(RoleName::Cajero, ['email' => 'cajero@example.com']);

        $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Nombre Nuevo', 'phone' => '999888777', 'email' => 'otro@example.com',
        ])->assertRedirect('/settings/profile');

        $user->refresh();
        $this->assertSame('Nombre Nuevo', $user->name);
        $this->assertSame('999888777', $user->phone);
        $this->assertSame('cajero@example.com', $user->email, 'El correo (identidad de acceso) no debe cambiar desde la cuenta propia.');
    }

    public function test_no_existe_la_eliminacion_de_cuenta(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertStatus(405);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_cambiar_contrasena_requiere_la_actual_y_cumplir_la_politica(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'equivocada', 'password' => 'Nueva-Contrasena-2026', 'password_confirmation' => 'Nueva-Contrasena-2026',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password', 'password' => 'debil', 'password_confirmation' => 'debil',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_cambiar_contrasena_correctamente_queda_auditado_sin_la_clave(): void
    {
        $user = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password', 'password' => 'Nueva-Contrasena-2026', 'password_confirmation' => 'Nueva-Contrasena-2026',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Nueva-Contrasena-2026', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.password_changed', 'user_id' => $user->id]);
        $this->assertDatabaseMissing('activity_logs', ['properties' => 'Nueva-Contrasena-2026']);
    }

    public function test_recuperacion_de_contrasena(): void
    {
        Notification::fake();
        $user = $this->userWithRole(RoleName::Cajero);

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'Restablecida-2026-ok', 'password_confirmation' => 'Restablecida-2026-ok',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Restablecida-2026-ok', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.password_reset', 'user_id' => $user->id]);
    }

    public function test_el_usuario_inactivo_tampoco_puede_usar_la_recuperacion_para_entrar(): void
    {
        $inactive = User::factory()->inactive()->create();

        $token = Password::broker()->createToken($inactive);
        $this->post('/reset-password', [
            'token' => $token, 'email' => $inactive->email, 'password' => 'Restablecida-2026-ok', 'password_confirmation' => 'Restablecida-2026-ok',
        ]);

        // Aunque cambie la contraseña, no puede iniciar sesión mientras esté desactivado.
        $this->post('/login', ['email' => $inactive->email, 'password' => 'Restablecida-2026-ok']);
        $this->assertGuest();
    }
}
