<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historial de correos enviados por el sistema (no guarda el cuerpo ni credenciales).
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30); // payment_reminder
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('to_email', 150)->nullable();
            $table->string('subject', 200);
            $table->string('status', 10); // sent | failed | skipped
            $table->string('error', 300)->nullable();
            $table->decimal('amount_due', 14, 2)->default(0);
            $table->unsignedSmallInteger('installments_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // null = automático
            $table->timestamp('created_at')->useCurrent();

            $table->index(['customer_id', 'type', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
