<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nombre y cargo de las dos personas que firman el extracto de ganadores de Estímulo Poceada. Solo agrega
     * columnas opcionales: los sorteos existentes quedan sin firmantes.
     */
    public function up(): void
    {
        Schema::table('sorteos', function (Blueprint $table) {
            $table->string('firmante_1_nombre', 100)->nullable();
            $table->string('firmante_1_cargo', 100)->nullable();
            $table->string('firmante_2_nombre', 100)->nullable();
            $table->string('firmante_2_cargo', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sorteos', function (Blueprint $table) {
            $table->dropColumn(['firmante_1_nombre', 'firmante_1_cargo', 'firmante_2_nombre', 'firmante_2_cargo']);
        });
    }
};
