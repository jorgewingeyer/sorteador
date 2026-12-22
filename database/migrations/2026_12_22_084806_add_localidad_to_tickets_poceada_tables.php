<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Localidad del punto de venta de cada ticket, tomada del catálogo de agencias al cargar el archivo.
     * Queda vacía si el punto de venta no figura en el catálogo; una sincronización posterior la completa.
     *
     * El índice parcial reúne solo los tickets sin localidad: con él, completarlos y contarlos por carga
     * no recorre los demás. En las dos bases (PostgreSQL y SQLite) se escribe igual.
     */
    public function up(): void
    {
        Schema::table('tickets_poceada', function (Blueprint $table) {
            $table->string('localidad', 100)->nullable();
        });

        Schema::table('tickets_poceada_descartados', function (Blueprint $table) {
            $table->string('localidad', 100)->nullable();
        });

        DB::statement('CREATE INDEX tickets_poceada_sin_localidad_index ON tickets_poceada (import_log_id) WHERE localidad IS NULL');
    }

    /**
     * La localidad sale del catálogo de agencias: revertir no pierde nada que no se recupere.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tickets_poceada_sin_localidad_index');

        Schema::table('tickets_poceada_descartados', function (Blueprint $table) {
            $table->dropColumn('localidad');
        });

        Schema::table('tickets_poceada', function (Blueprint $table) {
            $table->dropColumn('localidad');
        });
    }
};
