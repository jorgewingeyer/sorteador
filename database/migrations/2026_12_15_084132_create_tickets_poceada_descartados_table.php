<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tickets de Estímulo Poceada descartados al confirmar su carga porque la diaria de su fecha de venta ya se
     * había sorteado. Se guardan con los mismos datos que en tickets_poceada para poder detallarlos; no
     * participan en ningún sorteo. Solo agrega una tabla.
     */
    public function up(): void
    {
        Schema::create('tickets_poceada_descartados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sorteo_id')->constrained('sorteos')->cascadeOnDelete();
            $table->foreignId('import_log_id')->constrained('import_logs')->cascadeOnDelete();
            $table->string('id_ticket', 18);
            $table->date('fecha_venta');
            $table->dateTime('vendido_en');
            $table->unsignedTinyInteger('zona');
            $table->unsignedSmallInteger('agencia');
            $table->unsignedTinyInteger('subagencia');
            $table->string('terminal', 12);
            $table->unsignedInteger('nro_sorteo');
            $table->string('id_transaccion', 10);
            $table->unsignedBigInteger('importe_centavos');
            $table->unsignedTinyInteger('cantidad_apuestas');
            $table->char('estado', 1)->nullable();
            $table->unsignedInteger('linea');
            $table->timestamp('created_at')->nullable();

            $table->index(['sorteo_id', 'id_ticket']);
            $table->index('import_log_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets_poceada_descartados');
    }
};
