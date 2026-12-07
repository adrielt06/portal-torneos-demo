<?php

namespace Tests\Feature\Amistades;

/**
 * Textos del contrato docs/contratos/amistades-e-inscripcion.md, tal cual (secciones 8.1 y 8.2).
 */
final class Mensajes
{
    public const ENVIADA = 'Solicitud enviada.';

    public const ACEPTADA = 'Solicitud aceptada.';

    public const RECHAZADA = 'Solicitud rechazada.';

    public const CANCELADA = 'Solicitud cancelada.';

    public const ELIMINADA = 'Amistad eliminada.';

    public const BLOQUEADO = 'Usuario bloqueado. No se enterará.';

    public const DESBLOQUEADO = 'Usuario desbloqueado.';

    public const BLOQUEASTE = 'Bloqueaste a esa persona. Desbloqueala para enviarle una solicitud.';

    public const INSCRIPCION_OK = 'Inscripción confirmada. Tu equipo ya tiene lugar en el torneo.';

    public const INSCRIPCION_REPETIDA = 'Tu inscripción ya estaba registrada.';

    public const BAJA_OK = 'Inscripción dada de baja. El lugar quedó libre.';

    public const BAJA_REPETIDA = 'La inscripción ya estaba dada de baja.';

    public const SALIO = 'Saliste del equipo.';

    public const NO_ES_AMIGO = 'Solo podés elegir a tus amigos. Para sumar a alguien, enviale primero una solicitud de amistad.';

    public const CUPO_COMPLETO = 'El cupo de este torneo se completó.';

    public const CERRADAS = 'Las inscripciones de este torneo están cerradas.';

    public const NO_HABILITADA = 'Este torneo todavía no tiene inscripciones abiertas.';

    public const OCUPADO = 'Hay mucha demanda en este momento. Probá de nuevo en unos segundos.';
}
