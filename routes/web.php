<?php

use App\Http\Controllers\Admin\AsistenteController;
use App\Http\Controllers\Admin\PruebaIaController;
use App\Http\Controllers\Admin\PublicacionesAdminController;
use App\Http\Controllers\Admin\TorneosAdminController;
use App\Http\Controllers\AmistadesController;
use App\Http\Controllers\BloqueosController;
use App\Http\Controllers\ConsentimientoController;
use App\Http\Controllers\ConsultaAsistenteController;
use App\Http\Controllers\IngresoController;
use App\Http\Controllers\InscripcionesController;
use App\Http\Controllers\PaginasController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PublicacionesController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\TorneosController;
use App\Http\Middleware\SoloAdministrador;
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

// Torneos y reglamentos: se leen sin sesión (grupo web). Ninguna página GET llama a la IA.
Route::get('/torneos', [TorneosController::class, 'index'])->name('torneos.index');
Route::get('/torneos/{slug}', [TorneosController::class, 'mostrar'])->name('torneos.mostrar');
Route::get('/torneos/{slug}/reglamento/{version}', [TorneosController::class, 'reglamento'])->name('torneos.reglamento');

// Noticias y calendario (contrato publicaciones.md): se leen sin sesión. Ninguna llama a la IA.
Route::get('/noticias', [PublicacionesController::class, 'noticias'])->name('noticias');
Route::get('/calendario', [PublicacionesController::class, 'calendario'])->name('calendario');

// Consentimiento del asistente: exige sesión (sin sesión, 302 a /ingreso).
Route::middleware('auth')->group(function () {
    Route::get('/asistente/consentimiento', [ConsentimientoController::class, 'formulario'])->name('asistente.consentimiento');
    Route::post('/asistente/consentimiento', [ConsentimientoController::class, 'guardar'])->name('asistente.consentimiento.guardar');
});

// Amistades, bloqueos e inscripción de equipos (contrato amistades-e-inscripcion.md). Páginas Blade, no una API.
// Sin sesión: GET responde 302 a /ingreso y POST pasa antes por el token CSRF (419) y después responde 302 a /ingreso.
// Los números de fila ({amistad}, {bloqueo}, {inscripcion}) se validan en el controlador, después de contar el límite.
Route::middleware('auth')->group(function () {
    Route::get('/amigos', [AmistadesController::class, 'index'])->name('amigos');
    Route::post('/amigos/solicitudes', [AmistadesController::class, 'enviar'])->name('amigos.enviar');
    Route::post('/amigos/solicitudes/{amistad}/aceptar', [AmistadesController::class, 'aceptar'])->name('amigos.aceptar');
    Route::post('/amigos/solicitudes/{amistad}/rechazar', [AmistadesController::class, 'rechazar'])->name('amigos.rechazar');
    Route::post('/amigos/solicitudes/{amistad}/cancelar', [AmistadesController::class, 'cancelar'])->name('amigos.cancelar');
    Route::post('/amigos/{amistad}/eliminar', [AmistadesController::class, 'eliminar'])->name('amigos.eliminar');

    Route::post('/amigos/solicitudes/{amistad}/bloquear', [BloqueosController::class, 'desdeSolicitud'])->name('amigos.bloquear.solicitud');
    Route::post('/amigos/{amistad}/bloquear', [BloqueosController::class, 'desdeAmistad'])->name('amigos.bloquear.amistad');
    Route::post('/amigos/bloqueos/{bloqueo}/desbloquear', [BloqueosController::class, 'desbloquear'])->name('amigos.desbloquear');

    Route::get('/torneos/{slug}/inscripcion', [InscripcionesController::class, 'formulario'])->name('inscripcion');
    Route::post('/torneos/{slug}/inscripcion', [InscripcionesController::class, 'crear'])->name('inscripcion.crear');
    Route::get('/mis-inscripciones', [InscripcionesController::class, 'mis'])->name('inscripciones.mis');
    Route::post('/inscripciones/{inscripcion}/baja', [InscripcionesController::class, 'baja'])->name('inscripcion.baja');
    Route::post('/inscripciones/{inscripcion}/salir', [InscripcionesController::class, 'salir'])->name('inscripcion.salir');
});

// Perfil e historial (contrato perfil-e-historial.md). Ninguna ruta recibe un identificador de persona.
Route::middleware('auth')->group(function () {
    Route::get('/perfil', [PerfilController::class, 'mostrar'])->name('perfil');
    Route::post('/perfil/apodo', [PerfilController::class, 'cambiarApodo'])->name('perfil.apodo');
});

