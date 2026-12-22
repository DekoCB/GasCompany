<?php

use App\Shared\Services\PermissionSynchronizer;
use App\Shared\Support\RoleMatrix;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('pending'); // pending | charged | cancelled
            $table->decimal('total', 14, 2);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('charged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('charged_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        // Crea los permisos del módulo y se los da a los roles que ya existen.
        app(PermissionSynchronizer::class)->sync();
        foreach (RoleName::cases() as $roleName) {
            $role = Role::where('name', $roleName->value)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo(array_values(array_filter(
                    RoleMatrix::permissionsFor($roleName),
                    fn (string $p) => str_starts_with($p, 'orders.'),
                )));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
