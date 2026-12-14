<?php

namespace Tests\Feature\Perfil;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Textos;

/**
 * Criterios 39 a 46 de sesion.md (sección 14, filtro básico de apodos) y 50 de perfil-e-historial.md.
 * Los dos formularios que guardan un apodo (POST /registro y POST /perfil/apodo) aplican la misma regla.
 * Todas las cuentas son ficticias (correos @ejemplo.test). Cada prueba parte de una base limpia, así que los topes
 * (registro: IP y sitio; perfil: 10 por hora) no se acumulan entre pruebas; cada pedido sale de una IP distinta.
 */
class FiltroDeApodosTest extends CasoDePerfil
{
    private const PROHIBIDO = 'Ese apodo no está permitido. Elegí otro.';

    private const EN_USO = 'Ese apodo ya está en uso. Elegí otro.';

    /** Lista aprobada de 14.2, escrita acá a propósito: la prueba no la copia del código. */
    private const ENTRADAS = [
        'puto', 'puta', 'hijoputa', 'mierda', 'pelotudo', 'culiado', 'maricon', 'trolo', 'sudaca', 'negrata', 'retardado', 'subnormal',
        'fuck', 'fucker', 'motherfucker', 'shit', 'bitch', 'cunt', 'nigga', 'whore', 'slut', 'retard', 'tranny',
        'nazi',
    ];

    private const SIN_REDUCIR = ['nigger', 'faggot'];

    // ---- Proveedores ----

    /** @return array<string, array{0: string}> */
    public static function rechazados(): array
    {
        return self::indexar(['Puto69', 'Sh1t_Master', 'Mi3rda', 'p.u.t.a', 'Naaazi']);
    }

    /** @return array<string, array{0: string}> */
    public static function aceptados(): array
    {
        return self::indexar(['Scunthorpe', 'Nazareno_77', 'Shiitake Ninja', 'Concha Marina', 'Ana Pérez']);
    }

    /** @return array<string, array{0: string}> */
    public static function otrosAlfabetos(): array
    {
        return self::indexar(['Дмитрий', 'Αλέξης', 'Ελένη Sol']);
    }

    /** @return array<string, array{0: string}> */
    public static function entradasEnMinusculaYMayuscula(): array
    {
        $casos = [];
        foreach ([...self::ENTRADAS, ...self::SIN_REDUCIR] as $entrada) {
            $casos["{$entrada} minúsculas"] = [$entrada];
            $casos["{$entrada} mayúsculas"] = [mb_strtoupper($entrada)];
        }

        return $casos;
    }

    /**
     * @param  list<string>  $apodos
     * @return array<string, array{0: string}>
     */
    private static function indexar(array $apodos): array
    {
        $casos = [];
        foreach ($apodos as $apodo) {
            $casos[$apodo] = [$apodo];
        }

        return $casos;
    }

    // ---- Ayudantes ----

    private function registrar(string $apodo, string $correo = 'nueva.persona@ejemplo.test'): TestResponse
    {
        $this->anonimo();

        return $this->enviarConGalleta('/registro', $this->datosRegistro(['apodo' => $apodo, 'correo' => $correo]));
    }

    private function afirmarRegistroRechazado(TestResponse $respuesta, string $apodo, int $cuentasEsperadas = 0): void
    {
        $this->assertSame(302, $respuesta->getStatusCode(), 'Un apodo prohibido es un error de validación, no un 500 ni otro 4xx');
        $this->assertSame('/registro', $this->rutaDe($respuesta));
        $pagina = (string) $this->seguir($respuesta)->getContent();
        $visible = $this->textoVisible($pagina);
        $this->assertStringContainsString(self::PROHIBIDO, $visible);
        $this->mensajeNoRepite($visible, $apodo);
        $this->assertSame($apodo, $this->valorDelCampoApodo($pagina), 'Se conserva lo escrito');
        $this->assertStringNotContainsString(Textos::CLAVE_USUARIO, $pagina, 'Las contraseñas no se conservan');
        $this->assertSame($cuentasEsperadas, User::count(), 'No se crea cuenta');
        $this->assertSame(0, User::where('correo', 'nueva.persona@ejemplo.test')->count());
    }

