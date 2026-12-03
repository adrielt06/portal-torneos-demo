<?php

namespace App\Limites;

use Illuminate\Http\Request;

/**
 * Límite por IP (D-080; contrato sesion.md, 7.1 y reglamentos-y-asistente.md, 4.2 paso 7).
 *
 * Usa los contadores atómicos de ventana fija de App\Limites\Contador (misma tabla de la caché de
 * Laravel, una sola sentencia por intento): con pedidos simultáneos pasan exactamente los del tope.
 * La IP nunca se guarda ni se registra: solo existe como un HMAC en la clave del contador, que vence
 * al cerrar la ventana (un minuto en registro e ingreso, una hora en el asistente).
 */
final class LimiteIp
{
    public const VENTANA_SESION = 60;

    public const VENTANA_ASISTENTE = 3600;

    public const MAXIMO_SESION = 10;

    public const MAXIMO_ASISTENTE = 30;

    public function __construct(private Contador $contador) {}

    /**
     * Cuenta el pedido en el contador de la IP de `registro` o `ingreso` (contadores separados).
     *
     * @param  string  $ruta  `registro` o `ingreso`.
     * @return Conteo|null null si pasa; el conteo (con los segundos que faltan) si lo supera.
     */
    public function contarSesion(Request $request, string $ruta): ?Conteo
    {
        return $this->contar(
            'sesion:'.$ruta,
            $request,
            self::VENTANA_SESION,
            self::tope(config('demo.limites_ip.sesion_minuto'), self::MAXIMO_SESION),
        );
    }

    /** Cuenta el pedido en el contador de la IP del asistente (todas las cuentas comparten el de su IP). */
    public function contarAsistente(Request $request): ?Conteo
    {
        return $this->contar(
            'asistente',
            $request,
            self::VENTANA_ASISTENTE,
            self::tope(config('demo.limites_ip.asistente_hora'), self::MAXIMO_ASISTENTE),
        );
    }

    /**
     * IP del visitante: `CF-Connecting-IP` si es una dirección IPv4 o IPv6 válida; si no, la del pedido.
     * Sin intermediarios de confianza configurados, `$request->ip()` es la dirección de la conexión.
     */
    public static function ipDe(Request $request): string
    {
        $cabecera = $request->headers->get('CF-Connecting-IP');

        if (is_string($cabecera) && filter_var($cabecera, FILTER_VALIDATE_IP) !== false) {
            return $cabecera;
        }

        return (string) $request->ip();
    }

    /** Mensaje del 429 de registro e ingreso: en segundos, o en minutos (hacia arriba) si faltan más de 60. */
    public static function mensajeSesion(int $segundos): string
    {
        $segundos = max(1, $segundos);
        $espera = $segundos > 60 ? ((int) ceil($segundos / 60)).' minutos' : $segundos.' segundos';

        return "Hiciste demasiados intentos desde tu conexión. Probá de nuevo en {$espera}.";
    }

    /** Mensaje del 429 `limite_ip` del asistente (en minutos, hacia arriba). */
    public static function mensajeAsistente(int $segundos): string
    {
        $minutos = max(1, (int) ceil($segundos / 60));

        return "Hiciste demasiadas consultas desde tu conexión en esta hora. Probá de nuevo en {$minutos} minutos. Podés leer el reglamento.";
    }

    /**
     * Tope efectivo = el menor entre la variable y el máximo. Ausente o vacía: el máximo.
     * Negativa o no entera: 0 (se bloquea todo).
     */
    public static function tope(mixed $crudo, int $maximo): int
    {
        if ($crudo === null || $crudo === '') {
            return $maximo;
        }

        if (is_int($crudo)) {
            $crudo = (string) $crudo;
        }

        // Solo dígitos: "-1", "2.5", "abc", " 3" o un booleano valen 0.
        if (! is_string($crudo) || ! ctype_digit($crudo)) {
            return 0;
        }

        return min((int) $crudo, $maximo);
    }

    /**
     * Clave del contador: HMAC de la IP (en forma canónica, así dos escrituras de la misma dirección
     * comparten contador) con una clave derivada de APP_KEY distinta de la del correo.
     */
    public static function claveContador(string $ambito, string $ip): string
    {
        $binaria = @inet_pton($ip);
        $canonica = $binaria === false ? $ip : bin2hex($binaria);
        $derivada = hash_hmac('sha256', 'limite-ip', (string) config('app.key'));

        return 'limite:ip:'.$ambito.':'.hash_hmac('sha256', $canonica, $derivada);
    }

    private function contar(string $ambito, Request $request, int $ventana, int $tope): ?Conteo
    {
        $conteo = $this->contador->sumar(self::claveContador($ambito, self::ipDe($request)), $ventana);

        return $conteo->supera($tope) ? $conteo : null;
    }
}
