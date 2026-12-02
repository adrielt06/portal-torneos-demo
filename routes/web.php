<?php

use App\Http\Controllers\IngresoController;
use App\Http\Controllers\PaginasController;
use App\Http\Controllers\RegistroController;
use Illuminate\Support\Facades\Route;

// Rutas con sesión (grupo "web": cookies cifradas, sesión y CSRF). Ver bootstrap/app.php.

Route::get('/', [PaginasController::class, 'inicio'])->name('inicio');

// Con sesión iniciada, el middleware "guest" redirige a "/".
Route::middleware('guest')->group(function () {
    Route::get('/registro', [RegistroController::class, 'formulario'])->name('registro');
    Route::post('/registro', [RegistroController::class, 'guardar'])->name('registro.guardar');

    Route::get('/ingreso', [IngresoController::class, 'formulario'])->name('ingreso');
    Route::post('/ingreso', [IngresoController::class, 'guardar'])->name('ingreso.guardar');
});

// Con o sin sesión iniciada; siempre exige el token CSRF.
Route::post('/salida', [IngresoController::class, 'salir'])->name('salida');
