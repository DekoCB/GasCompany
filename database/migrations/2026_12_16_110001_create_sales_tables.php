<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('sale_date');
            $table->string('payment_type', 10); // cash | credit
            $table->string('status', 12)->default('completed'); // completed | annulled
            // Suma de las líneas tal como se ingresaron (el tratamiento del IGV está pendiente de definir).
            $table->decimal('total', 14, 2);
            $table->boolean('limit_override')->default(false); // se autorizó superar el límite de crédito
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('annulled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->string('annul_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['payment_type', 'status']);
            $table->index('sale_date');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['sale_id', 'number']);
            $table->index('due_date');
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('collection_date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 15); // cash | transfer | deposit | other
            $table->string('reference', 60)->nullable(); // n.º de operación, etc.
            $table->string('notes', 300)->nullable();
            $table->string('status', 10)->default('active'); // active | annulled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('annulled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->string('annul_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });

        Schema::create('collection_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_allocations');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('installments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
