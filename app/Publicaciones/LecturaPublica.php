<?php

namespace App\Publicaciones;

use App\Amistades\Ayudas;
use App\Models\Publicacion;
use App\Support\HoraArgentina;
use Illuminate\Support\Facades\DB;

/**
 * Datos de las páginas públicas (contrato publicaciones.md, secciones 4.1, 7 y 8). Las consultas usan los
 * scopes del modelo, que repiten el filtro de los índices parciales. Nada de esto llama a la IA.
 */
final class LecturaPublica
{
    public const MAX_NOTICIAS = 20;

    public const MAX_AVISOS = 10;

    public const MAX_PROXIMOS = 100;

    public const MAX_PASADOS = 20;

    /**
     * @return list<array{titulo: string, texto: string, fecha: string}>
     */
    public static function noticias(): array
    {
        return self::lista(Publicacion::query()->noticiasVisibles()->limit(self::MAX_NOTICIAS)->get(['id', 'titulo', 'texto', 'creado_en']));
    }

    /**
     * Avisos visibles de un torneo ya publicado (la ficha pública da 404 si no lo está).
     *
     * @return list<array{titulo: string, texto: string, fecha: string}>
     */
    public static function avisos(int $torneoId): array
    {
        return self::lista(Publicacion::query()->avisosVisiblesDelTorneo($torneoId)->limit(self::MAX_AVISOS)->get(['id', 'titulo', 'texto', 'creado_en']));
    }

    /**
     * @return array{proximos: list<array{mes: string, items: list<array<string, mixed>>}>, pasados: list<array<string, mixed>>}
     */
    public static function calendario(): array
    {
        $ahoraSql = Ayudas::ahoraSql();
        $hoy = HoraArgentina::hoy();

        $eventosProximos = Publicacion::query()->eventosVisibles()
            ->where('publicaciones.fecha_evento', '>=', $ahoraSql)
            ->orderBy('publicaciones.fecha_evento')->orderBy('publicaciones.id')
            ->limit(self::MAX_PROXIMOS)->get(['id', 'titulo', 'texto', 'fecha_evento']);
        $eventosPasados = Publicacion::query()->eventosVisibles()
            ->where('publicaciones.fecha_evento', '<', $ahoraSql)
            ->orderByDesc('publicaciones.fecha_evento')->orderByDesc('publicaciones.id')
            ->limit(self::MAX_PASADOS)->get(['id', 'titulo', 'texto', 'fecha_evento']);

        // Solo torneos publicados alguna vez y no cancelados. Se leen de torneos en cada pedido.
        $torneos = fn () => DB::table('torneos')->whereNotNull('publicado_en')->where('estado', '<>', 'cancelado');
        $torneosProximos = $torneos()->where('fecha_inicio', '>=', $hoy)
            ->orderBy('fecha_inicio')->orderBy('nombre')->orderBy('id')
            ->limit(self::MAX_PROXIMOS)->get(['id', 'slug', 'nombre', 'fecha_inicio']);
        $torneosPasados = $torneos()->where('fecha_inicio', '<', $hoy)
            ->orderByDesc('fecha_inicio')->orderBy('nombre')->orderByDesc('id')
            ->limit(self::MAX_PASADOS)->get(['id', 'slug', 'nombre', 'fecha_inicio']);

        $proximos = self::ordenar(self::elementos($eventosProximos, $torneosProximos), false, self::MAX_PROXIMOS);
        $pasados = self::ordenar(self::elementos($eventosPasados, $torneosPasados), true, self::MAX_PASADOS);

        $grupos = [];
        foreach ($proximos as $e) {
            $clave = substr($e['dia'], 0, 7);
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'mes' => HoraArgentina::nombreDelMes((int) substr($clave, 5, 2)).' '.substr($clave, 0, 4),
                    'items' => [],
                ];
            }
            $grupos[$clave]['items'][] = $e['item'];
        }

        return [
            'proximos' => array_values($grupos),
            'pasados' => array_map(fn (array $e) => $e['item'], $pasados),
        ];
    }

    /**
     * @param  iterable<Publicacion>  $filas
     * @return list<array{titulo: string, texto: string, fecha: string}>
     */
    private static function lista(iterable $filas): array
    {
        $salida = [];
        foreach ($filas as $p) {
            $salida[] = ['titulo' => (string) $p->titulo, 'texto' => (string) $p->texto, 'fecha' => HoraArgentina::fecha($p->creado_en)];
        }

        return $salida;
    }

    /**
     * @param  iterable<Publicacion>  $eventos
     * @param  iterable<object>  $torneos
     * @return list<array{dia: string, tipo: int, ts: int, nombre: string, id: int, item: array<string, mixed>}>
     */
    private static function elementos(iterable $eventos, iterable $torneos): array
    {
        $salida = [];
        foreach ($eventos as $p) {
            $salida[] = [
                'dia' => HoraArgentina::dia($p->fecha_evento),
                'tipo' => 0,
                'ts' => $p->fecha_evento->getTimestamp(),
                'nombre' => '',
                'id' => (int) $p->id,
                'item' => [
                    'tipo' => 'evento',
                    'fecha' => HoraArgentina::completa($p->fecha_evento),
                    'titulo' => (string) $p->titulo,
                    'texto' => (string) $p->texto,
                    'url' => null,
                ],
            ];
        }
        foreach ($torneos as $t) {
            $dia = substr((string) $t->fecha_inicio, 0, 10);
            $salida[] = [
                'dia' => $dia,
                'tipo' => 1,
                'ts' => 0,
                'nombre' => mb_strtolower((string) $t->nombre),
                'id' => (int) $t->id,
                'item' => [
                    'tipo' => 'torneo',
                    'fecha' => substr($dia, 8, 2).'/'.substr($dia, 5, 2).'/'.substr($dia, 0, 4),
                    'titulo' => 'Inicio del torneo '.$t->nombre,
                    'texto' => null,
                    'url' => '/torneos/'.$t->slug,
                ],
            ];
        }

        return $salida;
    }

    /**
     * Día (Argentina), después eventos con hora antes que torneos (por hora; por nombre), después número.
     * En "Ya pasaron" (inverso) el día y la hora van de la más reciente a la más vieja.
     *
     * @param  list<array{dia: string, tipo: int, ts: int, nombre: string, id: int, item: array<string, mixed>}>  $elementos
     * @return list<array{dia: string, tipo: int, ts: int, nombre: string, id: int, item: array<string, mixed>}>
     */
    private static function ordenar(array $elementos, bool $inverso, int $max): array
    {
        $signo = $inverso ? -1 : 1;
        usort($elementos, fn (array $a, array $b) => ($signo * ($a['dia'] <=> $b['dia']))
            ?: ($a['tipo'] <=> $b['tipo'])
            ?: ($a['tipo'] === 0 ? $signo * ($a['ts'] <=> $b['ts']) : $a['nombre'] <=> $b['nombre'])
            ?: ($signo * ($a['id'] <=> $b['id'])));

        return array_slice($elementos, 0, $max);
    }
}
