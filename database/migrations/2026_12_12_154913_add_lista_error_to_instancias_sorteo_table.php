<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Por qué falló el último armado de la lista de una instancia de Poceada; null si no falló.
     */
    public function up(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->text('lista_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->dropColumn('lista_error');
        });
    }
};
