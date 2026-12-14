<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registro en la base de las acciones del panel que cambian resultados o listas ya armadas (resetear
     * ganadores, cerrar una instancia, quitar el último premio pendiente, eliminar una diaria): quién, cuándo,
     * sobre qué sorteo e instancia, con qué motivo y el detalle de lo que cambió. Solo agrega una tabla.
     */
    public function up(): void
    {
        Schema::create('registro_acciones', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sorteo_id')->nullable()->constrained('sorteos')->nullOnDelete();
            $table->foreignId('instancia_sorteo_id')->nullable()->constrained('instancias_sorteo')->nullOnDelete();
            $table->text('motivo')->nullable();
            $table->json('detalle')->nullable();
            $table->timestamps();

            $table->index(['sorteo_id', 'created_at']);
            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registro_acciones');
    }
};
