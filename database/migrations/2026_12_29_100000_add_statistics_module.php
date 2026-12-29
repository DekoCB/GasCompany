<?php

use App\Models\SystemParameter;
use App\Shared\Enums\RoleName;
use App\Shared\Services\PermissionSynchronizer;
use App\Shared\Support\RoleMatrix;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        SystemParameter::firstOrCreate(['key' => 'stats.forecast_min_months'], [
            'group' => 'Estadísticas', 'type' => 'integer', 'value' => '12',
            'label' => 'Meses de historia para habilitar proyecciones',
            'description' => 'Las proyecciones y la estacionalidad se activarán cuando haya al menos esta cantidad de meses de ventas.',
        ]);

        app(PermissionSynchronizer::class)->sync();
        foreach (RoleName::cases() as $roleName) {
            $role = Role::where('name', $roleName->value)->where('guard_name', 'web')->first();
            $role?->givePermissionTo(array_values(array_filter(RoleMatrix::permissionsFor($roleName), fn (string $p) => str_starts_with($p, 'statistics.'))));
        }
    }

    public function down(): void {}
};
