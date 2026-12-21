<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Supuesto de la demo: una sola caja; una sesión (turno) abierta a la vez.
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->decimal('opening_amount', 14, 2)->default(0);
            $table->timestamp('opened_at');
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 10)->default('open'); // open | closed
            $table->decimal('expected_amount', 14, 2)->nullable();
            $table->decimal('counted_amount', 14, 2)->nullable();
            $table->decimal('difference', 14, 2)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        // Ingresos/egresos manuales. Las ventas al contado y cobranzas en efectivo
        // se calculan desde sus propios documentos, no se duplican aquí.
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // income | expense
            $table->string('concept', 200);
            $table->decimal('amount', 14, 2);
            $table->string('status', 10)->default('active'); // active | annulled
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('annulled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->string('annul_reason', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
