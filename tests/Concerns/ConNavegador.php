<?php

namespace Tests\Concerns;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use Tests\Support\Textos;

/**
 * Pedidos de prueba de dos estilos:
 * - enviar(): una sesión nueva en memoria por pedido, con el _token "x" (la forma corta del contrato de la ficha);
 * - pedir() y enviarConGalleta(): un navegador falso con cookies reales, para probar la sesión guardada en la base.
 */
trait ConNavegador
{
    /** Cookies tal como las mandó el servidor (cifradas). @var array<string, string> */
    protected array $galleta = [];

    /** @var array<string, string> */
    protected array $cabecerasPorDefecto = [];

    /** @var array<string, string> */
    protected array $servidorPorDefecto = [];

    /**
     * Límite por IP (D-080): salvo que la prueba fije la IP (encabezado CF-Connecting-IP o REMOTE_ADDR),
     * cada pedido sale de una IP distinta para que las pruebas con muchos pedidos no choquen con el tope.
     * Las pruebas del límite lo ponen en false.
     */
    protected bool $ipAutomatica = true;

    private static int $contadorDeIp = 0;

    /**
     * IP ficticia (rango privado) que no se repite en el proceso.
     */
    protected function ipNueva(): string
    {
        return long2ip(0x0A000000 + 1 + (++self::$contadorDeIp));
    }

