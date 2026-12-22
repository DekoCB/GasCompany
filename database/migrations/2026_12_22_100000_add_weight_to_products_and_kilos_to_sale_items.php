<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Peso de gas/contenido por unidad vendida, en kilos (para el total de kilos de cada venta).
            $table->decimal('weight_kg', 10, 3)->nullable()->after('unit_id');
        });
        Schema::table('sale_items', function (Blueprint $table) {
            // Kilos de la línea al momento de la venta (cantidad × peso del producto).
            $table->decimal('kilos', 14, 3)->default(0)->after('quantity');
        });

        // Pesos conocidos de los balones y el GLP a granel (se pueden ajustar desde Productos).
        $weights = ['BAL-03' => 3, 'BAL-05' => 5, 'BAL-10' => 10, 'BAL-10P' => 10, 'BAL-15' => 15, 'BAL-45' => 45, 'BAL-45P' => 45];
        foreach ($weights as $sku => $kg) {
            DB::table('products')->where('sku', $sku)->update(['weight_kg' => $kg]);
        }
        $kgUnit = DB::table('units')->where('code', 'KG')->value('id');
        if ($kgUnit) {
            DB::table('products')->where('unit_id', $kgUnit)->whereNull('weight_kg')->update(['weight_kg' => 1]);
        }

        // Kilos de las ventas ya registradas.
        DB::statement('UPDATE sale_items SET kilos = quantity * COALESCE((SELECT weight_kg FROM products WHERE products.id = sale_items.product_id), 0)');
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('kilos'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('weight_kg'));
    }
};
