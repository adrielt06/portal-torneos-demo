<?php

namespace App\Http\Controllers;

use App\Publicaciones\LecturaPublica;
use Illuminate\View\View;

/**
 * Páginas públicas de noticias y calendario (contrato publicaciones.md, R-PU-01 y R-PU-02). Sin sesión
 * obligatoria, sin límite propio, sin llamadas a la IA. Los parámetros de la dirección se ignoran.
 */
class PublicacionesController extends Controller
{
    /** GET /noticias. Vista `noticias`: noticias (lista de titulo, texto, fecha dd/mm/aaaa). */
    public function noticias(): View
    {
        return view('noticias', ['noticias' => LecturaPublica::noticias()]);
    }

    /** GET /calendario. Vista `calendario`: proximos (lista de mes e items) y pasados (lista de items). */
    public function calendario(): View
    {
        return view('calendario', LecturaPublica::calendario());
    }
}
