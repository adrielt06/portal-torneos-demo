<?php

namespace App\Asistente\Panel;

use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Contadores;
use App\Asistente\Servicio\Estado\AlmacenEstado;
use App\Asistente\Servicio\Estado\LecturaEstado;
use App\Asistente\Servicio\Ventanas;
use App\Models\ConsultaAsistente;
use Illuminate\Support\Facades\DB;

/**
 * Cifras y alertas del panel de uso (contrato panel-de-uso.md). Solo lectura: consultas agregadas
 * sobre consultas_asistente; no escribe, no llama a la IA y no registra eventos. Si la base falla,
 * la excepción sube sin atrapar (la respuesta es el 503 general, sin cifras parciales).
 */
final class PanelDeUso
{
    public const NEURONAS_REFERENCIA_DIA = 10000;

    public const NEURONAS_ALTAS = 4000; // D-094 (antes 6000)

    public function __construct(private readonly Ventanas $v) {}

    public static function crear(): self
    {
        return new self(Ventanas::ahora());
    }

    /**
     * Estado del asistente sin escribir: si la fila no existe, devuelve el estado por defecto
     * (cerrado, sin fallas ni apagados) en memoria, sin crearla.
     */
    public function leerEstado(): LecturaEstado
    {
        $fila = AlmacenEstado::fila()->first();

        if ($fila === null) {
            $fila = (object) [
                'estado' => 'cerrado', 'fallas_seguidas' => 0, 'primera_falla_en' => null, 'abierto_hasta' => null,
                'prueba_vence_en' => null, 'apagado_manual' => false, 'apagado_por_clave' => false,
                'ultima_categoria_error' => null, 'cambiado_en' => null, 'motivo_cambio' => null,
            ];
        }

        return LecturaEstado::desdeFila($fila, $this->v->ahora);
    }

    /**
     * @return array{
     *   ahoraUtc: string, ahoraAr: string,
     *   topes: list<array{titulo: string, valor: int, tope: int, porcentaje: int, nivel: string}>,
     *   consultasHoy: int, neuronas: string, neuronasPorcentaje: int, tokensEntrada: string, tokensSalida: string,
     *   sinDato: int, latenciaMs: ?string, fallas: array<string, int>, alertas: list<array{nivel: string, texto: string}>
     * }
     */
    public function calcular(int $usuarioId, LecturaEstado $estado, bool $habilitado): array
    {
        $v = $this->v;

        // Una sola consulta agregada para "hoy"; la mediana ignora los ms nulos por definición.
        $hoy = DB::selectOne(
            'SELECT COALESCE(SUM(llamadas_enviadas), 0) AS llamadas,
                    COUNT(*) AS consultas,
                    SUM(neuronas) AS neuronas,
                    SUM(tokens_entrada) AS tokens_entrada,
                    SUM(tokens_salida) AS tokens_salida,
                    COUNT(*) FILTER (WHERE neuronas IS NULL OR tokens_entrada IS NULL OR tokens_salida IS NULL) AS sin_dato,
                    percentile_cont(0.5) WITHIN GROUP (ORDER BY ms) AS mediana
               FROM consultas_asistente
              WHERE creada_en >= ? AND creada_en < ?',
            [Ventanas::sql($v->inicioDia), Ventanas::sql($v->finDia)]
        );

        $filasFallas = DB::select(
            'SELECT categoria_error, COUNT(*) AS n
               FROM consultas_asistente
              WHERE creada_en >= ? AND creada_en < ? AND categoria_error IS NOT NULL
              GROUP BY categoria_error',
            [Ventanas::sql($v->inicioDia), Ventanas::sql($v->finDia)]
        );

        $fallas = array_fill_keys(ConsultaAsistente::CATEGORIAS_ERROR, 0);
        foreach ($filasFallas as $fila) {
            if (array_key_exists($fila->categoria_error, $fallas)) {
                $fallas[$fila->categoria_error] = (int) $fila->n;
            }
        }

        $llamadasHoy = (int) $hoy->llamadas;
        $llamadasMes = Contadores::sitioMes($v);
        $intentosHora = Contadores::cuentaHora($usuarioId, $v);
        $respondidasDia = Contadores::cuentaDia($usuarioId, $v);

        $topeDia = ConfigAsistente::topeSitioDia();
        $topeMes = ConfigAsistente::topeSitioMes();
        $topeHora = ConfigAsistente::topeCuentaHora(true);
        $topeRespondidas = ConfigAsistente::topeCuentaDia(true);

        $topes = [
            $this->tope('Llamadas del sitio hoy', $llamadasHoy, $topeDia),
            $this->tope('Llamadas del sitio este mes', $llamadasMes, $topeMes),
            $this->tope('Mi cuenta: intentos esta hora', $intentosHora, $topeHora),
            $this->tope('Mi cuenta: respondidas hoy', $respondidasDia, $topeRespondidas),
        ];

        // numeric de PostgreSQL llega como texto; las nulas no aportan a la suma.
        $neuronas = $hoy->neuronas === null ? 0.0 : (float) $hoy->neuronas;

        return [
            'ahoraUtc' => $v->ahora->format('Y-m-d H:i').' UTC',
            'ahoraAr' => $v->ahora->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d H:i').' (hora de Argentina)',
            'topes' => $topes,
            'consultasHoy' => (int) $hoy->consultas,
            'neuronas' => number_format($neuronas, 2, ',', '.'),
            'neuronasPorcentaje' => (int) floor($neuronas * 100 / self::NEURONAS_REFERENCIA_DIA),
            'tokensEntrada' => number_format((int) $hoy->tokens_entrada, 0, ',', '.'),
            'tokensSalida' => number_format((int) $hoy->tokens_salida, 0, ',', '.'),
            'sinDato' => (int) $hoy->sin_dato,
            'latenciaMs' => $hoy->mediana === null ? null : number_format((float) $hoy->mediana, 0, ',', '.'),
            'fallas' => $fallas,
            'alertas' => $this->alertas($topes, $neuronas, $estado, $habilitado, $fallas['limite_cloudflare'] > 0),
        ];
    }

