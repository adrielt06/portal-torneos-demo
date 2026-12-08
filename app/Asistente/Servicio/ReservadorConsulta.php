<?php

namespace App\Asistente\Servicio;

use App\Models\ConsultaAsistente;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Reserva el uso de una llamada a Cloudflare en una transacción corta (contrato, 4.2 paso 8 y 9.2).
 *
 * El tope lo garantiza la base: la primera sentencia de cada transacción toma el cerrojo
 * (SELECT ... FOR UPDATE sobre la única fila de asistente_cerrojo), que serializa TODAS las
 * reservas del sitio; la unicidad de clave_idempotencia respalda el cerrojo. Al volver de cada
 * método la transacción ya terminó con COMMIT y el cerrojo está suelto: nunca se llama a la IA
 * con una transacción abierta.
 */
final class ReservadorConsulta
{
    /**
     * Reserva una consulta nueva (o encuentra la existente con esa clave).
     * Orden: clave repetida, consulta en curso en el sitio, cuenta por hora, cuenta por día
     * (con el tope del rol: administrador 30 por hora y 30 por día, jugador 10 por hora y 5 por día), sitio por día, sitio por mes.
     */
    public function reservar(
        string $clave,
        int $usuarioId,
        bool $esAdministrador,
        int $torneoId,
        int $reglamentoId,
        string $preguntaHmac,
        int $preguntaLargo,
        string $modo,
    ): Reserva {
        try {
            return DB::transaction(function () use ($clave, $usuarioId, $esAdministrador, $torneoId, $reglamentoId, $preguntaHmac, $preguntaLargo, $modo) {
                $this->tomarCerrojo();

                // El reloj se lee con el cerrojo ya tomado.
                $v = Ventanas::ahora();

                // 1. Misma clave: no se llama.
                $existente = ConsultaAsistente::query()->where('clave_idempotencia', $clave)->first();
                if ($existente !== null) {
                    return new Reserva(Reserva::EXISTENTE, $existente);
                }

                // 2. Otra consulta en curso en el sitio (reservada de menos de 60 s).
                $enCurso = ConsultaAsistente::query()
                    ->where('estado', ConsultaAsistente::ESTADO_RESERVADA)
                    ->where('creada_en', '>', Ventanas::sql($v->ahora->subSeconds(ConfigAsistente::SEGUNDOS_EN_CURSO)))
                    ->exists();
                if ($enCurso) {
                    return new Reserva(Reserva::OCUPADO);
                }

                // 3. Topes. Con N usados y tope T, se frena si N + 1 > T, es decir, N >= T.
                // Todas las cuentas se revisan, cada una con el tope de su rol (D-079).
                if (Contadores::cuentaHora($usuarioId, $v) >= ConfigAsistente::topeCuentaHora($esAdministrador)) {
                    return new Reserva(Reserva::TOPE, null, 'limite_cuenta_hora', $v->segundosHasta($v->finHora));
                }

                $usadasCuentaDia = Contadores::cuentaDia($usuarioId, $v);
                if ($usadasCuentaDia >= ConfigAsistente::topeCuentaDia($esAdministrador)) {
                    return new Reserva(Reserva::TOPE, null, 'limite_cuenta_dia', $v->segundosHasta($v->finDia));
                }

                // El sitio frena a todas las cuentas, administrador incluido.
                $sitioDia = Contadores::sitioDia($v);
                if ($sitioDia >= ConfigAsistente::topeSitioDia()) {
                    return new Reserva(Reserva::TOPE, null, 'limite_sitio_dia', $v->segundosHasta($v->finDia));
                }

                $sitioMes = Contadores::sitioMes($v);
                if ($sitioMes >= ConfigAsistente::topeSitioMes()) {
                    return new Reserva(Reserva::TOPE, null, 'limite_sitio_mes', $v->segundosHasta($v->finMes));
                }

                // 4. Reserva: la fila ya cuenta en la hora y en el sitio (llamadas_enviadas = 1).
                $fila = new ConsultaAsistente;
                $fila->fill([
                    'clave_idempotencia' => $clave,
                    'pregunta_hmac' => $preguntaHmac,
                    'pregunta_largo' => $preguntaLargo,
                    'modo' => $modo,
                ]);
                $fila->usuario_id = $usuarioId;
                $fila->torneo_id = $torneoId;
                $fila->reglamento_id = $reglamentoId;
                $fila->estado = ConsultaAsistente::ESTADO_RESERVADA;
                $fila->llamadas_enviadas = 1;
                $fila->creada_en = $v->ahora;
                $fila->save();

                return new Reserva(Reserva::RESERVADA, $fila, null, 0, $usadasCuentaDia, $sitioDia + 1, $sitioMes + 1);
            });
        } catch (UniqueConstraintViolationException) {
            // Respaldo: la clave ya estaba (no debería pasar con el cerrojo).
            $existente = ConsultaAsistente::query()->where('clave_idempotencia', $clave)->first();

            return $existente === null
                ? new Reserva(Reserva::OCUPADO)
                : new Reserva(Reserva::EXISTENTE, $existente);
        }
    }

    /**
     * Reserva el reintento de conexión (contrato, 9.2): con el mismo cerrojo, revisa el tope del
     * sitio y, si permite una llamada más, sube llamadas_enviadas a 2. Los topes de la cuenta no
     * se tocan (es el mismo intento de la persona). Devuelve false si no se puede reintentar.
     * Los contadores se miran en el día y el mes de la reserva (la fila ya cuenta 1 en ellos).
     */
    public function reservarReintento(ConsultaAsistente $fila): bool
    {
        return DB::transaction(function () use ($fila) {
            $this->tomarCerrojo();

            $v = new Ventanas($fila->creada_en);

            if (Contadores::sitioDia($v) >= ConfigAsistente::topeSitioDia()
                || Contadores::sitioMes($v) >= ConfigAsistente::topeSitioMes()) {
                return false;
            }

            ConsultaAsistente::query()->whereKey($fila->getKey())->update(['llamadas_enviadas' => 2]);
            $fila->llamadas_enviadas = 2;
            $fila->syncOriginalAttribute('llamadas_enviadas');

            return true;
        });
    }

    /**
     * Primera sentencia de la transacción. Es la única fila que se bloquea, así que no hay orden
     * entre varios bloqueos ni interbloqueos posibles.
     */
    private function tomarCerrojo(): void
    {
        $fila = DB::select('select id from asistente_cerrojo where id = 1 for update');

        if ($fila === []) {
            // Falta la fila estructural: sin cerrojo no se reserva nada. FallaDeBase la trata como
            // un problema de la base (503), sin detalle.
            throw new PDOException('cerrojo ausente');
        }
    }
}
