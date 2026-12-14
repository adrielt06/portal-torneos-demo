<?php

namespace App\Amistades;

use App\Excepciones\FallaDeBase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Lo común de los controladores que terminan en la página /amigos (amistades y bloqueos):
 * armar la página, responder errores (302 con mensaje, o la misma página con el estado) y registrar el evento.
 *
 * Variables de la vista amistades.index: amigos, recibidas, enviadas, bloqueados (listas de
 * ['id' => número de la fila, 'apodo' => ...]; en amigos y recibidas además 'equipos_compartidos' =>
 * list<string> de nombres de torneos con inscripción activa compartida que aún no empezó), codigoAmigo (el propio), error (null o
 * ['codigo' => data-error, 'mensaje' => ...]), aviso (null o texto para data-aviso) y anterior
 * (valores escritos: apodo, codigo).
 */
trait ConPaginaDeAmigos
{
    /**
     * @param  array{codigo: string, mensaje: string}|null  $error
     * @param  array<string, string>  $anterior
     */
    private function vistaAmigos(int $yo, ?array $error = null, ?string $aviso = null, array $anterior = []): View
    {
        return view('amistades.index', ListasAmigos::para($yo) + [
            'codigoAmigo' => CodigoAmigo::de($yo),
            'error' => $error,
            'aviso' => $aviso,
            'anterior' => $anterior,
        ]);
    }

    /**
     * @param  array<string, string>  $anterior
     */
    private function responderError(int $yo, ErrorDeRegla $e, array $anterior = []): Response|RedirectResponse
    {
        if ($e->redirige()) {
            return redirect('/amigos')->with('error', $e->paraPagina())->with('anterior', $anterior);
        }

        return response($this->vistaAmigos($yo, $e->paraPagina(), null, $anterior)->render(), $e->http, $e->cabeceras);
    }

    /**
     * Cuenta el pedido en el límite de acciones (60 por hora y por cuenta), valida el número de la ruta,
     * ejecuta la operación, registra el evento y responde. La operación devuelve [aviso, motivo|null].
     *
     * @param  callable(int, int): array{0: string, 1: string|null}  $operacion
     */
    private function accionSobreFila(Request $request, string $accion, string $numero, callable $operacion): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();

        $segundos = Ayudas::limite('limite:amigos_accion:'.$yo, 60);
        if ($segundos !== null) {
            Bitacora::amistad($accion, 'bloqueado', 'limite_usuario', $yo);

            return $this->responderError($yo, ErrorDeRegla::limite($segundos));
        }

        try {
            $id = Ayudas::id($numero) ?? abort(404);
            [$aviso, $motivo] = $operacion($id, $yo);
        } catch (ErrorDeRegla $e) {
            Bitacora::amistad($accion, $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo);

            return $this->responderError($yo, $e);
        } catch (HttpException $e) {
            Bitacora::amistad($accion, 'rechazado', 'no_encontrado', $yo);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                Bitacora::amistad($accion, 'fallido', 'base', $yo);
            }

            throw $e;
        }

        Bitacora::amistad($accion, 'ok', $motivo, $yo);

        return redirect('/amigos')->with('aviso', $aviso);
    }
}