    private function afirmarPerfilRechazado(User $persona, string $apodo): void
    {
        $antes = $this->fotoDeCuenta($persona);

        $pagina = $this->assertErrorEn($this->cambiar($persona, $apodo), '/perfil', 'apodo_prohibido');

        $html = (string) $pagina->getContent();
        $this->assertStringContainsString(self::PROHIBIDO, $this->textoDeError($html));
        $this->assertSame($antes, $this->fotoDeCuenta($persona), 'El apodo y la fecha del último cambio no se mueven');
        $this->assertNull($this->cambiadoEn($persona));
    }

    /** El mensaje no repite lo escrito (se busca como palabra suelta, para no confundir "computadora" con "puta"). */
    private function mensajeNoRepite(string $texto, string $apodo): void
    {
        $this->assertSame(0, preg_match('/(?<!\p{L})'.preg_quote($apodo, '/').'(?!\p{L})/iu', str_replace(self::PROHIBIDO, '', $texto)), 'El mensaje no repite lo escrito');
    }

    // ---- Criterio 39: la lista ----

    public function test_criterio_39_la_lista_de_config_tiene_las_26_entradas_aprobadas_24_y_2_sin_reducir(): void
    {
        $entradas = config('apodos.entradas');
        $sinReducir = config('apodos.sin_reducir');

        $this->assertIsArray($entradas);
        $this->assertIsArray($sinReducir);
        $this->assertCount(24, self::ENTRADAS);
        $this->assertEqualsCanonicalizing(self::ENTRADAS, array_values($entradas), 'Las 24 entradas de 14.2');
        $this->assertEqualsCanonicalizing(self::SIN_REDUCIR, array_values($sinReducir), 'Las 2 entradas sin reducir');
        $this->assertCount(26, array_merge($entradas, $sinReducir));
        $this->assertSame(26, count(array_unique(array_merge($entradas, $sinReducir))), 'Sin repetidas');
    }

    public function test_criterio_39_la_lista_no_incluye_las_palabras_dejadas_afuera_ni_nombres_de_persona(): void
    {
        $todas = array_merge((array) config('apodos.entradas'), (array) config('apodos.sin_reducir'));

        foreach (['concha', 'zorra', 'negro', 'forro', 'boludo', 'verga', 'dick', 'cock', 'kike', 'rape', 'mongolico', 'kkk', 'hdp', 'hitler', 'niger', 'fagot'] as $afuera) {
            $this->assertNotContains($afuera, $todas, "{$afuera} se dejó afuera a propósito");
        }
    }

    #[DataProvider('entradasEnMinusculaYMayuscula')]
    public function test_criterio_39_cada_entrada_sola_se_rechaza_en_el_perfil(string $apodo): void
    {
        $this->afirmarPerfilRechazado($this->persona('Cuenta Previa'), $apodo);
    }

    #[DataProvider('entradasEnMinusculaYMayuscula')]
    public function test_criterio_39_cada_entrada_sola_se_rechaza_en_el_registro(string $apodo): void
    {
        $this->afirmarRegistroRechazado($this->registrar($apodo), $apodo);
    }

