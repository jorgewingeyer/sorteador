<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * El extracto de Estímulo Poceada pasa a imprimir a la izquierda la firma de ESCRIBANO/A y a la derecha la de
     * DIRECCIÓN DE QUINIELA. Los firmantes ya cargados se intercambian: cada uno conserva el cargo que tenía por
     * su lugar y solo cambia de lado. No cambia el esquema ni otros datos.
     */
    public function up(): void
    {
        $this->intercambiarFirmantes();
    }

    /**
     * El intercambio se deshace repitiéndolo.
     */
    public function down(): void
    {
        $this->intercambiarFirmantes();
    }

    /**
     * En PostgreSQL y SQLite cada columna se asigna con los valores anteriores a la actualización, de modo que la
     * firma 1 y la 2 se intercambian en una sola sentencia.
     */
    private function intercambiarFirmantes(): void
    {
        DB::table('sorteos')
            ->where(fn (Builder $query) => $query
                ->whereNotNull('firmante_1_nombre')
                ->orWhereNotNull('firmante_1_cargo')
                ->orWhereNotNull('firmante_2_nombre')
                ->orWhereNotNull('firmante_2_cargo'))
            ->update([
                'firmante_1_nombre' => DB::raw('firmante_2_nombre'),
                'firmante_1_cargo' => DB::raw('firmante_2_cargo'),
                'firmante_2_nombre' => DB::raw('firmante_1_nombre'),
                'firmante_2_cargo' => DB::raw('firmante_1_cargo'),
            ]);
    }
};
