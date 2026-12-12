<?php

namespace App\Support\Panel;

/**
 * Resultado de analizar un texto de reglamento (RN-PA-09). Es el mismo para la vista previa y para guardar.
 * Nunca guarda fragmentos del texto que activaron un filtro.
 */
final class AnalisisReglamento
{
    /**
     * @param  list<array{codigo: string, mensaje: string}>  $globales
     * @param  list<array{posicion: int, numero: int, titulo: string, texto: string, sobra: bool, errores: list<array{codigo: string, mensaje: string}>}>  $articulos
     */
    public function __construct(
        public readonly array $globales,
        public readonly array $articulos,
        public readonly int $palabras,
    ) {}

    public function valido(): bool
    {
        return $this->totalErrores() === 0;
    }

    public function totalErrores(): int
    {
        $total = count($this->globales);
        foreach ($this->articulos as $articulo) {
            $total += count($articulo['errores']);
        }

        return $total;
    }

    /**
     * Contenido canónico (numeración por posición) para guardar y para comparar con la versión vigente.
     *
     * @return list<array{numero: int, titulo: string, texto: string}>
     */
    public function contenido(): array
    {
        return array_map(fn (array $a) => [
            'numero' => $a['posicion'],
            'titulo' => $a['titulo'],
            'texto' => $a['texto'],
        ], $this->articulos);
    }

    /**
     * Variable $vistaPrevia de la vista admin.torneos.reglamento.
     *
     * @return array<string, mixed>
     */
    public function paraVista(): array
    {
        return [
            'errores_globales' => $this->globales,
            'articulos' => array_map(fn (array $a) => [
                'numero' => $a['numero'],
                'titulo' => $a['titulo'],
                'texto' => $a['texto'],
                'sobra' => $a['sobra'],
                'errores' => $a['errores'],
            ], $this->articulos),
            'cantidad' => count($this->articulos),
            'palabras' => $this->palabras,
            'total_errores' => $this->totalErrores(),
            'valido' => $this->valido(),
        ];
    }
}
