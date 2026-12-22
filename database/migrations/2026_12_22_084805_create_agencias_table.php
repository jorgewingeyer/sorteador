<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de puntos de venta tomado del servicio de agencias de la Lotería. Solo guarda lo necesario
     * para ubicar cada agencia o subagencia: el servicio también trae datos personales de los titulares,
     * que no se guardan.
     */
    public function up(): void
    {
        Schema::create('agencias', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('agencia');
            $table->unsignedTinyInteger('subagencia');
            $table->unsignedTinyInteger('zona');
            $table->string('localidad', 100);
            $table->string('estado', 20);
            $table->timestamp('sincronizada_en');

            $table->unique(['agencia', 'subagencia']);
        });
    }

    /**
     * El catálogo se vuelve a traer del servicio: revertir no pierde nada que no se recupere.
     */
    public function down(): void
    {
        Schema::dropIfExists('agencias');
    }
};
