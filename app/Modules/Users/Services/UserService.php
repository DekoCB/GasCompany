<?php

declare(strict_types=1);

namespace App\Modules\Users\Services;

use App\Models\User;
use App\Shared\Enums\RoleName;
use App\Shared\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de la administración de usuarios. Toda operación es
 * transaccional y queda auditada. Las invariantes de seguridad viven AQUÍ
 * (no en las políticas) porque el superadministrador evita las políticas
 * mediante Gate::before.
 */
final class UserService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, password: string}  $data
     * @param  list<string>  $roles
     */
    public function create(array $data, array $roles, User $actor): User
    {
        return DB::transaction(function () use ($data, $roles, $actor): User {
            $user = new User(Arr::only($data, ['name', 'email', 'phone', 'password']));
            $user->is_active = true;
            $user->must_change_password = true; // contraseña fijada por un administrador
            $user->save();
            $user->syncRoles($roles);

            $this->audit->log('user.created', "Creó el usuario {$user->email}", $user, ['roles' => $roles], $actor);

            return $user;
        });
    }

    /**
     * @param  array{name: string, email: string, phone?: string|null, password?: string|null}  $data
     * @param  list<string>  $roles
     */
    public function update(User $user, array $data, array $roles, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $roles, $actor): User {
            $losesSuperadmin = $user->isSuperadmin() && ! in_array(RoleName::Superadmin->value, $roles, true);

            if ($losesSuperadmin) {
                $this->assertAnotherActiveSuperadminExists($user, 'roles');
            }

            $before = $user->getRoleNames()->sort()->values()->all();

            $user->fill(Arr::only($data, ['name', 'email', 'phone']));

            $passwordChanged = ! empty($data['password']);
            if ($passwordChanged) {
                $user->password = $data['password'];
                // Si otro administrador la restablece, el titular debe cambiarla; si es la propia, no.
                $user->must_change_password = $user->isNot($actor);
            }

            // Nunca se auditan valores de contraseña: solo qué campos cambiaron.
            $changed = array_values(array_diff(array_keys($user->getDirty()), ['password']));

            $user->save();
            $user->syncRoles($roles);

            $after = collect($roles)->sort()->values()->all();

            $this->audit->log('user.updated', "Actualizó el usuario {$user->email}", $user, [
                'changed_fields' => $changed,
                // (No se llama "password_*": el saneador de AuditLogger redactaría esa clave.)
                'credentials_changed' => $passwordChanged,
                'roles_before' => $before,
                'roles_after' => $after,
            ], $actor);

            return $user;
        });
    }

    public function setActive(User $user, bool $active, User $actor): User
    {
        return DB::transaction(function () use ($user, $active, $actor): User {
            if (! $active) {
                if ($user->is($actor)) {
                    throw ValidationException::withMessages(['user' => 'No puedes desactivar tu propia cuenta.']);
                }

                if ($user->isSuperadmin()) {
                    $this->assertAnotherActiveSuperadminExists($user, 'user');
                }
            }

            $user->forceFill(['is_active' => $active])->save();

            if (! $active) {
                // Cierra de inmediato las sesiones abiertas del usuario desactivado.
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $this->audit->log(
                $active ? 'user.activated' : 'user.deactivated',
                ($active ? 'Activó' : 'Desactivó')." al usuario {$user->email}",
                $user,
                actor: $actor,
            );

            return $user;
        });
    }

    /**
     * Garantiza que el sistema no se quede sin un superadministrador activo.
     * Bloquea las filas involucradas para evitar condiciones de carrera entre
     * dos administradores que actúen a la vez.
     */
    private function assertAnotherActiveSuperadminExists(User $excluding, string $errorKey): void
    {
        $others = User::query()
            ->role(RoleName::Superadmin->value)
            ->where('is_active', true)
            ->whereKeyNot($excluding->getKey())
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                $errorKey => 'Debe existir al menos un superadministrador activo.',
            ]);
        }
    }
}
