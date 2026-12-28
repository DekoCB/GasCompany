<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->decimal('price_per_kg', 10, 4)->nullable()->after('price_tier'));

        Schema::table('sales', function (Blueprint $t) {
            $t->string('plate', 15)->nullable()->after('number');
            $t->decimal('pay_cash', 14, 2)->default(0);
            $t->decimal('pay_bank', 14, 2)->default(0);
            $t->decimal('pay_fise', 14, 2)->default(0);
        });
        DB::table('sales')->where('payment_type', 'cash')->update(['pay_cash' => DB::raw('total')]);

        Schema::table('collections', function (Blueprint $t) {
            $t->decimal('cash_amount', 14, 2)->default(0);
            $t->decimal('bank_amount', 14, 2)->default(0);
            $t->decimal('fise_amount', 14, 2)->default(0);
            $t->string('bank', 20)->nullable();
        });
        DB::table('collections')->where('method', 'cash')->update(['cash_amount' => DB::raw('amount')]);
        DB::table('collections')->where('method', '!=', 'cash')->update(['bank_amount' => DB::raw('amount')]);
    }

    public function down(): void
    {
        Schema::table('collections', fn (Blueprint $t) => $t->dropColumn(['cash_amount', 'bank_amount', 'fise_amount', 'bank']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['plate', 'pay_cash', 'pay_bank', 'pay_fise']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('price_per_kg'));
    }
};
