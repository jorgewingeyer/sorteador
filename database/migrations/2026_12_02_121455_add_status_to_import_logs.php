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
            $table->string('status', 20)->default('procesando')->after('sorteo_id');
        });

        // Backfill: un import anterior solo se considera completo si se contabilizaron todas sus filas.
        // Los que se interrumpieron quedaron con total_rows en 0 o con filas sin contabilizar.
        DB::table('import_logs')->update(['status' => 'fallida']);
        DB::table('import_logs')
            ->where('total_rows', '>', 0)
            ->whereRaw('imported_rows + skipped_rows >= total_rows')
            ->update(['status' => 'completada']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
