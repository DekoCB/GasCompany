<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuentas por pagar, control de balones prestados y precio mayorista. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('payment_type', 10)->default('cash')->after('supplier_document');
            $table->date('due_date')->nullable()->after('payment_type');
            $table->decimal('paid_amount', 14, 2)->default(0)->after('total');
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 15);
            $table->string('reference', 60)->nullable();
            $table->string('status', 10)->default('active'); // active | annulled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('annulled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->string('annul_reason', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('container_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // loan | return
            $table->integer('quantity');
            $table->date('movement_date');
            $table->string('notes', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'product_id']);
        });

        Schema::table('products', fn (Blueprint $table) => $table->decimal('wholesale_price', 14, 2)->nullable()->after('sale_price'));
        Schema::table('customers', fn (Blueprint $table) => $table->string('price_tier', 10)->default('retail')->after('credit_limit'));
    }

    public function down(): void
    {
        Schema::dropIfExists('container_movements');
        Schema::dropIfExists('supplier_payments');
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn(['payment_type', 'due_date', 'paid_amount']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('wholesale_price'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('price_tier'));
    }
};
