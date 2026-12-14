<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Anula las cookies de "recordarme" emitidas antes de limitarlas a la duración de la sesión:
     * duraban 400 días y permitían volver a ingresar sin el segundo factor. Las sesiones abiertas
     * siguen; solo deja de valer la cookie, y quien la tenía vuelve a ingresar con su contraseña.
     */
    public function up(): void
    {
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    /**
     * Reverse the migrations.
     *
     * Los tokens anulados no se pueden recuperar.
     */
    public function down(): void
    {
        //
    }
};
