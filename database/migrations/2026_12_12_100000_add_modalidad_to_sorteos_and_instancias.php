<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        $this->exigirSinDatosDePoceada();

        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->dropUnique(['sorteo_id', 'fecha_venta']);
            $table->dropColumn(['tipo', 'fecha_venta', 'lista_armada_en']);
        });

        Schema::table('sorteos', function (Blueprint $table) {
            $table->dropColumn('modalidad');
        });
    }

    /**
     * Revertir borraría datos de Estímulo Poceada que no se recuperan: con datos, se restaura el respaldo.
     * Una tabla o columna que ya no existe no cuenta.
     *
     * @throws RuntimeException
     */
    private function exigirSinDatosDePoceada(): void
    {
        $hayDatos = (Schema::hasTable('tickets_poceada') && DB::table('tickets_poceada')->exists())
            || (Schema::hasColumn('ganadores', 'ticket_poceada_id') && DB::table('ganadores')->whereNotNull('ticket_poceada_id')->exists())
            || (Schema::hasColumn('sorteos', 'modalidad') && DB::table('sorteos')->where('modalidad', 'poceada')->exists());

        if ($hayDatos) {
            throw new RuntimeException('Hay datos de Estímulo Poceada: restaurar desde el respaldo en lugar de revertir.');
        }
    }
};
