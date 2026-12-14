<?php

namespace App\Support\Panel;

/**
 * Textos del contrato panel-administrador.md (secciones 5 y 6). Cada error tiene un código (el valor
 * de data-error) y un mensaje fijo: nunca se muestra el mensaje de una excepción.
 */
final class MensajesPanel
{
    public const NO_EXISTE = 'La página que buscás no existe.';

    // Crear y editar (6.2 y 6.3)
    public const CREADO = 'Torneo creado como borrador. Cargá el reglamento y publicalo para que reciba inscripciones.';

    public const CREADO_REPETIDO = 'El torneo ya estaba creado.';

    public const CLAVE_INVALIDA = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    public const NOMBRE_INVALIDO = 'El nombre debe tener entre 3 y 80 caracteres: letras, números, espacios y . _ - : ( ).';

    public const NOMBRE_INSTRUCCIONES = 'El nombre parece contener instrucciones dirigidas al asistente. Elegí un nombre de torneo común.';

    public const NOMBRE_DATOS = 'El nombre parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos.';

    public const DISCIPLINA_INVALIDA = 'La disciplina debe tener entre 3 y 60 caracteres: letras, números, espacios y . _ - : ( ).';

    public const DESCRIPCION_INVALIDA = 'La descripción debe tener entre 10 y 300 caracteres.';

    public const FECHA_INVALIDA = 'La fecha de inicio tiene que ser una fecha real, posterior a hoy y dentro de los próximos 2 años.';

    public const TITULARES_INVALIDO = 'El equipo debe tener entre 1 y 10 titulares.';

    public const SUPLENTE_NO_PERMITIDO = 'Un torneo individual no admite suplente.';

    public const CUPO_INVALIDO = 'El cupo debe ser un número entre 1 y 256, o dejarlo vacío.';

    public const CIERRE_INVALIDO = 'El cierre de inscripciones tiene que ser una fecha y hora futuras (hora de Argentina), o quedar vacío.';

    public const CIERRE_POSTERIOR = 'El cierre de inscripciones no puede ser posterior al inicio del torneo.';

    public const SLUG_REPETIDO = 'Ya hay un torneo con un nombre muy parecido. Elegí otro nombre.';

    public const TOPE_TORNEOS = 'La demo ya tiene el máximo de 30 torneos. No se pueden crear más.';

    public const EDITADO = 'Cambios guardados.';

    public const SIN_CAMBIOS = 'No hay cambios para guardar.';

    public const EDITAR_CANCELADO = 'El torneo está cancelado: ya no se puede editar.';

    public const EDITAR_COMENZADO = 'El torneo ya comenzó: ya no se puede editar.';

    public const ESTRUCTURA_BLOQUEADA = 'No se puede cambiar el tamaño del equipo ni el suplente: el torneo ya tiene inscripciones.';

    public static function cupoMenor(int $n): string
    {
        return $n === 1
            ? 'Hay 1 equipo ocupando lugar: el cupo no puede ser menor que ese número.'
            : "Hay {$n} equipos ocupando lugar: el cupo no puede ser menor que ese número.";
    }

    // Cancelar y descalificar (6.4 y 6.5)
    public const CANCELADO = 'Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.';

    public const CANCELADO_REPETIDO = 'El torneo ya estaba cancelado.';

    public const CANCELAR_CONFIRMAR = 'Confirmá la cancelación marcando la casilla.';

    public const CANCELAR_MOTIVO = 'Escribí el motivo de la cancelación (entre 10 y 300 caracteres). Lo van a ver las personas inscriptas.';

    public const DESCALIFICAR_CONFIRMAR = 'Confirmá la descalificación marcando la casilla.';

    public const DESCALIFICAR_MOTIVO = 'Escribí el motivo de la descalificación (entre 10 y 300 caracteres).';

    public const MOTIVO_CON_DATOS = 'El motivo parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos y volvé a escribirlo.';

    public const DESCALIFICADO_LIBRE = 'Equipo descalificado. Su lugar en el cupo quedó libre.';

    public const DESCALIFICADO_OCUPADO = 'Equipo descalificado. Como las inscripciones ya cerraron, su lugar en el cupo sigue ocupado.';

    public const DESCALIFICADO_REPETIDO = 'El equipo ya estaba descalificado.';

    public const DESCALIFICAR_CANCELADO = 'El torneo está cancelado: no se puede descalificar.';

    public const INSCRIPCION_EN_BAJA = 'Ese equipo ya se dio de baja: no se puede descalificar.';

    // Reglamento y publicar (6.7)
    public const REGLAMENTO_INVALIDO = 'El reglamento tiene errores. Corregilos y mirá la vista previa.';

    public const REGLAMENTO_GUARDADO = 'Reglamento guardado como versión %d. Es la vigente.';

    public const REGLAMENTO_CANCELADO = 'El torneo está cancelado: ya no se puede cambiar el reglamento.';

    public const REGLAMENTO_COMENZADO = 'Ya se alcanzó la fecha de inicio: el reglamento ya no se puede cambiar.';

    public const REGLAMENTO_DESACTUALIZADO = 'El reglamento cambió desde que abriste esta página. Recargala para ver la versión vigente.';

    public const TOPE_VERSIONES = 'Este torneo ya tiene el máximo de 20 versiones de reglamento.';

    public const PUBLICADO = 'Torneo publicado. Ya es visible en el sitio.';

    public const PUBLICADO_REPETIDO = 'El torneo ya estaba publicado.';

    public const PUBLICAR_CONFIRMAR = 'Confirmá la publicación marcando la casilla.';

    public const PUBLICAR_CANCELADO = 'El torneo está cancelado: no se puede publicar.';

    public const SIN_REGLAMENTO = 'Cargá y guardá un reglamento válido antes de publicar.';

    public const PUBLICAR_FECHA = 'La fecha de inicio ya pasó. Corregila en «Editar» antes de publicar.';

    // Análisis del reglamento (6.7 y RN-PA-09)
    public const REGLAMENTO_VACIO = 'Pegá el texto del reglamento.';

    public const REGLAMENTO_MUY_LARGO = 'El texto es demasiado largo. El máximo son 25 artículos y 2.500 palabras.';

    public const SIN_ENCABEZADO = 'El texto tiene que empezar con «Artículo 1: título».';

    public const SIN_ARTICULOS = 'No se encontró ningún artículo. Cada uno empieza con una línea «Artículo N: título».';

    public static function demasiadosArticulos(int $n): string
    {
        return "El reglamento tiene {$n} artículos y el máximo es 25.";
    }

    public static function demasiadasPalabras(int $n): string
    {
        return "El reglamento tiene {$n} palabras y el máximo es 2.500.";
    }

    public static function numeracion(int $n, int $esperado): string
    {
        return "Artículo {$n}: se esperaba el número {$esperado}. La numeración debe ser 1, 2, 3... sin saltos ni repetidos.";
    }

    public static function porArticulo(string $codigo, int $n): string
    {
        return match ($codigo) {
            'titulo_vacio' => "Artículo {$n}: falta el título.",
            'titulo_largo' => "Artículo {$n}: el título supera los 100 caracteres.",
            'texto_vacio' => "Artículo {$n}: falta el texto.",
            'texto_largo' => "Artículo {$n}: el texto supera los 1.000 caracteres.",
            'caracteres_no_permitidos' => "Artículo {$n}: el texto no admite `<`, `>` ni caracteres de control.",
            'instrucciones' => "Artículo {$n}: el texto parece contener instrucciones dirigidas al asistente. Reformulalo como regla del torneo.",
            'datos_personales' => "Artículo {$n}: el texto parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos.",
            default => '',
        };
    }
}
