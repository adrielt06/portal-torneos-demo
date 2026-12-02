<?php

use App\Http\Controllers\EstadoController;
use App\Http\Controllers\PaginasController;
use App\Http\Controllers\SaludController;
use Illuminate\Support\Facades\Route;

// Rutas FUERA del grupo "web": sin sesión, sin cookies, sin CSRF y sin limitador de velocidad
// (ese limitador usa la caché, que está en la base). Ver bootstrap/app.php.

Route::get('/salud', SaludController::class)->name('salud');
Route::get('/estado', EstadoController::class)->name('estado');
Route::get('/reglas-de-uso', [PaginasController::class, 'reglas'])->name('reglas');
