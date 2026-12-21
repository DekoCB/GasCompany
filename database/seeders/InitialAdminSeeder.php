<?php

namespace Database\Seeders;

use App\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Crea el primer superadministrador. La contraseña NUNCA está en el código:
 * se toma de INITIAL_ADMIN_PASSWORD o, si está vacía, se genera al azar y se
 * muestra una sola vez en la consola. Si ya existe un superadministrador,
 * no hace nada.
 */
class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::role(RoleName::Superadmin->value)->exists()) {
            return;
        }

        $email = (string) env('INITIAL_ADMIN_EMAIL', 'admin@envasadora-andina.local');
        $password = (string) env('INITIAL_ADMIN_PASSWORD', '');
        $generated = $password === '';

        if ($generated) {
            $password = Str::password(16);
        }

        $user = new User(['name' => 'Administrador del sistema', 'email' => $email, 'password' => $password]);
        $user->is_active = true;
        $user->must_change_password = true; // la contraseña inicial se cambia en el primer ingreso
        $user->save();
        $user->assignRole(RoleName::Superadmin->value);

        $this->command?->warn("Superadministrador creado: {$email}");

        if ($generated) {
            $this->command?->warn("Contraseña generada (se muestra UNA sola vez, guárdala): {$password}");
            $this->command?->warn('El sistema te pedirá cambiarla en el primer ingreso.');
        }
    }
}
