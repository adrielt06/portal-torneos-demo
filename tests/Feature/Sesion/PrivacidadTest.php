<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\TestCase;

/**
 * Criterios 17 y 18 de sesion.md y 12 de estado-y-logs.md: ni IP, ni agente de usuario, ni
 * datos de la cuenta en el almacenamiento, en las respuestas o en los logs.
 */
class PrivacidadTest extends TestCase
{
    use ConNavegador;

    private const CLAVE = 'ClaveMuySecretaFicticia-77';

    private const CORREO = 'privada.ficticia@ejemplo.test';

    private const APODO = 'Apodo Secreto Ficticio';

    private const IP = '203.0.113.77';

    /** La IP que usa el límite (D-080): sale de CF-Connecting-IP. */
    private const IP_CF = '203.0.113.88';

    private const IP_REENVIADA = '198.51.100.9';

    private const IP_FORWARDED = '192.0.2.60';

    private const AGENTE = 'AgenteFicticio/9.9 (prueba)';

    /**
     * Registro, inicio, salida, ingreso correcto, ingreso fallido y bloqueo, desde una "IP" y un "navegador" ficticios.
     *
     * @return array{exitosas: list<TestResponse>, logs: string, vistos: list<string>}
     */
    private function recorrido(): array
    {
        $this->sesionEnBase();
        $this->congelar('2026-12-01 12:00:00');
        $logs = $this->capturarLogs();
        $this->servidorPorDefecto = ['REMOTE_ADDR' => self::IP];
        $this->cabecerasPorDefecto = [
            'CF-Connecting-IP' => self::IP_CF,
            'X-Forwarded-For' => self::IP_REENVIADA,
            'Forwarded' => 'for='.self::IP_FORWARDED,
            'User-Agent' => self::AGENTE,
        ];

        $vistos = [];
        $exitosas = [];
        $anotar = function (TestResponse $respuesta) use (&$vistos): TestResponse {
            foreach ($this->galleta as $valor) {
                $vistos[] = $valor;
                try {
                    $vistos[] = (string) $this->idDeSesion($valor);
                } catch (\Throwable) {
                    // No es la cookie de sesión: queda solo su valor.
                }
            }
            $token = $this->tokenDe((string) $respuesta->getContent());
            if ($token !== null) {
                $vistos[] = $token;
            }

            return $respuesta;
        };

        $exitosas[] = $anotar($this->enviarConGalleta('/registro', $this->datosRegistro([
            'apodo' => self::APODO,
            'correo' => self::CORREO,
            'fecha_nacimiento' => '1987-03-09',
            'contrasena' => self::CLAVE,
        ])));
        $exitosas[] = $anotar($this->pedir('GET', '/'));
        $exitosas[] = $anotar($this->pedir('POST', '/salida', ['_token' => $this->obtenerToken()]));
        $exitosas[] = $anotar($this->pedir('GET', '/'));
        $exitosas[] = $anotar($this->enviarConGalleta('/ingreso', ['correo' => self::CORREO, 'contrasena' => self::CLAVE]));
        $exitosas[] = $anotar($this->pedir('GET', '/'));

        // Pedidos que fallan: se revisan en los logs y en la base, no en las páginas (que devuelven valores).
        $this->galleta = [];
        $anotar($this->enviarConGalleta('/ingreso', ['correo' => 'fantasma.privada@ejemplo.test', 'contrasena' => 'otra-clave-ficticia-1']));
        $anotar($this->enviarConGalleta('/registro', $this->datosRegistro(['correo' => 'menor.privada@ejemplo.test', 'fecha_nacimiento' => '2015-04-21'])));

        return ['exitosas' => $exitosas, 'logs' => $logs, 'vistos' => array_values(array_unique(array_filter($vistos)))];
    }

    public function test_sesion_18_ninguna_respuesta_exitosa_ni_log_contiene_la_contrasena_el_hash_el_correo_la_fecha_ni_la_ip(): void
    {
        $recorrido = $this->recorrido();
        $hash = User::where('correo', self::CORREO)->firstOrFail()->password;

        $prohibidos = [
            'la contraseña' => self::CLAVE,
            'el hash' => $hash,
            'el correo' => self::CORREO,
            'la fecha' => '1987-03-09',
            'la IP' => self::IP,
            'la IP de CF-Connecting-IP' => self::IP_CF,
            'la IP reenviada' => self::IP_REENVIADA,
            'la IP de Forwarded' => self::IP_FORWARDED,
        ];

        foreach ($recorrido['exitosas'] as $indice => $respuesta) {
            $cuerpo = (string) $respuesta->getContent().' '.$respuesta->headers->get('Location');
            foreach ($prohibidos as $que => $valor) {
                $this->assertStringNotContainsString($valor, $cuerpo, "La respuesta {$indice} contiene {$que}");
            }
        }

        $log = (string) file_get_contents($recorrido['logs']);
        $this->assertNotSame('', trim($log), 'Tiene que haber líneas de log para que la prueba valga');
        foreach ($prohibidos + ['el apodo' => self::APODO, 'el agente de usuario' => 'AgenteFicticio', 'el correo del intento fallido' => 'fantasma.privada'] as $que => $valor) {
            $this->assertStringNotContainsString($valor, $log, "El log contiene {$que}");
        }
    }

