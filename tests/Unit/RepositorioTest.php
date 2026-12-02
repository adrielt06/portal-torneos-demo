<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Criterio 21 de sesion.md: el repositorio no contiene valores de las variables CUENTA_*.
 * No lee archivos .env (salvo .env.example, que es público). No mira vendor/, .git/, storage/ ni tests/
 * (las pruebas usan datos ficticios propios y no son configuración).
 */
class RepositorioTest extends TestCase
{
    public function test_sesion_21_el_repositorio_no_contiene_valores_de_las_variables_cuenta(): void
    {
        $raiz = dirname(__DIR__, 2);
        $carpetasExcluidas = ['vendor', 'node_modules', '.git', 'storage', 'tests', '.idea', '.vscode', 'build'];
        $extensionesDeBinarios = ['png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'woff', 'woff2', 'ttf', 'eot', 'zip', 'gz', 'pdf', 'phar'];

        $filtro = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $actual) use ($carpetasExcluidas): bool {
                return ! ($actual->isDir() && in_array($actual->getFilename(), $carpetasExcluidas, true));
            }
        );

        $hallazgos = [];
        $revisados = 0;
        foreach (new RecursiveIteratorIterator($filtro) as $archivo) {
            /** @var SplFileInfo $archivo */
            $nombre = $archivo->getFilename();
            if (! $archivo->isFile() || $archivo->getSize() > 1_000_000) {
                continue;
            }
            if (str_starts_with($nombre, '.env') && $nombre !== '.env.example') {
                continue; // Nadie lee los .env reales.
            }
            if (in_array(strtolower($archivo->getExtension()), $extensionesDeBinarios, true)) {
                continue;
            }

            $revisados++;
            foreach (file($archivo->getPathname(), FILE_IGNORE_NEW_LINES) ?: [] as $numero => $linea) {
                if (preg_match('/(?<![A-Za-z0-9_])CUENTA_/', $linea) !== 1) {
                    continue;
                }
                if ($this->tieneValor($linea)) {
                    $hallazgos[] = substr($archivo->getPathname(), strlen($raiz) + 1).':'.($numero + 1);
                }
            }
        }

        $this->assertGreaterThan(0, $revisados, 'Se revisó al menos un archivo');
        $this->assertSame([], $hallazgos, 'Líneas que asignan un valor a una variable CUENTA_* (no se muestra el valor)');
    }

    private function tieneValor(string $linea): bool
    {
        // NOMBRE=valor, NOMBRE: valor, "NOMBRE": "valor" (se permiten vacíos y marcadores como ${X}, <X> o {{ X }}).
        if (preg_match_all('/(?<![A-Za-z0-9_])CUENTA_[A-Z0-9_]+["\']?\s*[=:]\s*(.*)$/', $linea, $coincidencias) > 0) {
            foreach ($coincidencias[1] as $resto) {
                $valor = trim($resto, " \t\"',;");
                if ($valor !== '' && ! preg_match('/^([$<{\[#]|null$|false$|true$|\)$)/i', $valor)) {
                    return true;
                }
            }
        }

        // env('CUENTA_X', 'valor por defecto') y ENV CUENTA_X valor (Dockerfile).
        return preg_match('/env\(\s*["\'](?<![A-Za-z0-9_])CUENTA_\w+["\']\s*,\s*(?!null\b|["\']{2}|\))\S/i', $linea) === 1
            || preg_match('/^\s*(ENV|ARG)\s+(?<![A-Za-z0-9_])CUENTA_\w+\s+\S/i', $linea) === 1;
    }
}
