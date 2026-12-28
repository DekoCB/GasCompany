<?php

use App\Models\SystemParameter;
use App\Shared\Enums\RoleName;
use App\Shared\Services\PermissionSynchronizer;
use App\Shared\Support\RoleMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $t) {
            $t->unsignedInteger('empties_in')->default(0);   // vacíos que devuelve el cliente
            $t->unsignedInteger('empties_sold')->default(0); // Bal. Vend.: envases vacíos que compra el cliente
            $t->unsignedInteger('loaned')->default(0);       // Bal. Falta: balones prestados
        });
        Schema::table('container_movements', fn (Blueprint $t) => $t->foreignId('sale_id')->nullable()->after('product_id')->constrained('sales')->nullOnDelete());

        Schema::create('glp_receipts', function (Blueprint $t) {
            $t->id();
            $t->date('receipt_date');
            $t->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $t->string('guide_number', 30)->nullable();
            $t->string('plate', 15)->nullable();
            $t->decimal('kilos_bought', 14, 3)->default(0);
            $t->decimal('kilos_loaded', 14, 3);
            $t->decimal('price_per_ton', 12, 2)->nullable();
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('notes', 300)->nullable();
            $t->string('status', 10)->default('active');
            $t->string('annul_reason', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('receipt_date');
        });

        Schema::create('plant_closings', function (Blueprint $t) {
            $t->id();
            $t->date('closing_date')->unique();
            $t->decimal('tank1_start_pct', 5, 2)->nullable();
            $t->decimal('tank1_end_pct', 5, 2)->nullable();
            $t->decimal('tank2_start_pct', 5, 2)->nullable();
            $t->decimal('tank2_end_pct', 5, 2)->nullable();
            $t->decimal('counted_kg', 14, 3)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        foreach ([
            ['glp.opening_kg', 'decimal', '0', 'Existencia inicial de GLP (kg)', 'Kilos de GLP en los tanques antes de la primera compra registrada en el sistema.'],
            ['glp.merma_g_per_kg', 'decimal', '5', 'Merma de GLP (gramos por kilo vendido)', 'Se descuenta de la existencia de GLP en el reporte diario de planta.'],
        ] as [$key, $type, $value, $label, $desc]) {
            SystemParameter::firstOrCreate(['key' => $key], ['group' => 'Planta GLP', 'type' => $type, 'value' => $value, 'label' => $label, 'description' => $desc]);
        }

        app(PermissionSynchronizer::class)->sync();
        foreach (RoleName::cases() as $roleName) {
            $role = Role::where('name', $roleName->value)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo(array_values(array_filter(
                    RoleMatrix::permissionsFor($roleName),
                    fn (string $p) => str_starts_with($p, 'plant.') || in_array($p, ['sales.view', 'sales.create'], true),
                )));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_closings');
        Schema::dropIfExists('glp_receipts');
        Schema::table('container_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('sale_id'));
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['empties_in', 'empties_sold', 'loaned']));
    }
};
