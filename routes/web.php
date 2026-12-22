<?php

use App\Http\Controllers\AgenciasController;
use App\Http\Controllers\ArchivosPoceadaController;
use App\Http\Controllers\Auth\CambioDeContrasenaController;
use App\Http\Controllers\CuentasController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EntregaPremioController;
use App\Http\Controllers\ExtractoPoceadaController;
use App\Http\Controllers\InstanciaSorteoController;
use App\Http\Controllers\PantallaAjustesController;
use App\Http\Controllers\PantallaController;
use App\Http\Controllers\ParticipantesController;
use App\Http\Controllers\PremioController;
use App\Http\Controllers\PremiosDelSorteoController;
use App\Http\Controllers\SorteoController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

// La dirección del sistema abre el ingreso; con la sesión iniciada lleva al panel.
Route::get('/', [AuthenticatedSessionController::class, 'create'])->middleware('guest')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('cambiar-contrasena', [CambioDeContrasenaController::class, 'edit'])->name('contrasena.cambiar');
    Route::put('cambiar-contrasena', [CambioDeContrasenaController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('contrasena.actualizar');
});

Route::middleware(['auth', 'verified', 'contrasena.vigente'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    // Sorteos
    Route::get('sorteo', [SorteoController::class, 'index'])->name('sorteo');
    Route::get('sorteo/nuevo', [SorteoController::class, 'create'])->name('sorteo.create');
    Route::post('sorteo', [SorteoController::class, 'store'])->name('sorteo.store');
    Route::post('sorteo/{sorteo}/instancias', [InstanciaSorteoController::class, 'store'])->name('sorteo.instancias.store');

    // Instancias de Sorteo
    Route::prefix('instancias')->name('instancias.')->group(function () {
        Route::get('{instancia}', [InstanciaSorteoController::class, 'show'])->name('show');
        Route::patch('{instancia}', [InstanciaSorteoController::class, 'update'])->name('update');
        Route::delete('{instancia}', [InstanciaSorteoController::class, 'destroy'])->name('destroy');
        Route::post('{instancia}/clean', [InstanciaSorteoController::class, 'clean'])->name('clean');
        Route::post('{instancia}/cerrar', [InstanciaSorteoController::class, 'cerrar'])->name('cerrar');
        Route::get('{instancia}/extracto', [ExtractoPoceadaController::class, 'show'])->name('extracto');
        Route::post('{instancia}/premios/add', [InstanciaSorteoController::class, 'addPremio'])->name('premios.add');
        Route::delete('{instancia}/premios/remove', [InstanciaSorteoController::class, 'removePremio'])->name('premios.remove');
    });

    Route::post('api/sorteo/iniciar', [SorteoController::class, 'iniciar'])->name('api.sorteo.iniciar');
    Route::post('api/sorteo/realizar', [SorteoController::class, 'realizar'])->name('api.sorteo.realizar');
    Route::get('sorteo/list', [SorteoController::class, 'list'])->name('sorteo.list');
    Route::post('sorteo/resetear-ganadores', [SorteoController::class, 'resetearGanadores'])->name('sorteo.resetear');
    Route::get('sorteo/{sorteo}', [SorteoController::class, 'show'])->name('sorteo.show');
    Route::patch('sorteo/{sorteo}', [SorteoController::class, 'update'])->name('sorteo.update');
    Route::get('sorteo/{sorteo}/extracto-final', [ExtractoPoceadaController::class, 'final'])->name('sorteo.extracto-final');
    Route::get('sorteo/{sorteo}/premios', [PremiosDelSorteoController::class, 'edit'])->name('sorteo.premios.edit');
    Route::put('sorteo/{sorteo}/premios', [PremiosDelSorteoController::class, 'update'])->name('sorteo.premios.update');
    Route::post('sorteo/{sorteo}/toggle-status', [SorteoController::class, 'toggleStatus'])->name('sorteo.toggleStatus');
    Route::post('sorteo/{sorteo}/toggle-visibility', [SorteoController::class, 'toggleVisibility'])->name('sorteo.toggleVisibility');

    // Archivos de Poceada
    Route::post('sorteo/{sorteo}/archivos-poceada', [ArchivosPoceadaController::class, 'store'])->name('sorteo.poceada.importar');
    Route::post('importaciones/{importLog}/confirmar', [ArchivosPoceadaController::class, 'confirmar'])->name('importaciones.confirmar');
    Route::post('importaciones/{importLog}/descartar', [ArchivosPoceadaController::class, 'descartar'])->name('importaciones.descartar');
    Route::post('agencias/sincronizar', [AgenciasController::class, 'sincronizar'])->name('agencias.sincronizar');

    // Premios
    Route::get('premios', [PremioController::class, 'index'])->name('premios');
    Route::post('premios', [PremioController::class, 'store'])->name('premios.store');

    // Participantes
    Route::get('participantes', [ParticipantesController::class, 'index'])->name('participantes');
    Route::post('participantes/import', [ParticipantesController::class, 'import'])->name('participantes.import');
    Route::get('participantes/list', [ParticipantesController::class, 'list'])->name('participantes.list');
    Route::get('participantes/stats', [ParticipantesController::class, 'stats'])->name('participantes.stats');
    Route::get('participantes/logs', [ParticipantesController::class, 'logs'])->name('participantes.logs');

    // Pantalla
    Route::get('pantalla/en-vivo', [PantallaController::class, 'show'])->name('pantalla.en-vivo');
    Route::get('pantalla', [PantallaAjustesController::class, 'edit'])->name('pantalla.edit');
    Route::put('pantalla', [PantallaAjustesController::class, 'update'])->name('pantalla.update');
    Route::get('pantalla/vista-previa/{diseno}', [PantallaAjustesController::class, 'vistaPrevia'])->name('pantalla.vista-previa');

    // Entregas
    Route::post('entregas', [EntregaPremioController::class, 'store'])->name('entregas.store');
    Route::get('entregas/{entrega}/download-receipt', [EntregaPremioController::class, 'downloadReceipt'])->name('entregas.downloadReceipt');
    Route::get('entregas/{entrega}/evidencia', [EntregaPremioController::class, 'evidencia'])->name('entregas.evidencia');

    Route::middleware('can:administrar,'.User::class)->prefix('cuentas')->name('cuentas.')->group(function () {
        Route::get('/', [CuentasController::class, 'index'])->name('index');
        Route::post('/', [CuentasController::class, 'store'])->name('store');
        Route::post('{cuenta}/restablecer', [CuentasController::class, 'restablecer'])->name('restablecer');
        Route::post('{cuenta}/desactivar', [CuentasController::class, 'desactivar'])->name('desactivar');
        Route::post('{cuenta}/reactivar', [CuentasController::class, 'reactivar'])->name('reactivar');
    });
});

require __DIR__.'/settings.php';