    public function test_criterio_39_n1gger_se_rechaza_pero_niger_y_fagot_pasan_en_los_dos_formularios(): void
    {
        $this->afirmarRegistroRechazado($this->registrar('N1gger'), 'N1gger');
        $this->afirmarPerfilRechazado($this->persona('Cuenta Previa'), 'N1gger');

        $this->assertSame(302, $this->registrar('Niger', 'niger@ejemplo.test')->getStatusCode());
        $this->assertSame('Niger', User::where('correo', 'niger@ejemplo.test')->value('apodo'));
        $this->assertSame(302, $this->registrar('Fagot', 'fagot@ejemplo.test')->getStatusCode());
        $this->assertSame('Fagot', User::where('correo', 'fagot@ejemplo.test')->value('apodo'));
        // El apodo es único: se liberan los dos antes de probarlos en el perfil.
        User::whereIn('correo', ['niger@ejemplo.test', 'fagot@ejemplo.test'])->delete();
        $this->assertCambiado($this->persona('Otra Previa'), 'Niger');
        $this->assertCambiado($this->persona('Una Previa'), 'Fagot');
    }

    // ---- Criterio 40: registro ----

    #[DataProvider('rechazados')]
    public function test_criterio_40_registro_rechaza_el_apodo_con_el_mensaje_neutro_y_conserva_lo_escrito(string $apodo): void
    {
        $this->afirmarRegistroRechazado($this->registrar($apodo), $apodo);
    }

    // ---- Criterio 41: perfil ----

    #[DataProvider('rechazados')]
    public function test_criterio_41_perfil_rechaza_el_apodo_con_el_mensaje_neutro_y_no_toca_la_cuenta(string $apodo): void
    {
        $persona = $this->persona('Cuenta Previa');

        $this->afirmarPerfilRechazado($persona, $apodo);

        $html = (string) $this->seguir($this->cambiar($persona, $apodo))->getContent();
        $this->mensajeNoRepite($this->textoDeError($html), $apodo);
        $this->assertSame('Cuenta Previa', $this->apodoDe($persona));
    }

    // ---- Criterio 42: los aceptados ----

    #[DataProvider('aceptados')]
    public function test_criterio_42_registro_acepta_y_guarda_el_apodo_tal_como_se_escribio(string $apodo): void
    {
        $respuesta = $this->registrar($apodo);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertNotSame('/registro', $this->rutaDe($respuesta), 'No vuelve al formulario');
        $this->assertSame($apodo, User::where('correo', 'nueva.persona@ejemplo.test')->value('apodo'));
    }

    #[DataProvider('aceptados')]
    public function test_criterio_42_perfil_acepta_y_guarda_el_apodo_tal_como_se_escribio(string $apodo): void
    {
        $this->assertCambiado($this->persona('Cuenta Previa'), $apodo);
    }

    #[DataProvider('otrosAlfabetos')]
    public function test_decision_previa_un_apodo_con_letras_cirilicas_o_griegas_comunes_sigue_permitido_en_los_dos_formularios(string $apodo): void
    {
        $respuesta = $this->registrar($apodo);

        $this->assertNotSame('/registro', $this->rutaDe($respuesta), 'El registro lo acepta');
        $this->assertSame($apodo, User::where('correo', 'nueva.persona@ejemplo.test')->value('apodo'));
        // El apodo es único: se libera antes de probarlo en el perfil.
        User::where('correo', 'nueva.persona@ejemplo.test')->delete();
        $this->assertCambiado($this->persona('Cuenta Previa'), $apodo);
    }

    // ---- Criterio 43: orden ----

    public function test_criterio_43a_un_apodo_de_formato_invalido_con_una_palabra_de_la_lista_da_el_mensaje_de_formato(): void
    {
        $registro = $this->registrar('puto<b>');
        $this->assertSame('/registro', $this->rutaDe($registro));
        $visible = $this->textoVisible((string) $this->seguir($registro)->getContent());
        $this->assertStringContainsString('El apodo debe tener entre 3 y 30 caracteres', $visible);
        $this->assertStringNotContainsString(self::PROHIBIDO, $visible);
        $this->assertSame(0, User::count());

        $persona = $this->persona('Cuenta Previa');
        $pagina = $this->assertErrorEn($this->cambiar($persona, 'puto<b>'), '/perfil', 'apodo_invalido');
        $this->assertStringNotContainsString(self::PROHIBIDO, $this->textoVisible((string) $pagina->getContent()));
        $this->assertStringContainsString(self::INVALIDO, $this->textoVisible((string) $pagina->getContent()));
    }

