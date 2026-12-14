<?php

namespace App\Publicaciones;

/**
 * Textos del contrato publicaciones.md (sección 9). Cada error tiene un código (el valor de data-error)
 * y un mensaje fijo: nunca se muestra el mensaje de una excepción.
 */
final class MensajesPublicaciones
{
    public const NO_EXISTE = 'La página que buscás no existe.';

    public const CREADA = 'Publicación creada.';

    public const CREADA_REPETIDA = 'La publicación ya estaba creada.';

    public const CLAVE_INVALIDA = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    public const TIPO_INVALIDO = 'Elegí si es una noticia, un evento o un aviso de torneo.';

    public const TITULO_INVALIDO = 'El título debe tener entre 3 y 100 caracteres.';

    public const TEXTO_INVALIDO = 'El texto debe tener entre 10 y 2.000 caracteres.';

    public const FECHA_INVALIDA = 'La fecha del evento tiene que ser una fecha y hora reales (en hora de Argentina), de hasta un año atrás y hasta 2 años adelante.';

    public const TORNEO_FORMATO = 'Elegí el torneo del aviso.';

    public const DATOS_PERSONALES = 'El texto parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos y volvé a escribirlo.';

    public const TORNEO_NO_EXISTE = 'Ese torneo no existe.';

    public const TOPE = 'La demo ya tiene el máximo de 200 publicaciones. Ocultar no libera lugar.';

    public const EDITADA = 'Cambios guardados.';

    public const SIN_CAMBIOS = 'No hay cambios para guardar.';

    public const VERSION_INVALIDA = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    public const DESACTUALIZADA = 'La publicación cambió desde que abriste esta página. Recargala para ver la versión actual.';

    public const OCULTADA = 'Publicación oculta.';

    public const YA_OCULTA = 'La publicación ya estaba oculta.';

    public const VISIBLE = 'Publicación visible.';

    public const YA_VISIBLE = 'La publicación ya estaba visible.';
}
