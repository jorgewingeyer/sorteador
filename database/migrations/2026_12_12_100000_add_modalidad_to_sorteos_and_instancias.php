<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sorteos', function (Blueprint $table) {
            $table->string('modalidad', 20)->default('padron');
        });

        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->string('tipo', 20)->nullable();
            $table->date('fecha_venta')->nullable();
            $table->timestamp('lista_armada_en')->nullable();
            $table->unique(['sorteo_id', 'fecha_venta']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->dropUnique(['sorteo_id', 'fecha_venta']);
            $table->dropColumn(['tipo', 'fecha_venta', 'lista_armada_en']);
        });

        Schema::table('sorteos', function (Blueprint $table) {
            $table->dropColumn('modalidad');
        });
    }
};
