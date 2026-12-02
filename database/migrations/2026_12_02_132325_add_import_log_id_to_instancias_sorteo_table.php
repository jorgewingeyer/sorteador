<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda con qué importación se armó la lista de participantes de cada instancia.
     */
    public function up(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->foreignId('import_log_id')->nullable()->after('estado')
                ->constrained('import_logs')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('instancias_sorteo', function (Blueprint $table) {
            $table->dropForeign(['import_log_id']);
            $table->dropColumn('import_log_id');
        });
    }
};
