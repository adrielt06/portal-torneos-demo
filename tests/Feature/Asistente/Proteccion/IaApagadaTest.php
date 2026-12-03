<?php

namespace Tests\Feature\Asistente\Proteccion;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 47 y 48 de docs/contratos/asistente-proteccion.md (sección 8: el sitio con la IA apagada, puerta 4).
 *
 * Criterio 48: aquí se comprueba lo que se puede sin navegador (el recorrido completo sin JavaScript: las respuestas
 * guardadas están en el HTML que entrega el servidor, dentro de <details>). Los «errores de consola de JavaScript»
 * necesitan un navegador y quedan sin automatizar (se informa).
 */
class IaApagadaTest extends CasoDeProteccion
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function losCuatroEstados(): array
    {
        return [
            'ASISTENTE_HABILITADO=false' => ['variable_apagada'],
            'apagado manual' => ['apagado_manual'],
            'apagado por clave' => ['apagado_por_clave'],
            'disyuntor abierto' => ['disyuntor_abierto'],
        ];
    }

    private function dejarNoDisponible(string $estado): void
    {
        switch ($estado) {
            case 'variable_apagada':
                $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
                break;
            case 'apagado_manual':
                $this->fijarEstado(['apagado_manual' => true]);
                break;
            case 'apagado_por_clave':
                $this->fijarEstado(['apagado_por_clave' => true]);
                break;
            case 'disyuntor_abierto':
                $this->abrirDisyuntor(180);
                break;
        }
    }

    /**
     * Estado HTTP de cada ruta del recorrido de lectura.
     *
     * @return array<string, int>
     */
    private function estadosDeLasRutas(User $jugador): array
    {
        $rutas = [
            'GET /salud' => ['/salud', null],
            'GET /estado' => ['/estado', null],
            'GET /torneos' => ['/torneos', null],
            'GET /torneos/{copa} sin sesión' => ['/torneos/'.self::COPA, null],
            'GET /torneos/{copa} con sesión' => ['/torneos/'.self::COPA, $jugador],
            'GET /torneos/{liga} con sesión' => ['/torneos/'.self::LIGA, $jugador],
            'GET /torneos/{cartas} sin sesión' => ['/torneos/'.self::CARTAS, null],
            'reglamento vigente de la copa' => ['/torneos/'.self::COPA.'/reglamento/1', null],
            'reglamento vigente de la liga (v2)' => ['/torneos/'.self::LIGA.'/reglamento/2', null],
            'reglamento anterior de la liga (v1)' => ['/torneos/'.self::LIGA.'/reglamento/1', null],
            'GET /registro' => ['/registro', null],
            'GET /ingreso' => ['/ingreso', null],
        ];
        $estados = [];
        foreach ($rutas as $nombre => [$ruta, $usuario]) {
            $estados[$nombre] = $this->verPagina($ruta, $usuario)->getStatusCode();
        }
        $estados['POST /salida con sesión'] = $this->enviarFormulario('/salida', $jugador)->getStatusCode();

        return $estados;
    }

    // ---- Criterio 47 ----

    #[DataProvider('losCuatroEstados')]
    public function test_criterio_47_con_el_asistente_no_disponible_el_sitio_funciona_igual_y_el_simulado_registra_cero_llamadas(string $estado): void
    {
        $this->archivoDeEstado();
        $jugador = $this->jugadorConsentido();
        $this->guardada(self::COPA);
        $encendido = $this->estadosDeLasRutas($jugador);
        foreach ($encendido as $ruta => $codigo) {
            $this->assertContains($codigo, [200, 302], "Punto de partida con la IA encendida: {$ruta}.");
        }

        $this->dejarNoDisponible($estado);
        $this->archivoDeEstado();
        $this->simular();
        $apagado = $this->estadosDeLasRutas($jugador);

        $this->assertSame($encendido, $apagado, 'Cada ruta responde igual que con la IA encendida.');
        $this->assertCount(0, $this->llamadas, 'Ninguna ruta de lectura llama a Cloudflare.');
    }

    #[DataProvider('losCuatroEstados')]
    public function test_criterio_47_salud_y_estado_no_muestran_el_estado_del_asistente(string $estado): void
    {
        $this->archivoDeEstado();
        $baseline = (string) $this->verPagina('/salud')->getContent();
        $this->dejarNoDisponible($estado);
        $this->archivoDeEstado();

        $salud = $this->verPagina('/salud');
        $pagina = $this->verPagina('/estado');

        $salud->assertOk();
        $this->assertSame($baseline, (string) $salud->getContent(), '/salud no cambia.');
        $this->assertSame(['estado' => 'ok'], $salud->json());
        $pagina->assertOk();
        $texto = mb_strtolower($this->textoVisible((string) $pagina->getContent()));
        foreach (['asistente', 'disyuntor', 'apagado', 'respuestas guardadas'] as $palabra) {
            $this->assertStringNotContainsString($palabra, $texto, "/estado no menciona «{$palabra}».");
        }
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 48 ----

    #[DataProvider('losCuatroEstados')]
    public function test_criterio_48_el_recorrido_completo_se_hace_sin_errores_y_las_respuestas_guardadas_se_leen_sin_javascript(string $estado): void
    {
        $this->guardada(self::COPA, ['orden' => 1, 'pregunta' => '¿Cuál es el máximo de personas MARCADORRECORRIDO?', 'respuesta' => 'El máximo es de 8 personas MARCADORRECORRIDOUNO.']);
        $this->dejarNoDisponible($estado);
        $this->sesionEnBase();
        $jugador = $this->jugadorConsentido();
        $this->simular();

        // Ingresar.
        $this->iniciarSesion($jugador)->assertRedirect('/');
        // Elegir el torneo desde la lista.
        $lista = $this->pedir('GET', '/torneos');
        $lista->assertOk();
        $this->assertSame(1, preg_match('#href=["\']([^"\']*/torneos/'.preg_quote(self::COPA, '#').')["\']#', (string) $lista->getContent(), $enlace), 'La lista enlaza al torneo.');
        $ruta = (string) parse_url(html_entity_decode($enlace[1]), PHP_URL_PATH);
        // Leer el reglamento y las respuestas guardadas.
        $pagina = $this->pedir('GET', $ruta);
        $pagina->assertOk();
        $html = (string) $pagina->getContent();
        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Artículo 2. Lista del equipo', $texto, 'El reglamento se lee completo.');
        $this->assertStringContainsString('Respuestas guardadas', $texto);
        $bloques = $this->bloquesGuardados($html);
        $this->assertCount(1, $bloques, 'La respuesta guardada está en el HTML del servidor, dentro de <details>: se lee sin JavaScript.');
        $this->assertStringContainsString('MARCADORRECORRIDOUNO', $this->textoVisible($bloques[0]));
        $this->assertDoesNotMatchRegularExpression('/<details\b[^>]*\bhidden\b/i', $bloques[0], 'El bloque no está oculto.');
        $this->assertDoesNotMatchRegularExpression('#maxlength=["\']500["\']#i', $html, 'No hay formulario del asistente.');
        $this->assertDoesNotMatchRegularExpression('#<button\b[^>]*>\s*Preguntar\s*</button>#iu', $html);
        // La versión anterior de otro torneo también se lee.
        $this->pedir('GET', '/torneos/'.self::LIGA.'/reglamento/1')->assertOk();
        $this->pedir('GET', '/torneos/'.self::LIGA.'/reglamento/2')->assertOk();
        $this->assertCount(0, $this->llamadas, 'Todo el recorrido sin llamar a Cloudflare.');
    }
}
