<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fechas de venta (Y-m-d) cuyos tickets se descartaron al confirmar una carga de Poceada porque la diaria
     * de ese día ya se había sorteado. Solo agrega una columna: las cargas existentes quedan sin fechas descartadas.
     */
    public function up(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->json('fechas_descartadas')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->dropColumn('fechas_descartadas');
        });
    }
};
