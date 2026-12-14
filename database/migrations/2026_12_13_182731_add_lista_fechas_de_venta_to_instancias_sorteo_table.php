<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fechas de venta (Y-m-d) con que se armó la lista de la final de Poceada; null en las diarias y
     * mientras la lista de la final no está armada.
     */
    public function up(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->json('lista_fechas_de_venta')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->dropColumn('lista_fechas_de_venta');
        });
    }
};
