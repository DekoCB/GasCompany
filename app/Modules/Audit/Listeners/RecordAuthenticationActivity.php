<?php

declare(strict_types=1);

namespace App\Modules\Audit\Listeners;

use App\Shared\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;

/**
 * Audita el ciclo de autenticación (Módulo 13): inicio y cierre de sesión,
 * intentos fallidos, bloqueos por exceso de intentos y restablecimientos.
 * Jamás registra contraseñas: de las credenciales solo se toma el correo.
 */
class RecordAuthenticationActivity
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function onLogin(Login $event): void
    {
        // saveQuietly: no dispara eventos de modelo para una simple marca de tiempo.
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        $this->audit->log('auth.login', 'Inició sesión', $event->user, actor: $event->user);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            $this->audit->log('auth.logout', 'Cerró sesión', $event->user, actor: $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        $this->audit->log(
            'auth.failed',
            'Intento de inicio de sesión fallido',
            properties: ['email' => (string) ($event->credentials['email'] ?? '')],
            actor: $event->user,
        );
    }

    public function onLockout(Lockout $event): void
    {
        $this->audit->log(
            'auth.lockout',
            'Cuenta bloqueada temporalmente por exceso de intentos',
            properties: ['email' => (string) $event->request->input('email')],
        );
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->audit->log('auth.password_reset', 'Restableció su contraseña', $event->user, actor: $event->user);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
        ];
    }
}