    /** @return array{titulo: string, valor: int, tope: int, porcentaje: int, nivel: string} */
    private function tope(string $titulo, int $valor, int $tope): array
    {
        // Tope 0: alcanzado, sin dividir por cero.
        $nivel = match (true) {
            $tope <= 0 || $valor >= $tope => 'critica',
            $valor * 100 >= 80 * $tope => 'aviso',
            default => 'normal',
        };
        $porcentaje = $tope <= 0 ? 100 : (int) floor($valor * 100 / $tope);

        return ['titulo' => $titulo, 'valor' => $valor, 'tope' => $tope, 'porcentaje' => $porcentaje, 'nivel' => $nivel];
    }

    /**
     * @param  list<array{titulo: string, valor: int, tope: int, porcentaje: int, nivel: string}>  $topes
     * @return list<array{nivel: string, texto: string}>
     */
    private function alertas(array $topes, float $neuronas, LecturaEstado $estado, bool $habilitado, bool $limiteProveedor): array
    {
        $alertas = [];

        if (in_array($estado->estado, ['abierto', 'prueba'], true)) {
            $alertas[] = ['nivel' => 'critica', 'texto' => 'El disyuntor está '.($estado->estado === 'abierto' ? 'abierto' : 'en prueba de reapertura').': el asistente está en pausa por fallas.'];
        }
        if ($estado->apagadoPorClave) {
            $alertas[] = ['nivel' => 'critica', 'texto' => 'La clave de Cloudflare no funciona. Reemplazala en Render y encendé el asistente.'];
        }

        foreach ($topes as $t) {
            if ($t['nivel'] === 'critica') {
                $alertas[] = ['nivel' => 'critica', 'texto' => 'Crítica: '.$t['titulo'].' alcanzó el tope ('.$t['valor'].' de '.$t['tope'].', '.$t['porcentaje'].' %).'];
            } elseif ($t['nivel'] === 'aviso') {
                $alertas[] = ['nivel' => 'aviso', 'texto' => 'Aviso: '.$t['titulo'].': '.$t['valor'].' de '.$t['tope'].' ('.$t['porcentaje'].' %).'];
            }
        }

        if ($neuronas >= self::NEURONAS_ALTAS) {
            $alertas[] = ['nivel' => 'aviso', 'texto' => 'Aviso: según el cálculo del sitio, las neuronas de hoy llegaron a 4.000 o más del límite de Cloudflare de 10.000 por día. El dato oficial está en el panel de Cloudflare.'];
        }
        if ($estado->apagadoManual) {
            $alertas[] = ['nivel' => 'aviso', 'texto' => 'El asistente está apagado a mano.'];
        }
        if (! $habilitado) {
            $alertas[] = ['nivel' => 'aviso', 'texto' => 'El interruptor del despliegue (ASISTENTE_HABILITADO) está apagado.'];
        }
        if ($limiteProveedor) {
            $alertas[] = ['nivel' => 'aviso', 'texto' => 'Hoy el proveedor informó límite de cupo (limite_cloudflare).'];
        }

        return $alertas;
    }
}