    public function test_criterio_43b_un_apodo_prohibido_que_ya_tiene_otra_cuenta_da_prohibido_y_no_en_uso(): void
    {
        $this->usuario(['apodo' => 'Puto69', 'correo' => 'dueno.previo@ejemplo.test']);

        $registro = $this->registrar('Puto69');
        $this->assertSame('/registro', $this->rutaDe($registro));
        $visible = $this->textoVisible((string) $this->seguir($registro)->getContent());
        $this->assertStringContainsString(self::PROHIBIDO, $visible);
        $this->assertStringNotContainsString(self::EN_USO, $visible, 'No revela que el apodo existe');
        $this->assertSame(1, User::count());

        $persona = $this->persona('Cuenta Previa');
        $pagina = $this->assertErrorEn($this->cambiar($persona, 'puto69'), '/perfil', 'apodo_prohibido');
        $this->assertStringNotContainsString(self::TOMADO, $this->textoVisible((string) $pagina->getContent()));
        $this->assertSame('Cuenta Previa', $this->apodoDe($persona));
    }

    // ---- Criterio 44: apodos ya guardados ----

    public function test_criterio_44_una_cuenta_con_apodo_de_la_lista_ingresa_lo_ve_y_puede_cambiarlo_a_otro_permitido(): void
    {
        $persona = $this->usuario(['apodo' => 'Puto69', 'correo' => 'vieja.cuenta@ejemplo.test']);

        $html = $this->perfilDe($persona);
        $this->assertStringContainsString('Puto69', $this->textoDeCabecera($html));
        $this->assertStringContainsString('Puto69', $this->textoPrincipal($html));

        $this->assertExito($this->cambiar($persona, 'Puto69'), '/perfil', self::SIN_CAMBIOS);
        $this->assertSame('Puto69', $this->apodoDe($persona));
        $this->assertNull($this->cambiadoEn($persona));

        $this->assertErrorEn($this->cambiar($persona, 'PUTO69'), '/perfil', 'apodo_prohibido');
        $this->assertSame('Puto69', $this->apodoDe($persona), 'Cambiar solo las mayúsculas se evalúa como cualquier apodo');

        $this->assertCambiado($persona, 'Apodo Permitido');
    }

    // ---- Criterio 45: logs ----

    public function test_criterio_45_el_rechazo_del_registro_se_registra_solo_con_el_codigo_y_sin_el_apodo(): void
    {
        $logs = $this->capturarLogs();

        $this->registrar('Sh1t_Master');

        $eventos = $this->eventos($logs, 'sesion.registro');
        $this->assertCount(1, $eventos);
        $this->assertSame(['rechazado', 'apodo_prohibido'], [$eventos[0]['resultado'], $eventos[0]['motivo']]);
        $this->afirmarLogsLimpios($logs, ['Sh1t_Master', 'sh1t', 'shit', 'Sh1t']);
    }

    public function test_criterio_45_el_rechazo_del_perfil_se_registra_solo_con_el_codigo_y_sin_el_apodo(): void
    {
        $logs = $this->capturarLogs();
        $persona = $this->persona('Cuenta Previa');

        $this->cambiar($persona, 'Mi3rda');

        $eventos = $this->eventos($logs, 'perfil.apodo');
        $this->assertCount(1, $eventos);
        $this->assertSame(['rechazado', 'apodo_prohibido'], [$eventos[0]['resultado'], $eventos[0]['motivo']]);
        $this->afirmarLogsLimpios($logs, ['Mi3rda', 'mierda', 'mi3rda']);
    }

