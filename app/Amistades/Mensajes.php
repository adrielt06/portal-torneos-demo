<?php

namespace App\Amistades;

/**
 * Textos del contrato amistades-e-inscripcion.md (secciones 8.1 y 8.2). Cada error lleva un código
 * (el valor de data-error en la página) y un mensaje en español.
 */
final class Mensajes
{
    // Comunes
    public const SIN_PERMISO = 'No tenés permiso para hacer eso.';

    public const NO_EXISTE = 'La página que buscás no existe.';

    // Amistades
    public const SOLICITUD_ENVIADA = 'Solicitud enviada.';

    public const SOLICITUD_ACEPTADA = 'Solicitud aceptada.';

    public const SOLICITUD_RECHAZADA = 'Solicitud rechazada.';

    public const SOLICITUD_CANCELADA = 'Solicitud cancelada.';

    public const AMISTAD_ELIMINADA = 'Amistad eliminada.';

    public const USUARIO_BLOQUEADO = 'Usuario bloqueado. No se enterará.';

    public const USUARIO_DESBLOQUEADO = 'Usuario desbloqueado.';

    public const DESTINO_INVALIDO = 'Escribí el apodo o el código de amigo de la persona, pero no los dos.';

    public const CODIGO_INVALIDO = 'Escribí el código de amigo: 8 letras y números.';

    public const CODIGO_INEXISTENTE = 'No encontramos a nadie con ese código.';

    public const A_UNO_MISMO = 'No podés enviarte una solicitud a vos mismo.';

    public const APODO_INVALIDO = 'Escribí el apodo completo de la persona: de 3 a 30 caracteres.';

    public const APODO_INEXISTENTE = 'No encontramos a nadie con ese apodo.';

    public const YA_SON_AMIGOS = 'Ya son amigos.';

    public const SOLICITUD_RECIBIDA = 'Esa persona ya te envió una solicitud. Aceptala en "Solicitudes recibidas".';

    public const TOPE_SOLICITUDES = 'Tenés 20 solicitudes pendientes. Cancelá alguna o esperá una respuesta.';

    public const TOPE_AMIGOS = 'Llegaste al máximo de 50 amigos.';

    public const TOPE_AMIGOS_OTRA_PERSONA = 'Esa persona alcanzó el máximo de amigos.';

    public const TOPE_RECIBIDAS_OTRA_PERSONA = 'Esa persona tiene demasiadas solicitudes pendientes. Probá más tarde.';

    public const TOPE_BLOQUEOS = 'Llegaste al máximo de 100 personas bloqueadas.';

    public const BLOQUEASTE = 'Bloqueaste a esa persona. Desbloqueala para enviarle una solicitud.';

    public const SOLICITUD_NO_PENDIENTE = 'Esa solicitud ya no está pendiente.';

    public const AMISTAD_NO_ACTIVA = 'Esa amistad no está activa.';

    // Inscripción
    public const INSCRIPCION_CONFIRMADA = 'Inscripción confirmada. Tu equipo ya tiene lugar en el torneo.';

    public const INSCRIPCION_REPETIDA = 'Tu inscripción ya estaba registrada.';

    public const BAJA_OK = 'Inscripción dada de baja. El lugar quedó libre.';

    public const BAJA_REPETIDA = 'La inscripción ya estaba dada de baja.';

    public const SALIDA_OK = 'Saliste del equipo.';

    public const SALIDA_CON_BAJA = 'Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre.';

    public const NOMBRE_INVALIDO = 'El nombre del equipo debe tener entre 3 y 40 caracteres: letras, números, espacios, guion, guion bajo o punto.';

    public const INTEGRANTE_REPETIDO = 'Elegiste a la misma persona más de una vez.';

    public const INTEGRANTE_PROPIO = 'Ya sos parte del equipo: elegí a otras personas.';

    public const SUPLENTE_NO_PERMITIDO = 'Este torneo no admite suplente.';

    public const REGLAMENTO_SIN_ACEPTAR = 'Tenés que aceptar el reglamento del torneo.';

    public const CLAVE_INVALIDA = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    public const NO_HABILITADA = 'Este torneo todavía no tiene inscripciones abiertas.';

    public const CERRADAS = 'Las inscripciones de este torneo están cerradas.';

    public const CUPO_COMPLETO = 'El cupo de este torneo se completó.';

    public const SIN_REGLAMENTO = 'Este torneo todavía no tiene reglamento publicado.';

    public const REGLAMENTO_CAMBIADO = 'El reglamento del torneo cambió. Leé la versión vigente y volvé a aceptarla.';

    public const CAPITAN_YA_INSCRIPTO = 'Ya estás inscripto en este torneo.';

    public const NO_ES_AMIGO = 'Solo podés elegir a tus amigos. Para sumar a alguien, enviale primero una solicitud de amistad.';

    public const NOMBRE_REPETIDO = 'Ya hay un equipo con ese nombre en este torneo. Elegí otro.';

    public const OCUPADO = 'Hay mucha demanda en este momento. Probá de nuevo en unos segundos.';

    public const BAJA_SOLO_CAPITAN = 'Solo el capitán puede dar de baja al equipo.';

    public const BAJA_CONFIRMAR = 'Confirmá la baja marcando la casilla.';

    public const BAJA_COMENZADO = 'El torneo ya comenzó: no se puede dar de baja la inscripción.';

    public const SALIR_CAPITAN = 'El capitán no puede salir: dá de baja al equipo.';

    public const SALIR_CONFIRMAR = 'Confirmá la salida marcando la casilla.';

    public const SALIR_COMENZADO = 'El torneo ya comenzó: no se puede salir del equipo.';

    // Panel del administrador (11/12): torneo cancelado y equipo descalificado.
    public const TORNEO_CANCELADO = 'Este torneo fue cancelado.';

    public const BAJA_TORNEO_CANCELADO = 'El torneo fue cancelado: no se puede dar de baja la inscripción.';

    public const SALIR_TORNEO_CANCELADO = 'El torneo fue cancelado: no se puede salir del equipo.';

    public const BAJA_DESCALIFICADA = 'Tu equipo fue descalificado: no se puede dar de baja.';

    public static function integrantesCantidad(int $n): string
    {
        return 'Elegí exactamente '.($n === 1 ? '1 amigo' : $n.' amigos').' para completar el equipo.';
    }

    public static function integranteOcupado(string $apodo): string
    {
        return $apodo.' ya está inscripto en otro equipo de este torneo.';
    }

    public static function limite(int $segundos): string
    {
        $minutos = (int) ceil(max(1, $segundos) / 60);

        return "Hiciste demasiados intentos. Probá de nuevo en {$minutos} minutos.";
    }
}
