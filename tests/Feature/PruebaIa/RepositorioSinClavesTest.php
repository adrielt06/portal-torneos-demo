<?php

namespace Tests\Feature\PruebaIa;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Criterio automático 21 de docs/contratos/prueba-ia.md: el repositorio no contiene la clave, el identificador
 * de cuenta ni respuestas reales de Cloudflare. No lee archivos .env (salvo .env.example, que es público).
 * No se conocen los valores reales: se buscan los formatos de esos datos (sin imprimir nunca el valor hallado).
 */
class RepositorioSinClavesTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private static function patrones(): array
    {
        return [
            'asignación de valor a la clave o al identificador de cuenta' => '/WORKERS_AI_(TOKEN|ACCOUNT_ID)["\']?[ \t]*[=:][ \t]*["\']?[A-Za-z0-9_\-]{16,}/',
            'valor por defecto con la clave en env()' => '/env\(\s*["\']WORKERS_AI_(TOKEN|ACCOUNT_ID)["\']\s*,\s*["\'][^"\']+["\']/',
            'ENV o ARG de Docker con valor' => '/^\s*(ENV|ARG)\s+WORKERS_AI_\w+\s+\S/m',
            'clave de Cloudflare con prefijo conocido' => '/\bcf(ut|at)_[A-Za-z0-9]{20,}/',
            'encabezado Authorization con una clave larga' => '/Bearer\s+[A-Za-z0-9_\-\.]{30,}/',
            'dirección con un identificador de cuenta de 32 caracteres hexadecimales' => '/accounts\/[0-9a-f]{32}\b/i',
            'identificador de cuenta de 32 caracteres hexadecimales asignado' => '/account[_\- ]?id["\']?[ \t]*[=:][ \t]*["\']?[0-9a-f]{32}\b/i',
            'encabezado cf-ray real' => '/cf-ray["\']?\s*[:=]\s*["\']?[0-9a-f]{16}-[A-Z]{3}/i',
            'identificador de respuesta real (chatcmpl-)' => '/"id"\s*:\s*"chatcmpl-[A-Za-z0-9]{12,}"/',
        ];
    }

    /**
     * @return list<string> nombres de los patrones que coinciden
     */
    private static function hallazgosEn(string $texto): array
    {
        $halladas = [];
        foreach (self::patrones() as $nombre => $patron) {
            if (preg_match($patron, $texto) === 1) {
                $halladas[] = $nombre;
            }
        }

        return $halladas;
    }

    public function test_criterio_21_el_detector_reconoce_datos_con_formato_de_clave_y_deja_pasar_los_marcadores(): void
    {
        // Textos armados en el momento y claramente falsos: comprueban que el detector no pasa siempre.
        $this->assertNotEmpty(self::hallazgosEn('WORKERS_AI_'.'TOKEN='.str_repeat('a1', 20)));
        $this->assertNotEmpty(self::hallazgosEn("env('WORKERS_AI_".'ACCOUNT_ID'."', 'valor-por-defecto')"));
        $this->assertNotEmpty(self::hallazgosEn('cf'.'ut_'.str_repeat('Z9', 15)));
        $this->assertNotEmpty(self::hallazgosEn('Authorization: Bearer '.str_repeat('x', 40)));
        $this->assertNotEmpty(self::hallazgosEn('https://api.cloudflare.com/client/v4/accounts/'.str_repeat('0f', 16).'/ai/run/x'));
        $this->assertNotEmpty(self::hallazgosEn('{"id":"chatcmpl-'.str_repeat('Ab', 8).'"}'));

        $this->assertSame([], self::hallazgosEn('WORKERS_AI_'.'TOKEN='));
        $this->assertSame([], self::hallazgosEn("WORKERS_AI_ACCOUNT_ID=\nWORKERS_AI_TOKEN=\n"), 'El nombre de la variable siguiente no es un valor');
        $this->assertSame([], self::hallazgosEn("env('WORKERS_AI_".'TOKEN'."')"));
        $this->assertSame([], self::hallazgosEn('WORKERS_AI_'.'TOKEN: ${{ secrets.NOMBRE }}'));
        $this->assertSame([], self::hallazgosEn('https://api.cloudflare.com/client/v4/accounts/<ID_DE_CUENTA>/ai/run/x'));
    }

    public function test_criterio_21_el_repositorio_no_contiene_la_clave_el_identificador_de_cuenta_ni_respuestas_reales_de_cloudflare(): void
    {
        $raiz = dirname(__DIR__, 3);
        $carpetasExcluidas = ['vendor', 'node_modules', '.git', 'storage', '.idea', '.vscode', 'build'];
        $extensionesBinarias = ['png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'woff', 'woff2', 'ttf', 'eot', 'zip', 'gz', 'pdf', 'phar'];

        $filtro = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $actual): bool => ! ($actual->isDir() && in_array($actual->getFilename(), $carpetasExcluidas, true))
        );

        $hallazgos = [];
        $revisados = 0;
        foreach (new RecursiveIteratorIterator($filtro) as $archivo) {
            /** @var SplFileInfo $archivo */
            $nombre = $archivo->getFilename();
            if (! $archivo->isFile() || $archivo->getSize() > 1_000_000) {
                continue;
            }
            if ($nombre === basename(__FILE__) || (str_starts_with($nombre, '.env') && $nombre !== '.env.example')) {
                continue; // este archivo describe los formatos; nadie lee los .env reales
            }
            if (in_array(strtolower($archivo->getExtension()), $extensionesBinarias, true)) {
                continue;
            }

            $revisados++;
            $contenido = (string) file_get_contents($archivo->getPathname());
            foreach (self::hallazgosEn($contenido) as $patron) {
                $hallazgos[] = substr($archivo->getPathname(), strlen($raiz) + 1).' ('.$patron.')';
            }
        }

        $this->assertGreaterThan(0, $revisados, 'Se revisó al menos un archivo');
        $this->assertSame([], $hallazgos, 'Archivos con datos que parecen una clave, un identificador de cuenta o una respuesta real (no se muestra el valor)');
    }

    public function test_criterio_21_env_example_solo_trae_los_nombres_y_los_valores_seguros_del_contrato(): void
    {
        $ruta = dirname(__DIR__, 3).'/.env.example';
        $this->assertFileExists($ruta);
        $lineas = [];
        foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linea) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $linea, $m) === 1) {
                $lineas[$m[1]] = trim($m[2], " \t\"'");
            }
        }

        foreach (['PRUEBA_IA_HABILITADA', 'PRUEBA_IA_MAX_LLAMADAS', 'WORKERS_AI_ACCOUNT_ID', 'WORKERS_AI_TOKEN'] as $nombre) {
            $this->assertArrayHasKey($nombre, $lineas, "Falta el nombre {$nombre} en .env.example");
        }
        $this->assertSame('false', strtolower($lineas['PRUEBA_IA_HABILITADA']), 'La prueba viene apagada por defecto');
        $this->assertSame('0', $lineas['PRUEBA_IA_MAX_LLAMADAS'], 'El tope viene en 0 por defecto');
        $this->assertSame('', $lineas['WORKERS_AI_ACCOUNT_ID'], 'Sin valor');
        $this->assertSame('', $lineas['WORKERS_AI_TOKEN'], 'Sin valor');
    }
}
