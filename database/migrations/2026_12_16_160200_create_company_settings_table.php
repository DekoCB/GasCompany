<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos de la empresa propietaria del sistema. Existe un único registro.
     * Los datos fiscales avanzados (certificado, credenciales, series) NO viven
     * aquí: pertenecen al módulo de facturación electrónica cuando se habilite.
     */
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('ruc', 11)->nullable();
            $table->string('legal_name', 200);
            $table->string('trade_name', 200)->nullable();
            $table->string('fiscal_address', 300)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 150)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->char('currency', 3)->default('PEN');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
