<?php

use App\Http\Controllers\PantallaController;
use Illuminate\Support\Facades\Route;

// Sin sesión: las pantallas la consultan cada segundo.
Route::get('pantalla', [PantallaController::class, 'estado'])->name('api.pantalla');