// Consulta al asistente (JSON). Sin middleware "auth": la falta de sesión es un 401 JSON, no una
// redirección. El orden de los pasos (CSRF, sesión, configuración, ...) está en el controlador.
Route::post('/asistente/consultas', [ConsultaAsistenteController::class, 'crear'])->name('asistente.consultas');

// Prueba temporal de la IA. El 404 con el interruptor apagado lo da el middleware global
// PruebaIaHabilitada (corre antes que la sesión); acá se exige sesión y rol administrador.
Route::middleware(['auth', SoloAdministrador::class])->prefix('admin')->group(function () {
    Route::get('/prueba-ia', [PruebaIaController::class, 'mostrar'])->name('admin.prueba-ia');
    Route::post('/prueba-ia', [PruebaIaController::class, 'ejecutar'])->name('admin.prueba-ia.ejecutar');

    // Interruptor manual del asistente (contrato asistente-proteccion.md, 3.5). Formularios Blade con CSRF.
    Route::get('/asistente', [AsistenteController::class, 'mostrar'])->name('admin.asistente');
    Route::post('/asistente/apagar', [AsistenteController::class, 'apagar'])->name('admin.asistente.apagar');
    Route::post('/asistente/encender', [AsistenteController::class, 'encender'])->name('admin.asistente.encender');

    // Panel del administrador de torneos (contrato panel-administrador.md). Sin restricciones de patrón en las
    // rutas: {slug} y {inscripcion} se validan en el controlador, después de contar el pedido en el límite (RN-PA-08).
    Route::get('/torneos', [TorneosAdminController::class, 'index'])->name('admin.torneos');
    Route::get('/torneos/nuevo', [TorneosAdminController::class, 'nuevo'])->name('admin.torneos.nuevo');
    Route::post('/torneos', [TorneosAdminController::class, 'crear'])->name('admin.torneos.crear');
    Route::get('/torneos/{slug}/editar', [TorneosAdminController::class, 'editarFormulario'])->name('admin.torneos.editar');
    Route::post('/torneos/{slug}/editar', [TorneosAdminController::class, 'editar'])->name('admin.torneos.editar.guardar');
    Route::get('/torneos/{slug}/inscriptos', [TorneosAdminController::class, 'inscriptos'])->name('admin.torneos.inscriptos');
    Route::post('/torneos/{slug}/cancelar', [TorneosAdminController::class, 'cancelar'])->name('admin.torneos.cancelar');
    Route::post('/torneos/{slug}/inscripciones/{inscripcion}/descalificar', [TorneosAdminController::class, 'descalificar'])->name('admin.torneos.descalificar');
    Route::get('/torneos/{slug}/reglamento', [TorneosAdminController::class, 'reglamentoFormulario'])->name('admin.torneos.reglamento');
    Route::post('/torneos/{slug}/reglamento/vista-previa', [TorneosAdminController::class, 'vistaPrevia'])->name('admin.torneos.reglamento.vista-previa');
    Route::post('/torneos/{slug}/reglamento', [TorneosAdminController::class, 'guardarReglamento'])->name('admin.torneos.reglamento.guardar');
    Route::post('/torneos/{slug}/publicar', [TorneosAdminController::class, 'publicar'])->name('admin.torneos.publicar');

    // Publicaciones: noticias, eventos y avisos (contrato publicaciones.md). {id} se valida en el controlador,
    // después de contar el pedido en el límite (RN-PU-01).
    Route::get('/publicaciones', [PublicacionesAdminController::class, 'index'])->name('admin.publicaciones.index');
    Route::get('/publicaciones/nueva', [PublicacionesAdminController::class, 'nueva'])->name('admin.publicaciones.crear');
    Route::post('/publicaciones', [PublicacionesAdminController::class, 'guardar'])->name('admin.publicaciones.guardar');
    Route::get('/publicaciones/{id}/editar', [PublicacionesAdminController::class, 'editarFormulario'])->name('admin.publicaciones.editar');
    Route::post('/publicaciones/{id}/editar', [PublicacionesAdminController::class, 'actualizar'])->name('admin.publicaciones.actualizar');
    Route::post('/publicaciones/{id}/ocultar', [PublicacionesAdminController::class, 'ocultar'])->name('admin.publicaciones.ocultar');
    Route::post('/publicaciones/{id}/mostrar', [PublicacionesAdminController::class, 'mostrar'])->name('admin.publicaciones.mostrar');
});