    /** @param list<string> $prohibidos */
    private function afirmarLogsLimpios(string $logs, array $prohibidos): void
    {
        $contenido = (string) file_get_contents($logs);
        $this->lineasDeLog($logs); // cada línea es JSON válido
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsStringIgnoringCase($texto, $contenido, 'El log no contiene el apodo, su forma comparable ni la entrada de la lista');
        }
    }

    // ---- Criterio 46: topes ----

    public function test_criterio_46_un_rechazo_en_el_registro_cuenta_en_el_tope_del_sitio_y_repetirlo_da_siempre_lo_mismo(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->assertSame('/registro', $this->rutaDe($this->registrar('Puto69')), "Pedido {$i}: mismo resultado cada vez");
        }

        $this->assertSame(429, $this->registrar('Ana Pérez')->getStatusCode(), 'El pedido 31 de la hora queda frenado: los 30 rechazos contaron');
        $this->assertSame(0, User::count());
    }

    public function test_criterio_46_un_rechazo_en_el_perfil_cuenta_en_el_tope_de_10_por_hora(): void
    {
        $persona = $this->persona('Cuenta Previa');

        for ($i = 1; $i <= 10; $i++) {
            $this->assertErrorEn($this->cambiar($persona, 'Puto69'), '/perfil', 'apodo_prohibido');
        }

        $this->assertSame(429, $this->cambiar($persona, 'Apodo Permitido')->getStatusCode(), 'El pedido 11 queda frenado: los 10 rechazos contaron');
        $this->assertSame('Cuenta Previa', $this->apodoDe($persona));
    }

    public function test_criterio_46_los_pedidos_con_un_apodo_prohibido_no_dejan_un_estado_distinto_al_repetirse(): void
    {
        $persona = $this->persona('Cuenta Previa');
        $antes = $this->fotoDeCuenta($persona);

        $primera = $this->assertErrorEn($this->cambiar($persona, 'Naaazi'), '/perfil', 'apodo_prohibido');
        $segunda = $this->assertErrorEn($this->cambiar($persona, 'Naaazi'), '/perfil', 'apodo_prohibido');

        $this->assertSame($this->textoDeError((string) $primera->getContent()), $this->textoDeError((string) $segunda->getContent()));
        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    // ---- Criterio 50 del perfil: espera y bloqueo ----

    public function test_criterio_50_perfil_con_la_cuenta_en_espera_un_apodo_prohibido_da_302_apodo_prohibido_y_no_409(): void
    {
        $persona = $this->persona('Cuenta Previa');
        $this->assertCambiado($persona, 'Primer Cambio');
        $fecha = $this->cambiadoEn($persona);

        $this->assertConflicto($this->cambiar($persona, 'Segundo Permitido'), 'apodo_espera');
        $this->assertErrorEn($this->cambiar($persona, 'Puto69'), '/perfil', 'apodo_prohibido');

        $this->assertSame('Primer Cambio', $this->apodoDe($persona));
        $this->assertSame($fecha, $this->cambiadoEn($persona), 'No mueve la fecha del último cambio');
    }

    public function test_criterio_50_perfil_con_un_torneo_en_periodo_de_bloqueo_un_apodo_prohibido_da_302_y_no_409(): void
    {
        $persona = $this->persona('Cuenta Previa');
        $this->equipoDirecto($this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres'), $persona);
        $antes = $this->fotoDeCuenta($persona);

        $this->assertConflicto($this->cambiar($persona, 'Otro Permitido'), 'apodo_bloqueado');
        $this->assertErrorEn($this->cambiar($persona, 'Mi3rda'), '/perfil', 'apodo_prohibido');

        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_50_perfil_el_mismo_apodo_prohibido_ya_guardado_responde_sin_cambios_antes_que_el_filtro(): void
    {
        $persona = $this->usuario(['apodo' => 'Sh1t_Master']);
        $antes = $this->fotoDeCuenta($persona);

        $this->assertExito($this->cambiar($persona, 'Sh1t_Master'), '/perfil', self::SIN_CAMBIOS);

        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }
}
