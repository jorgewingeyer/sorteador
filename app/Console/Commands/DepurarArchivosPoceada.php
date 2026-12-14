<?php

namespace App\Console\Commands;

use App\Actions\Sistema\DepurarArchivosPoceada as Depurar;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

/**
 * Borra del disco los .txt de las cargas de Poceada descartadas o fallidas que ya no se necesitan
 * (DepurarArchivosPoceada). No borra filas de la base.
 */
class DepurarArchivosPoceada extends Command
{
    /**
     * @var string
     */
    protected $signature = 'poceada:depurar-archivos
                            {--dry-run : Solo informa qué archivos borraría, sin borrarlos}';

    /**
     * @var string
     */
    protected $description = 'Borra del disco los archivos .txt de las cargas Poceada descartadas o fallidas que ya no se necesitan. No borra filas de la base.';

    public function handle(): int
    {
        $simular = (bool) $this->option('dry-run');
        $resultado = Depurar::execute($simular);

        if ($resultado['borrados'] === []) {
            $this->components->info('No hay archivos para borrar.');
        } else {
            $this->line($simular ? 'Se borrarían (--dry-run, no se borró nada):' : 'Se borraron:');
            $this->table(['Archivo', 'Cargas', 'Tamaño'], array_map(fn (array $archivo): array => [
                $archivo['ruta'],
                implode(', ', $archivo['cargas']),
                $this->tamano($archivo['bytes']),
            ], $resultado['borrados']));
        }

        if ($resultado['conservados'] !== []) {
            $this->line('Se conservan:');
            $this->table(['Archivo', 'Cargas', 'Motivo'], array_map(fn (array $archivo): array => [
                $archivo['ruta'],
                implode(', ', $archivo['cargas']),
                wordwrap($archivo['motivo'], 70, "\n", true),
            ], $resultado['conservados']));
        }

        if ($resultado['borrados'] !== []) {
            $this->line(($simular ? 'Se liberarían ' : 'Espacio liberado: ').$this->tamano($resultado['bytes_liberados']).'.');
        }

        $this->line('No se borró ninguna fila de la base.');

        return self::SUCCESS;
    }

    private function tamano(int $bytes): string
    {
        return Number::fileSize($bytes, precision: 1)." ({$bytes} bytes)";
    }
}
