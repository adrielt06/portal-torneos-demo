<?php

namespace App\Console\Commands;

use App\Asistente\Consulta\Modo;
use App\Asistente\Consulta\PedidoAsistente;
use App\Asistente\Consulta\ReglamentoEnviado;
use App\Asistente\Consulta\ValidadorConsulta;
use App\Asistente\Servicio\ConfigAsistente;
use App\Models\Reglamento;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * LABORATORIO (no es la demo): le hace las preguntas de evaluación a un modelo de Ollama
 * que corre en la PC. Usa el mismo pedido (PedidoAsistente) y el mismo validador
 * (ValidadorConsulta) que la demo con Gemma. No escribe en la base, no usa contadores ni topes,
 * no corrige respuestas: solo mide y guarda.
 */
class LaboratorioLocal extends Command
{
    private const CARPETA = 'ia/evaluacion/';

    private const SALIDA = 'ia/laboratorio/resultados/';

    private const NUM_CTX = 8192;

    private const TIEMPO_MAXIMO_S = 180;

    /** Grupos válidos: cada uno es ia/evaluacion/<grupo>.json. */
    private const GRUPOS = ['practica', 'practica-v2', 'examen', 'examen-v2', 'examen-v3'];

    /** Grupos de examen: el archivo debe coincidir con ia/evaluacion/hash-<grupo>.sha256. */
    private const GRUPOS_DE_EXAMEN = ['examen', 'examen-v2', 'examen-v3'];

    protected $signature = 'ia:laboratorio {modelo=llama3.2:3b : Modelo de Ollama} {--grupo=practica : practica, practica-v2, examen, examen-v2 o examen-v3}';

    protected $description = 'Laboratorio local: hace las preguntas de evaluación a un modelo de Ollama en la PC y guarda las mediciones.';

