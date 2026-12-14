<?php

namespace Tests\Feature\Perfil;

use App\Models\Torneo;
use App\Models\User;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Amistades\CasoDeAmistades;

/**
 * Base de las pruebas de docs/contratos/perfil-e-historial.md (sección 8).
 * Reutiliza personas, torneos e inscripciones de amistades. Reloj congelado en HORA_BASE (UTC).
 */
abstract class CasoDePerfil extends CasoDeAmistades
{
    protected const RUTA_APODO = '/perfil/apodo';

    protected const OK = 'Apodo actualizado.';

    protected const SIN_CAMBIOS = 'Ese ya es tu apodo. No hubo cambios.';

    protected const INVALIDO = 'El apodo debe tener entre 3 y 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ & ~ ^';

    protected const TOMADO = 'Ese apodo ya está en uso. Elegí otro.';

    protected const AVISO_ESPERA_FUTURA = 'Después de cambiarlo vas a tener que esperar 7 días para volver a hacerlo.';

    protected const VACIO = 'Todavía no participaste en ningún torneo.';

    protected function mensajeBloqueo(string $torneo, int $dias, string $fecha): string
    {
        return "No podés cambiar tu apodo: estás inscripto en {$torneo} y su reglamento permitía cambiarlo hasta {$dias} días antes del inicio. El plazo venció el {$fecha} a las 00:00 (hora de Argentina).";
    }

    /** $hora es la hora de Argentina (UTC-3, sin horario de verano). */
    protected function mensajeEspera(string $fecha, string $hora): string
    {
        return "Cambiaste tu apodo hace poco. Podés volver a cambiarlo desde el {$fecha} a las {$hora} (hora de Argentina).";
    }

    // ---- Pedidos ----

    /** Mueve el reloj (UTC) y descarta las sesiones, que con el salto quedarían vencidas. */
    protected function irA(string $momento): void
    {
        $this->congelar($momento);
        $this->olvidarSesiones();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function cambiar(User $usuario, mixed $apodo, array $extra = []): TestResponse
    {
        $this->como($usuario);

        return $this->accion(self::RUTA_APODO, ['apodo' => $apodo] + $extra);
    }

    protected function perfilDe(User $usuario): string
    {
        $this->como($usuario);
        $respuesta = $this->pagina('/perfil');
        $this->assertSame(200, $respuesta->getStatusCode(), 'GET /perfil con sesión');

        return (string) $respuesta->getContent();
    }

    protected function assertCambiado(User $usuario, string $nuevo): void
    {
        $this->assertExito($this->cambiar($usuario, $nuevo), '/perfil', self::OK);
        $this->assertSame($nuevo, $this->apodoDe($usuario));
    }

    protected function assertBloqueado(TestResponse $respuesta, string $torneo, int $dias, string $fecha): void
    {
        $this->assertConflicto($respuesta, 'apodo_bloqueado');
        $this->assertStringContainsString($this->mensajeBloqueo($torneo, $dias, $fecha), $this->textoVisible((string) $respuesta->getContent()));
    }

    protected function assertEnEspera(TestResponse $respuesta, string $fecha, string $hora): void
    {
        $this->assertConflicto($respuesta, 'apodo_espera');
        $this->assertStringContainsString($this->mensajeEspera($fecha, $hora), $this->textoVisible((string) $respuesta->getContent()));
    }

    // ---- Base ----

    protected function apodoDe(User $usuario): string
    {
        return (string) DB::table('users')->where('id', $usuario->id)->value('apodo');
    }

    /** users.apodo_cambiado_en en UTC (Y-m-d H:i:s) o null. */
    protected function cambiadoEn(User $usuario): ?string
    {
        $valor = DB::table('users')->where('id', $usuario->id)->value('apodo_cambiado_en');

        return $valor === null ? null : Carbon::parse($valor)->utc()->format('Y-m-d H:i:s');
    }

    protected function fotoDeCuenta(User $usuario): string
    {
        return (string) json_encode(DB::table('users')->where('id', $usuario->id)->first(['apodo', 'correo', 'rol', 'password', 'apodo_cambiado_en']));
    }

    /**
     * @param  array<string, mixed>  $opciones  Las de torneo().
     */
    protected function torneoConPlazo(?int $dias, string $inicio, string $nombre, array $opciones = []): Torneo
    {
        $torneo = $this->torneo($opciones + ['inicio' => $inicio]);
        DB::table('torneos')->where('id', $torneo->id)->update(['dias_limite_apodo' => $dias, 'nombre' => $nombre]);

        return $torneo->refresh();
    }

    protected function dentroDe(int $dias): string
    {
        return $this->ahora()->addDays($dias)->toDateString();
    }

    // ---- HTML ----

    protected function dom(string $html): DOMDocument
    {
        $documento = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        return $documento;
    }

    /** Texto visible del contenido principal (sin cabecera ni menú). */
    protected function textoPrincipal(string $html): string
    {
        $d = $this->dom($html);
        $main = $d->getElementsByTagName('main')->item(0);
        $this->assertNotNull($main, 'La página tiene un contenido principal (main)');

        return $this->textoVisible((string) $d->saveHTML($main));
    }

    protected function textoDeCabecera(string $html): string
    {
        $d = $this->dom($html);
        $cabecera = $d->getElementsByTagName('header')->item(0);
        $this->assertNotNull($cabecera, 'La página tiene cabecera (header)');

        return $this->textoVisible((string) $d->saveHTML($cabecera));
    }

    /**
     * @return list<DOMElement> formularios cuyo destino coincide con el patrón (sobre la ruta).
     */
    protected function formularios(string $html, string $patron): array
    {
        $lista = [];
        foreach ($this->dom($html)->getElementsByTagName('form') as $formulario) {
            if (preg_match($patron, (string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH)) === 1) {
                $lista[] = $formulario;
            }
        }

        return $lista;
    }

    protected function assertConFormulario(string $html): void
    {
        $this->assertCount(1, $this->formularios($html, '#^/perfil/apodo$#'), 'Está el formulario de cambio de apodo');
    }

    protected function assertSinFormulario(string $html, string $estado, string $mensaje): void
    {
        $this->assertCount(0, $this->formularios($html, '#^/perfil/apodo$#'), 'No se muestra el formulario de apodo');
        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']'.$estado.'["\']/', $html);
        $this->assertStringContainsString($mensaje, $this->textoVisible($html));
    }

