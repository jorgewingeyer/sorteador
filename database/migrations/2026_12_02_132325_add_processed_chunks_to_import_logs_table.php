<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda qué bloques del CSV ya se procesaron, para no contar dos veces un bloque repetido.
     */
    public function up(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->json('processed_chunks')->nullable()->after('skipped_rows');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->dropColumn('processed_chunks');
        });
    }
};
