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
        Schema::table('import_logs', function (Blueprint $table) {
            $table->string('sha256', 64)->nullable();
            $table->string('archivo')->nullable();
            $table->json('resumen')->nullable();
            $table->timestamp('confirmada_en')->nullable();
            $table->timestamp('descartada_en')->nullable();
            $table->foreignId('confirmada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('descartada_por')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('ganadores', function (Blueprint $table) {
            $table->foreignId('inscripto_id')->nullable()->change();
            $table->foreignId('ticket_poceada_id')->nullable()->constrained('tickets_poceada');
            $table->index('ticket_poceada_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            $incumplen = DB::table('ganadores')
                ->whereRaw('(inscripto_id IS NULL) = (ticket_poceada_id IS NULL)')
                ->count();

            if ($incumplen > 0) {
                throw new RuntimeException("No se puede crear ganadores_titular_check: {$incumplen} ganadores no tienen exactamente un titular.");
            }

            DB::statement('ALTER TABLE ganadores ADD CONSTRAINT ganadores_titular_check CHECK ((inscripto_id IS NULL) <> (ticket_poceada_id IS NULL))');
        }

        Schema::table('participantes_sorteo', function (Blueprint $table) {
            $table->index(['instancia_sorteo_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * No vuelve a exigir NOT NULL en ganadores.inscripto_id: pueden existir ganadores de ticket sin inscripto.
     */
    public function down(): void
    {
        $this->exigirSinDatosDePoceada();

        Schema::table('participantes_sorteo', function (Blueprint $table) {
            $table->dropIndex(['instancia_sorteo_id', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ganadores DROP CONSTRAINT IF EXISTS ganadores_titular_check');
        }

        Schema::table('ganadores', function (Blueprint $table) {
            $table->dropForeign(['ticket_poceada_id']);
            $table->dropIndex(['ticket_poceada_id']);
            $table->dropColumn('ticket_poceada_id');
        });

        Schema::table('import_logs', function (Blueprint $table) {
            $table->dropForeign(['confirmada_por']);
            $table->dropForeign(['descartada_por']);
            $table->dropColumn(['sha256', 'archivo', 'resumen', 'confirmada_en', 'descartada_en', 'confirmada_por', 'descartada_por']);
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