    protected function valorDelCampoApodo(string $html): ?string
    {
        foreach ($this->dom($html)->getElementsByTagName('input') as $campo) {
            if ($campo->getAttribute('name') === 'apodo') {
                return $campo->getAttribute('value');
            }
        }

        return null;
    }

    /**
     * Filas del historial en el orden de la página: cada una se reconoce por su enlace a /torneos/{slug}.
     * La fila es el tr, li o article que lo contiene o, si no hay, el bloque más grande con ese único enlace.
     *
     * @return list<array{slug: string, texto: string}>
     */
    protected function filasDelHistorial(string $html): array
    {
        $d = $this->dom($html);
        $main = $d->getElementsByTagName('main')->item(0);
        $this->assertNotNull($main, 'La página tiene un contenido principal (main)');
        $slugDe = fn (DOMElement $a): ?string => preg_match('#^/torneos/([a-z0-9-]+)$#', (string) parse_url($a->getAttribute('href'), PHP_URL_PATH), $m) === 1 ? $m[1] : null;
        $enlacesEn = fn (DOMElement $e): int => count(array_filter(iterator_to_array($e->getElementsByTagName('a')), fn (DOMElement $a) => $slugDe($a) !== null));

        $filas = [];
        foreach ($main->getElementsByTagName('a') as $enlace) {
            $slug = $slugDe($enlace);
            if ($slug === null) {
                continue;
            }
            $fila = $enlace;
            while (! in_array($fila->tagName, ['tr', 'li', 'article'], true)
                && $fila->parentNode instanceof DOMElement
                && $fila->parentNode !== $main
                && $enlacesEn($fila->parentNode) === 1) {
                $fila = $fila->parentNode;
            }
            $filas[] = ['slug' => $slug, 'texto' => $this->textoVisible((string) $d->saveHTML($fila))];
        }

        return $filas;
    }

    protected function filaDe(string $html, Torneo $torneo): string
    {
        $filas = array_values(array_filter($this->filasDelHistorial($html), fn ($f) => $f['slug'] === $torneo->slug));
        $this->assertCount(1, $filas, "El historial tiene una fila del torneo {$torneo->slug}");

        return $filas[0]['texto'];
    }
}