    public function test_estado_12_los_logs_de_un_registro_y_un_ingreso_no_traen_correo_apodo_clave_fecha_ip_ni_cookies(): void
    {
        $recorrido = $this->recorrido();
        $log = (string) file_get_contents($recorrido['logs']);

        $this->assertNotEmpty($recorrido['vistos']);
        foreach ($recorrido['vistos'] as $valor) {
            $this->assertStringNotContainsString($valor, $log, 'Una cookie, un identificador de sesión o un token apareció en el log');
        }
        foreach ([self::CORREO, self::APODO, self::CLAVE, '1987-03-09', self::IP, self::IP_CF, self::IP_REENVIADA, self::IP_FORWARDED, 'AgenteFicticio'] as $valor) {
            $this->assertStringNotContainsString($valor, $log);
        }
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $log, 'Ninguna IP, ni parcial');
        $this->assertDoesNotMatchRegularExpression('/set-cookie|x-forwarded|user-agent/i', $log, 'Sin encabezados');
        $this->assertDoesNotMatchRegularExpression('/\$2y\$/', $log, 'Sin hashes');
    }

    public function test_sesion_17_no_hay_ip_ni_agente_de_usuario_en_sesiones_ni_en_contadores(): void
    {
        $this->recorrido();

        $this->assertEqualsCanonicalizing(['id', 'user_id', 'payload', 'last_activity'], BaseDePruebas::columnas($this->app, 'sessions'));

        $almacenamiento = BaseDePruebas::volcar($this->app, ['sessions', 'cache', 'cache_locks']);
        $this->assertStringContainsString('"key"', $almacenamiento, 'Tienen que existir contadores en la tabla cache');
        foreach ([self::IP, self::IP_CF, self::IP_REENVIADA, self::IP_FORWARDED, 'AgenteFicticio', '9.9 (prueba)'] as $valor) {
            $this->assertStringNotContainsString($valor, $almacenamiento);
        }
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $almacenamiento, 'Ninguna IP en sesiones ni contadores');
    }

    public function test_sesion_17_d080_la_clave_del_contador_de_ip_es_un_hmac_y_no_la_ip_ni_un_hash_simple_de_ella(): void
    {
        $this->recorrido();

        $filas = $this->app->make('db')->connection()->select('select key, value from cache');
        $textos = implode("\n", array_map(fn ($f) => $f->key.' '.$f->value, $filas));
        $this->assertNotEmpty($filas);

        foreach ([self::IP_CF, self::IP, self::IP_REENVIADA, self::IP_FORWARDED] as $ip) {
            foreach ([$ip, base64_encode($ip), rawurlencode($ip), bin2hex($ip), str_replace('.', '-', $ip), str_replace('.', '_', $ip)] as $forma) {
                $this->assertStringNotContainsString($forma, $textos, "El contador no puede llevar la IP {$ip} ni una forma trivial de ella");
            }
            // Un hash sin clave se puede recorrer probando todas las IPv4: el contrato pide un HMAC con clave derivada de APP_KEY.
            foreach (['sha256', 'sha1', 'md5', 'crc32b'] as $algoritmo) {
                $this->assertStringNotContainsString(hash($algoritmo, $ip), $textos, "El contador no puede usar {$algoritmo}(IP) sin clave");
            }
        }
    }

    public function test_sesion_17_d080_la_misma_ip_comparte_contador_y_otra_ip_no_con_claves_que_no_la_muestran(): void
    {
        $this->congelar('2026-12-01 12:00:00');
        $contar = fn (): int => (int) $this->app->make('db')->connection()->selectOne('select count(*) as n from cache')->n;

        $this->ipAutomatica = false;
        $this->enviar('/ingreso', ['correo' => 'a1@ejemplo.test', 'contrasena' => 'clave-equivocada-1'], [], ['CF-Connecting-IP' => '203.0.113.31']);
        $tras1 = $contar();
        $this->enviar('/ingreso', ['correo' => 'a1@ejemplo.test', 'contrasena' => 'clave-equivocada-1'], [], ['CF-Connecting-IP' => '203.0.113.31']);
        $this->assertSame($tras1, $contar(), 'La misma IP y el mismo correo no crean contadores nuevos');

        $this->enviar('/ingreso', ['correo' => 'a1@ejemplo.test', 'contrasena' => 'clave-equivocada-1'], [], ['CF-Connecting-IP' => '203.0.113.32']);
        $this->assertGreaterThan($tras1, $contar(), 'Otra IP usa otro contador (clave distinta)');
    }

    public function test_sesion_17_las_claves_de_los_contadores_no_llevan_el_correo_sino_un_hash(): void
    {
        $this->recorrido();

        $filas = $this->app->make('db')->connection()->select('select key, value from cache');
        $this->assertNotEmpty($filas);
        $textos = implode("\n", array_map(fn ($f) => $f->key.' '.$f->value, $filas));

        foreach (['privada.ficticia', 'fantasma.privada', 'menor.privada', '@ejemplo', 'ejemplo.test'] as $parte) {
            $this->assertStringNotContainsString($parte, $textos, "Los contadores no pueden llevar «{$parte}»");
            $this->assertStringNotContainsString(base64_encode($parte), $textos);
            $this->assertStringNotContainsString(rawurlencode($parte), $textos);
        }
    }
}
