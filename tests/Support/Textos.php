<?php

namespace Tests\Support;

/**
 * Textos del contrato (docs/contratos/sesion.md y estado-y-logs.md), tal cual.
 */
final class Textos
{
    public const AVISO = 'Proyecto académico con datos ficticios. Usá un apodo y una fecha de nacimiento inventados, y un correo terminado en @ejemplo.test. No escribas datos reales.';

    public const REGISTRO_OK = 'Cuenta creada. Ya podés usar la demo.';

    public const SALIDA = 'Cerraste la sesión.';

    public const APODO = 'El apodo debe tener entre 3 y 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ & ~ ^';

    public const CORREO = 'Usá un correo con formato nombre@ejemplo.test. En esta demo no se aceptan otros correos.';

    public const FECHA_INVALIDA = 'Ingresá una fecha válida (la demo usa datos ficticios).';

    public const MENOR_DE_18 = 'Esta demo es solo para personas de 18 años o más.';

    public const CLAVE_CORTA = 'La contraseña debe tener al menos 8 caracteres.';

    public const CLAVE_LARGA = 'La contraseña es demasiado larga: el máximo es 72 bytes (las letras con tilde y los emojis ocupan más de un byte).';

    public const CLAVE_INVALIDA = 'La contraseña contiene caracteres no válidos.';

    public const CLAVE_CONFIRMACION = 'Las contraseñas no coinciden.';

    public const REGLAS = 'Tenés que aceptar las reglas de uso para registrarte.';

    public const CORREO_REGISTRADO = 'Ese correo ya está registrado. Probá ingresar.';

    public const CSRF = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    public const BASE_CAIDA = 'El servicio no está disponible en este momento. Probá de nuevo en un minuto.';

    public const INGRESO_GENERICO = 'Correo o contraseña incorrectos.';

    public const CAMPOS_VACIOS = 'Completá el correo y la contraseña.';

    public const LIMITE_REGISTRO = '/Hay demasiados registros en este momento\. Probá de nuevo en (\d+) minutos?\./u';

    public const LIMITE_INGRESO = '/Demasiados intentos\. Probá de nuevo en (\d+) minutos?\./u';

    /** Tope por IP (D-080) de registro e ingreso: N segundos (o minutos si faltaran más de 60 s). */
    public const LIMITE_IP = '/Hiciste demasiados intentos desde tu conexión\. Probá de nuevo en (\d+) (segundos?|minutos?)\./u';

    public const ERROR_404 = 'La página que buscás no existe.';

    public const ERROR_429 = 'Hay demasiados pedidos en este momento. Probá de nuevo en unos minutos.';

    public const ERROR_500 = 'Ocurrió un error interno. Probá de nuevo más tarde.';

    public const CLAVE_USUARIO = 'clave-ficticia-1234';
}
