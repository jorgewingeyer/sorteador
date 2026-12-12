<?php

use App\Actions\Poceada\ImportarArchivoPoceada;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('reads the issuer sample', function () {
    Storage::fake('local');

    $ruta = base_path('doc/poceada/AQP02393.txt');
    $archivo = new UploadedFile($ruta, 'AQP02393.txt', 'text/plain', null, true);

    $import = ImportarArchivoPoceada::execute($archivo, sorteoPoceada())->refresh();

    expect($import->total_rows)->toBe(234703)
        ->and($import->resumen)->toMatchArray(['anulados' => 61, 'reimpresos' => 47, 'errores' => 0, 'repetidos' => 0, 'tickets' => 234642])
        ->and(array_keys($import->resumen['por_fecha']))->toBe(['2026-12-07', '2026-12-09', '2026-12-10']);
})->skip(fn () => ! is_file(base_path('doc/poceada/AQP02393.txt')), 'Falta doc/poceada/AQP02393.txt.')->group('muestra');