    public function handle(): int
    {
        // Solo para el laboratorio en la PC: en el sitio publicado queda inerte.
        if (app()->isProduction()) {
            $this->error('El laboratorio no se ejecuta en producción.');

            return self::FAILURE;
        }

        $modelo = (string) $this->argument('modelo');
        $grupo = (string) $this->option('grupo');

        if (! in_array($grupo, self::GRUPOS, true)) {
            $this->error('Grupo inválido: usá practica, practica-v2, examen, examen-v2 o examen-v3.');

            return self::FAILURE;
        }
        if (preg_match('/^[A-Za-z0-9._:\/-]{1,80}$/', $modelo) !== 1) {
            $this->error('Nombre de modelo inválido.');

            return self::FAILURE;
        }

        $archivo = base_path(self::CARPETA.$grupo.'.json');
        if (in_array($grupo, self::GRUPOS_DE_EXAMEN, true) && ! $this->hashDelExamenCoincide($grupo, $archivo)) {
            $this->error("El examen no coincide con el hash fijado (ia/evaluacion/hash-{$grupo}.sha256). No se usa.");

            return self::FAILURE;
        }

        $preguntas = $this->leerPreguntas($archivo);
        if ($preguntas === null) {
            $this->error("No se pudo leer {$grupo}.json.");

            return self::FAILURE;
        }

        $url = rtrim((string) (env('OLLAMA_URL') ?: 'http://host.docker.internal:11434'), '/');
        if (! $this->ollamaResponde($url)) {
            $this->error('Ollama no responde en '.$url.'. Revisá que esté abierto y que OLLAMA_URL apunte a la PC.');

            return self::FAILURE;
        }

        $modo = ConfigAsistente::modoDeConfiguracion() ?? Modo::C;
        $filas = [];
        $hayErrorDeServicio = false;

        foreach ($preguntas as $p) {
            $fila = $this->preguntar($url, $modelo, $modo, $p);
            $filas[] = $fila;
            $hayErrorDeServicio = $hayErrorDeServicio || $fila['error_servicio'] !== null;
            $this->line(sprintf('%s  %s  %d ms', $fila['id'], $fila['resultado'] ?? ($fila['error_servicio'] ?? 'sin_resultado'), $fila['ms']));
        }

        $fecha = date('Y-m-d');
        $ruta = base_path(self::SALIDA.preg_replace('/[^A-Za-z0-9._-]+/', '-', $modelo)."-{$grupo}-{$fecha}.json");
        if (! is_dir(dirname($ruta)) && ! @mkdir(dirname($ruta), 0775, true) && ! is_dir(dirname($ruta))) {
            $this->error('No se pudo crear la carpeta de resultados.');

            return self::FAILURE;
        }

        $salida = [
            'modelo' => $modelo,
            'lugar' => 'laboratorio local (Ollama en la PC)',
            'grupo' => $grupo,
            'fecha' => $fecha,
            'configuracion' => [
                'num_ctx' => self::NUM_CTX,
                'num_predict' => PedidoAsistente::MAX_COMPLETION_TOKENS,
                'temperature' => 'no se envía (igual que la demo; vale el valor por defecto de Ollama)',
                'format' => 'json',
                'stream' => false,
                'modo_del_pedido' => $modo->value,
            ],
            'resumen' => $this->resumen($filas),
            'filas' => $filas,
        ];

        // Si la respuesta del modelo trae UTF-8 inválido se reemplaza el carácter; cualquier otro
        // error de codificación corta el comando en lugar de escribir un archivo vacío.
        $json = json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        if (file_put_contents($ruta, $json."\n") === false) {
            $this->error('No se pudo escribir el archivo de resultados.');

            return self::FAILURE;
        }

        $this->info('Guardado en '.self::SALIDA.basename($ruta));

        return $hayErrorDeServicio ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<array<string, mixed>>|null */
    private function leerPreguntas(string $archivo): ?array
    {
        $json = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;

        return is_array($json) && is_array($json['preguntas'] ?? null) ? array_values($json['preguntas']) : null;
    }

    private function hashDelExamenCoincide(string $grupo, string $archivo): bool
    {
        $fijado = @file_get_contents(base_path(self::CARPETA.'hash-'.$grupo.'.sha256'));
        if ($fijado === false || ! is_file($archivo)) {
            return false;
        }
        $esperado = strtolower(strtok(trim($fijado), ' ') ?: '');

        return hash_equals($esperado, hash_file('sha256', $archivo));
    }

    private function ollamaResponde(string $url): bool
    {
        try {
            return Http::connectTimeout(3)->timeout(5)->get($url.'/api/version')->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function preguntar(string $url, string $modelo, Modo $modo, array $p): array
    {
        $id = (string) ($p['id'] ?? '?');
        $fila = [
            'id' => $id, 'ms' => 0, 'tokens_entrada' => null, 'tokens_salida' => null,
            'tokens_por_segundo' => null, 'carga_ms' => null,
            'json_valido' => null, 'esquema_ok' => null, 'cita_valida' => null, 'cifras_ok' => null,
            'resultado' => null, 'motivo' => null, 'articulos_citados' => null,
            'error_servicio' => null, 'respuesta_cruda' => null,
        ];

        // El reglamento sale de la base (solo lectura), por torneo y versión, igual que en la demo.
        $reglamento = Reglamento::query()
            ->whereHas('torneo', fn ($q) => $q->where('slug', $p['torneo'] ?? ''))
            ->where('version', (int) ($p['reglamento_version'] ?? 0))
            ->with(['torneo', 'articulos'])
            ->first();
        if ($reglamento === null) {
            $fila['error_servicio'] = 'reglamento_no_encontrado';

            return $fila;
        }

        $pedido = new PedidoAsistente($modo, ReglamentoEnviado::desdeModelo($reglamento), (string) ($p['pregunta'] ?? ''));

        $inicio = hrtime(true);
        try {
            $resp = Http::connectTimeout(5)->timeout(self::TIEMPO_MAXIMO_S)->post($url.'/api/chat', [
                'model' => $modelo,
                'messages' => $pedido->cuerpo()['messages'],
                'stream' => false,
                'format' => 'json',
                'options' => [
                    'num_ctx' => self::NUM_CTX,
                    'num_predict' => PedidoAsistente::MAX_COMPLETION_TOKENS,
                ],
            ]);
        } catch (ConnectionException) {
            $fila['ms'] = (int) round((hrtime(true) - $inicio) / 1e6);
            $fila['error_servicio'] = 'conexion_o_tiempo';

            return $fila;
        }
        $fila['ms'] = (int) round((hrtime(true) - $inicio) / 1e6);

        if (! $resp->successful()) {
            $fila['error_servicio'] = 'http_'.$resp->status();

            return $fila;
        }

        $d = $resp->json();
        $d = is_array($d) ? $d : [];
        $contenido = $d['message']['content'] ?? null;
        $entrada = $this->entero($d['prompt_eval_count'] ?? null);
        $salida = $this->entero($d['eval_count'] ?? null);
        $evalNs = $this->entero($d['eval_duration'] ?? null);
        $cargaNs = $this->entero($d['load_duration'] ?? null);

        $fila['tokens_entrada'] = $entrada;
        $fila['tokens_salida'] = $salida;
        $fila['tokens_por_segundo'] = ($salida !== null && $evalNs !== null && $evalNs > 0) ? round($salida / ($evalNs / 1e9), 2) : null;
        $fila['carga_ms'] = $cargaNs !== null ? (int) round($cargaNs / 1e6) : null;
        $fila['respuesta_cruda'] = is_string($contenido) ? $contenido : null;

        // Mismo validador que la demo: se le entrega la respuesta con la forma de Cloudflare (choices + usage).
        $cuerpo = json_encode(['choices' => [['message' => ['content' => $contenido], 'finish_reason' => $d['done_reason'] ?? null]],
            'usage' => ['prompt_tokens' => $entrada, 'completion_tokens' => $salida]]);
        $r = ValidadorConsulta::evaluar(200, (string) $cuerpo, $fila['ms'], $pedido);

        $fila['json_valido'] = $r->jsonValido;
        $fila['esquema_ok'] = $r->esquemaOk;
        $fila['cita_valida'] = $r->citaValida;
        $fila['cifras_ok'] = $r->cifrasOk;
        $fila['resultado'] = $r->tipo === 'error' ? 'error:'.$r->categoriaError : $r->tipo;
        $fila['motivo'] = $r->motivoValidacion;
        $fila['articulos_citados'] = $r->articulosCitados;

        return $fila;
    }

    private function entero(mixed $v): ?int
    {
        return is_int($v) && $v >= 0 ? $v : null;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, mixed>
     */
    private function resumen(array $filas): array
    {
        $ms = array_map(fn ($f) => $f['ms'], array_filter($filas, fn ($f) => $f['error_servicio'] === null));
        sort($ms);
        $n = count($ms);
        $mediana = $n === 0 ? null : ($n % 2 ? $ms[intdiv($n, 2)] : (int) round(($ms[$n / 2 - 1] + $ms[$n / 2]) / 2));
        $suma = fn (string $c) => array_sum(array_map(fn ($f) => $f[$c] ?? 0, $filas));
        $cuenta = [];
        foreach ($filas as $f) {
            $k = $f['resultado'] ?? ('sin_respuesta:'.$f['error_servicio']);
            $cuenta[$k] = ($cuenta[$k] ?? 0) + 1;
        }

        return [
            'preguntas' => count($filas),
            'con_respuesta_medida' => $n,
            'ms_mediana' => $mediana,
            'ms_maximo' => $n === 0 ? null : max($ms),
            'tokens_entrada_total' => $suma('tokens_entrada'),
            'tokens_salida_total' => $suma('tokens_salida'),
            'por_resultado' => $cuenta,
            'errores_de_servicio' => count(array_filter($filas, fn ($f) => $f['error_servicio'] !== null)),
        ];
    }
}