    /**
     * @param  array<string, string>  $cabeceras
     * @param  array<string, string>  $servidor
     * @return array<string, string>
     */
    private function conIpAutomatica(array $cabeceras, array $servidor): array
    {
        if (! $this->ipAutomatica || isset($servidor['REMOTE_ADDR'])) {
            return $cabeceras;
        }
        foreach (array_keys($cabeceras) as $nombre) {
            if (strcasecmp((string) $nombre, 'CF-Connecting-IP') === 0) {
                return $cabeceras;
            }
        }

        return $cabeceras + ['CF-Connecting-IP' => $this->ipNueva()];
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosRegistro(array $cambios = []): array
    {
        $datos = array_merge([
            'apodo' => 'Jugadora Ficticia',
            'correo' => 'jugadora.ficticia@ejemplo.test',
            'fecha_nacimiento' => '1990-05-17',
            'contrasena' => Textos::CLAVE_USUARIO,
            'contrasena_confirmation' => Textos::CLAVE_USUARIO,
            'acepta_reglas' => '1',
        ], $cambios);

        if (array_key_exists('contrasena', $cambios) && ! array_key_exists('contrasena_confirmation', $cambios)) {
            $datos['contrasena_confirmation'] = $cambios['contrasena'];
        }

        return $datos;
    }

    /**
     * POST con una sesión nueva en memoria y el token "x". Cada llamada es una persona distinta.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $sesion
     * @param  array<string, string>  $cabeceras
     * @param  array<string, string>  $servidor
     */
    protected function enviar(string $ruta, array $datos = [], array $sesion = [], array $cabeceras = [], array $servidor = []): TestResponse
    {
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver'); // el guardia del pedido anterior (con su usuario) no se reutiliza
        $this->app->forgetInstance('redirect'); // el redirector guarda la sesión del pedido anterior
        Facade::clearResolvedInstances();
        $this->defaultHeaders = $this->conIpAutomatica($cabeceras, $servidor);
        $this->serverVariables = $servidor;
        $this->withSession(['_token' => 'x'] + $sesion);

        return $this->post($ruta, $datos + ['_token' => 'x']);
    }

    /**
     * Usa la sesión guardada en PostgreSQL (como en producción) en vez de la de memoria.
     * Va al principio de la prueba, antes de cualquier pedido.
     */
    protected function sesionEnBase(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $this->app->forgetInstance('session.store');
        $this->app->make('session')->forgetDrivers();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver'); // el guardia del pedido anterior (con su usuario) no se reutiliza
        $this->app->forgetInstance('redirect'); // el redirector guarda la sesión del pedido anterior
        Facade::clearResolvedInstances();
    }

    /**
     * Pedido con las cookies del navegador falso; guarda las que el servidor mande.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     * @param  array<string, string>  $servidor
     */
    protected function pedir(string $metodo, string $ruta, array $datos = [], array $cabeceras = [], array $servidor = []): TestResponse
    {
        // Un pedido nuevo no hereda lo que quedó en memoria del anterior (ni el manejador de sesión con su "exists").
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->make('session.store')->flush();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver'); // el guardia del pedido anterior (con su usuario) no se reutiliza
        $this->app->forgetInstance('redirect'); // el redirector guarda la sesión del pedido anterior
        Facade::clearResolvedInstances();
        $this->unencryptedCookies = $this->galleta;
        $this->defaultCookies = [];
        $this->serverVariables = $servidor + $this->servidorPorDefecto;
        $this->defaultHeaders = $this->conIpAutomatica($cabeceras + $this->cabecerasPorDefecto, $this->serverVariables);

        $respuesta = $metodo === 'GET' ? $this->get($ruta) : $this->post($ruta, $datos);

        foreach ($respuesta->baseResponse->headers->getCookies() as $cookie) {
            $vencida = $cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < Carbon::now()->getTimestamp();
            if ($vencida || $cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->galleta[$cookie->getName()]);
            } else {
                $this->galleta[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $respuesta;
    }

    /**
     * Carga una página con formulario y devuelve su _token (hace falta una sesión con la misma cookie).
     */
    protected function obtenerToken(): string
    {
        foreach (['/', '/ingreso', '/registro'] as $pagina) {
            $token = $this->tokenDe((string) $this->pedir('GET', $pagina)->getContent());
            if ($token !== null) {
                return $token;
            }
        }

        $this->fail('Ninguna página trae un formulario con el campo _token.');
    }

    protected function tokenDe(string $html): ?string
    {
        $patrones = [
            '/<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']/i',
            '/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']_token["\']/i',
            '/<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']/i',
        ];
        foreach ($patrones as $patron) {
            if (preg_match($patron, $html, $coincidencia) === 1) {
                return html_entity_decode($coincidencia[1]);
            }
        }

        return null;
    }

    /**
     * Pide el formulario (cookie y token reales) y manda el POST.
     *
     * @param  array<string, mixed>  $datos
     */
    protected function enviarConGalleta(string $ruta, array $datos = []): TestResponse
    {
        $token = $this->obtenerToken();

        return $this->pedir('POST', $ruta, $datos + ['_token' => $token]);
    }

    protected function iniciarSesion(User $usuario, string $clave = UserFactory::CLAVE_DE_PRUEBA): TestResponse
    {
        return $this->enviarConGalleta('/ingreso', ['correo' => $usuario->correo, 'contrasena' => $clave]);
    }

    /**
     * Identificador de la sesión que lleva la cookie (descifrada).
     */
    protected function idDeSesion(?string $valorDeCookie = null): ?string
    {
        $valorDeCookie ??= $this->galleta[config('session.cookie')] ?? null;
        if ($valorDeCookie === null) {
            return null;
        }

        return CookieValuePrefix::remove($this->app->make('encrypter')->decrypt($valorDeCookie, false));
    }

    protected function nombreDeCookieDeSesion(): string
    {
        return (string) config('session.cookie');
    }

    /**
     * Ruta (sin dominio) a la que redirige una respuesta.
     */
    protected function rutaDe(TestResponse $respuesta): ?string
    {
        $destino = $respuesta->headers->get('Location');

        if ($destino === null) {
            return null;
        }
        $ruta = (string) parse_url($destino, PHP_URL_PATH);

        return $ruta === '' ? '/' : $ruta;
    }

    /**
     * Errores de validación de la sesión en memoria: campo => mensajes.
     *
     * @return array<string, list<string>>
     */
    protected function erroresDe(): array
    {
        $bolsa = $this->app->make('session')->get('errors');

        if ($bolsa === null) {
            return [];
        }
        // Con la serialización JSON la sesión guarda [bolsa => ['format' => ..., 'messages' => [campo => mensajes]]].
        if (is_array($bolsa)) {
            return $bolsa['default']['messages'] ?? [];
        }

        return $bolsa->getBag('default')->toArray();
    }

    /**
     * Todos los mensajes de error, sin importar el campo.
     *
     * @return list<string>
     */
    protected function mensajesDeError(): array
    {
        return array_merge([], ...array_values($this->erroresDe()));
    }

    /**
     * Cuántos segundos dice Retry-After.
     */
    protected function reintentoEn(TestResponse $respuesta): int
    {
        return (int) $respuesta->headers->get('Retry-After');
    }
}
