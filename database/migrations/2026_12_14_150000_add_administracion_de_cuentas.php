<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuentas administradas desde el panel: quién es el administrador (uno solo, el índice lo impide de
     * otro modo), qué cuentas deben cambiar la contraseña al ingresar y cuáles están desactivadas. Las
     * acciones sobre cuentas se registran en `registro_acciones` con la cuenta afectada en `cuenta_id`.
     *
     * Solo agrega columnas e índices; las cuentas existentes quedan activas y sin cambio pendiente.
     * El administrador es `admin@lotcha.local`, si existe.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('es_administrador')->default(false);
            $table->boolean('debe_cambiar_contrasena')->default(false);
            $table->timestamp('desactivada_en')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX users_un_solo_administrador ON users (es_administrador) WHERE es_administrador');

        Schema::table('registro_acciones', function (Blueprint $table) {
            $table->foreignId('cuenta_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('users')->whereRaw('lower(email) = ?', ['admin@lotcha.local'])->update(['es_administrador' => true]);
    }

    public function down(): void
    {
        Schema::table('registro_acciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cuenta_id');
        });

        DB::statement('DROP INDEX users_un_solo_administrador');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['es_administrador', 'debe_cambiar_contrasena', 'desactivada_en']);
        });
    }
};
