<?php

namespace App\Http\Controllers;

use App\Models\Torneo;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PaginasController extends Controller
{
    /**
     * Inicio: con sesión muestra el apodo y el botón "Salir".
     */
    public function inicio(): View
    {
        try {
            $torneos = Torneo::query()->whereNotNull('publicado_en')->where('estado', '!=', Torneo::ESTADO_CANCELADO)->with('reglamentoVigente')->orderBy('nombre')->get();
        } catch (\Throwable) {
            // Si la base no responde, el inicio se muestra igual, sin torneos.
            $torneos = collect();
        }

        return view('inicio', [
            'apodo' => Auth::user()?->apodo,
            'torneos' => $torneos,
        ]);
    }

    /**
     * Página fija, sin sesión ni base.
     */
    public function reglas(): Response
    {
        // Sin response(): esa función crea el Redirector, que resuelve la sesión.
        return new Response(view('reglas-de-uso', ['version' => config('demo.reglas_uso_version')])->render());
    }
}
