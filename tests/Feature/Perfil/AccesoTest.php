<?php

namespace Tests\Feature\Perfil;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 1 a 6 de perfil-e-historial.md: sesión, CSRF, datos propios y menú.
 */
class AccesoTest extends CasoDePerfil
{
    public function test_criterio_01_sin_sesion_get_redirige_a_ingreso_y_post_sin_token_da_419_y_con_token_redirige_sin_cambiar_nada(): void
    {
        $persona = $this->persona('Persona Intacta');
        $antes = $this->fotoDeCuenta($persona);
        $this->anonimo();

        $this->assertSinSesion($this->pagina('/perfil'));
        $this->assertSame(419, $this->sinToken(self::RUTA_APODO, ['apodo' => 'Intrusa Uno'])->getStatusCode());
        $this->assertSinSesion($this->accion(self::RUTA_APODO, ['apodo' => 'Intrusa Dos']));

        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_01_con_sesion_un_post_sin_token_da_419_y_no_cambia_el_apodo(): void
    {
        $persona = $this->persona('Persona Intacta');
        $antes = $this->fotoDeCuenta($persona);
        $this->como($persona);

        $respuesta = $this->sinToken(self::RUTA_APODO, ['apodo' => 'Sin Token']);

        $this->assertSame(419, $respuesta->getStatusCode());
        $this->assertStringContainsString('La página caducó. Volvé a cargar el formulario e intentá de nuevo.', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_02_el_perfil_muestra_apodo_correo_fecha_de_alta_y_reglas_aceptadas_sin_datos_ajenos_ni_hash(): void
    {
        $a = $this->persona('Lucia Propia');
        $b = $this->persona('Mateo Ajeno');
        DB::table('users')->where('id', $a->id)->update([
            'created_at' => '2026-03-05 12:00:00',
            'reglas_uso_version' => '7',
            'reglas_uso_aceptadas_en' => '2026-04-09 12:00:00',
        ]);

        $html = $this->perfilDe($a);
        $texto = $this->textoPrincipal($html);

        $this->assertStringContainsString('Lucia Propia', $texto);
        $this->assertStringContainsString($a->correo, $texto);
        $this->assertStringContainsString('05/03/2026', $texto, 'Fecha de alta');
        $this->assertStringContainsString('09/04/2026', $texto, 'Fecha de aceptación de las reglas');
        $this->assertMatchesRegularExpression('/(versi[oó]n|\bv)\.?\s*:?\s*7\b/iu', $texto, 'Versión de las reglas aceptadas');
        $this->assertStringNotContainsString($b->correo, $html);
        $this->assertStringNotContainsString((string) DB::table('users')->where('id', $a->id)->value('password'), $html);
        $this->assertConFormulario($html);
        $this->assertStringContainsString(self::AVISO_ESPERA_FUTURA, $texto);
    }

    public function test_criterio_03_el_perfil_no_muestra_inscripciones_ajenas_ni_obedece_un_identificador_en_la_direccion(): void
    {
        $a = $this->persona('Lucia Propia');
        $b = $this->persona('Mateo Ajeno');
        $deA = $this->torneo(['titulares' => 2]);
        $deB = $this->torneo(['titulares' => 2]);
        $this->equipoDirecto($deA, $a, [], null, 'Equipo De Lucia');
        $this->equipoDirecto($deB, $b, [], null, 'Equipo De Mateo');

        $html = $this->perfilDe($a);

        $this->assertSame([$deA->slug], array_column($this->filasDelHistorial($html), 'slug'));
        $this->assertStringContainsString('Equipo De Lucia', $html);
        $this->assertStringNotContainsString('Equipo De Mateo', $html);
        $this->assertStringNotContainsString('Mateo Ajeno', $html);

        $conParametro = $this->pagina('/perfil?usuario='.$b->id);
        $this->assertSame(200, $conParametro->getStatusCode());
        $this->assertSame($this->textoPrincipal($html), $this->textoPrincipal((string) $conParametro->getContent()));
        $this->assertNoExiste($this->pagina('/perfil/'.$b->id));
    }

    public function test_criterio_04_el_post_ignora_id_correo_rol_y_fecha_y_cambia_solo_el_apodo_propio(): void
    {
        $a = $this->persona('Lucia Propia');
        $b = $this->persona('Mateo Ajeno');
        $deB = $this->fotoDeCuenta($b);
        $correo = $a->correo;
        $rol = (string) DB::table('users')->where('id', $a->id)->value('rol');

        $respuesta = $this->cambiar($a, 'Lucia Cometa', [
            'id' => $b->id, 'usuario' => $b->id, 'correo' => 'intruso@ejemplo.test', 'rol' => 'administrador',
            'apodo_cambiado_en' => '2000-01-01 00:00:00',
        ]);

        $this->assertExito($respuesta, '/perfil', self::OK);
        $fila = DB::table('users')->where('id', $a->id)->first();
        $this->assertSame(['Lucia Cometa', $correo, $rol], [$fila->apodo, $fila->correo, $fila->rol]);
        $this->assertSame(self::HORA_BASE, $this->cambiadoEn($a), 'La fecha la pone el servidor');
        $this->assertSame($deB, $this->fotoDeCuenta($b));
    }

    public function test_criterio_05_el_administrador_ve_y_cambia_solo_su_propio_perfil(): void
    {
        $admin = User::factory()->administrador()->create(['apodo' => 'Admin Ficticio']);
        $jugador = $this->persona('Mateo Ajeno');
        $torneo = $this->torneo(['titulares' => 2]);
        $this->equipoDirecto($torneo, $jugador, [], null, 'Equipo De Mateo');
        $delJugador = $this->fotoDeCuenta($jugador);

        $html = $this->perfilDe($admin);

        $this->assertStringContainsString($admin->correo, $html);
        $this->assertStringNotContainsString($jugador->correo, $html);
        $this->assertStringNotContainsString('Equipo De Mateo', $html);
        $this->assertSame([], $this->filasDelHistorial($html));
        $this->assertNoExiste($this->pagina('/perfil/'.$jugador->id));
        $this->assertExito($this->cambiar($admin, 'Admin Nuevo', ['id' => $jugador->id]), '/perfil', self::OK);
        $this->assertSame($delJugador, $this->fotoDeCuenta($jugador));
    }

    public function test_criterio_06_el_menu_muestra_mi_perfil_solo_con_sesion(): void
    {
        $persona = $this->persona('Persona Menu');
        $enlaces = function (): array {
            $lista = [];
            foreach ($this->dom((string) $this->pagina('/')->getContent())->getElementsByTagName('a') as $a) {
                if (trim($a->textContent) === 'Mi perfil') {
                    $lista[] = (string) parse_url($a->getAttribute('href'), PHP_URL_PATH);
                }
            }

            return $lista;
        };

        $this->anonimo();
        $this->assertSame([], $enlaces());

        $this->como($persona);
        $propios = $enlaces();
        $this->assertNotEmpty($propios);
        $this->assertSame(['/perfil'], array_values(array_unique($propios)));
    }
}
