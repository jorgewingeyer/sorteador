<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una auditoría queda anulada cuando se resetean los ganadores de su sorteo: se conserva, con la fecha
     * de anulación y la acción registrada que la anuló. Solo agrega columnas nulas: las auditorías existentes
     * quedan vigentes y sin cambios.
     */
    public function up(): void
    {
        Schema::table('sorteo_audits', function (Blueprint $table) {
            $table->timestamp('anulada_en')->nullable();
            $table->foreignId('anulada_por_accion_id')->nullable()->constrained('registro_acciones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sorteo_audits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('anulada_por_accion_id');
            $table->dropColumn('anulada_en');
        });
    }
};
