# Contrato: registro, inicio y cierre de sesión

Estado: aprobado el 1 de diciembre de 2026

**Nota de cambio, 3 de diciembre de 2026 (D-080, decisión de Adriel; aprobado por Adriel el 3 de diciembre de 2026):** se agrega un límite de **10 intentos por minuto por IP** a `POST /registro` y `POST /ingreso`. Cambian: sección 4 (tabla de respuestas y orden), sección 5 (tabla y orden), sección 7 (límite nuevo y cómo se obtiene la IP), sección 9 (fila de IP), sección 10 (motivos), criterios 17 y 18 (la IP puede ser clave de un contador, ver 7) y criterios nuevos 22 a 31. Los pendientes de IP del final quedan cubiertos por D-080, salvo el supuesto H-D080. **Hay que revisar** `backend` (reemplazar `LimitePorIp`, que hoy devuelve siempre nulo), `frontend` (mensaje 429 en los formularios), `qa` (17, 18 y 22 a 31), `estado-y-logs.md` (variables y sección 8) y `reglamentos-y-asistente.md` (límite de IP del asistente).

Proyecto: Portal de Torneos — demo académica. Todos los datos de este documento son ficticios.

Las páginas con y sin sesión, el formato de los logs, el esquema https y las páginas de error están en `estado-y-logs.md`. Este documento no los repite.

## 1. Rutas

Son páginas y formularios Blade, no una API JSON. Todos los POST llevan el campo oculto `_token` (CSRF).

| Método | Ruta | Para qué | Quién |
|---|---|---|---|
| GET | `/` | Inicio: aviso de demo y, si hay sesión, el apodo y el botón "Salir" | Cualquiera |
| GET | `/reglas-de-uso` | Texto de las reglas de uso de la demo (sección 3). Página fija, sin sesión ni base | Cualquiera |
| GET | `/registro` | Formulario de registro, con enlace a `/reglas-de-uso` | Sin sesión (con sesión, 302 a `/`) |
| POST | `/registro` | Crea la cuenta e inicia sesión | Sin sesión |
| GET | `/ingreso` | Formulario de ingreso | Sin sesión |
| POST | `/ingreso` | Inicia sesión | Sin sesión |
| POST | `/salida` | Cierra la sesión | Con o sin sesión |

## 2. Aviso visible

En `/`, `/registro` y `/ingreso`, antes del formulario:

> "Proyecto académico con datos ficticios. Usá un apodo y una fecha de nacimiento inventados, y un correo terminado en @ejemplo.test. No escribas datos reales."

No se envía ningún mensaje por correo.

## 3. Reglas de uso de la demo, versión `v1`

Texto de `/reglas-de-uso` (la versión vigente sale de `REGLAS_USO_VERSION`). No tiene relación con los reglamentos de los torneos, que son otro contenido.

> **Reglas de uso de la demo (v1)**
> 1. Esta demo es un proyecto académico. Usá solo datos ficticios.
> 2. Es para personas de 18 años o más.
> 3. No escribas datos personales reales ni información de otras personas.
> 4. Las cuentas y los datos pueden borrarse en cualquier momento, sin aviso.
> 5. El servicio es gratuito y tiene topes de uso; puede no estar disponible.
> 6. No intentes entrar a cuentas ajenas, saturar el sitio ni evitar los límites.

## 4. Registro (POST `/registro`)

### Campos

| Campo | Obligatorio | Reglas |
|---|---|---|
| `apodo` | sí | 3 a 30 caracteres: letras, números, espacios, `_`, `-`, `.`. Se recorta. No es único |
| `correo` | sí | Se recorta y pasa a minúsculas. Hasta 254 caracteres. Parte local de 1 a 64 caracteres con `a-z 0-9 . _ + -`. Dominio exactamente `ejemplo.test` (sin subdominios) |
| `fecha_nacimiento` | sí | `AAAA-MM-DD`. Fecha real, no futura, no anterior a 1900-01-01, con 18 años cumplidos o más a la fecha UTC del servidor |
| `contrasena` | sí | Texto UTF-8 válido, al menos 8 **caracteres** y como máximo 72 **bytes** (límite de bcrypt) |
| `contrasena_confirmation` | sí | Igual a `contrasena` |
| `acepta_reglas` | sí | Casilla marcada (`1`) |

Cualquier otro campo se ignora.

**Contraseña sin recortes:** ni `contrasena` ni `contrasena_confirmation` se recortan, truncan ni transforman en ningún paso. Los middlewares que recortan textos o convierten vacíos a nulos las excluyen. Se cuenta en caracteres para el mínimo y en bytes para el máximo (por eso, 8 letras `ñ` son válidas y 37 `ñ`, que son 74 bytes, no).

### Respuestas

| Caso | Respuesta | Mensaje |
|---|---|---|
| Correcto | 302 a `/`, con sesión iniciada | "Cuenta creada. Ya podés usar la demo." |
| Error de validación | 302 a `/registro` con errores por campo y los valores anteriores, **salvo** contraseñas y fecha | Ver tabla siguiente |
| Correo ya registrado | 302 a `/registro`, error en `correo` | "Ese correo ya está registrado. Probá ingresar." |
| CSRF ausente o vencido | 419 | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Tope de registros | 429 con `Retry-After` | "Hay demasiados registros en este momento. Probá de nuevo en N minutos." |
| Tope por IP (D-080) | 429 con `Retry-After`, mostrando la página `/registro` (sin redirigir) | "Hiciste demasiados intentos desde tu conexión. Probá de nuevo en N segundos." (si faltan más de 60 s, en minutos, redondeado hacia arriba) |
| Base no disponible | 503 | "El servicio no está disponible en este momento. Probá de nuevo en un minuto." |

Mensajes de validación:

| Campo | Mensaje |
|---|---|
| `apodo` | "El apodo debe tener entre 3 y 30 caracteres: letras, números, espacios, guion, guion bajo o punto." |
| `correo` | "Usá un correo con formato nombre@ejemplo.test. En esta demo no se aceptan otros correos." |
| `fecha_nacimiento` inválida | "Ingresá una fecha válida (la demo usa datos ficticios)." |
| `fecha_nacimiento` menor de 18 | "Esta demo es solo para personas de 18 años o más." |
| `contrasena` corta | "La contraseña debe tener al menos 8 caracteres." |
| `contrasena` larga | "La contraseña es demasiado larga: el máximo es 72 bytes (las letras con tilde y los emojis ocupan más de un byte)." |
| `contrasena` con UTF-8 inválido o un byte nulo | "La contraseña contiene caracteres no válidos." |
| `contrasena_confirmation` | "Las contraseñas no coinciden." |
| `acepta_reglas` | "Tenés que aceptar las reglas de uso para registrarte." |

Decir que un correo ya existe permite averiguar qué correos tienen cuenta. Se acepta porque no hay envío de mensajes para evitarlo y los correos son ficticios.

### Orden de los pasos

0. (D-080) Contar el intento en el tope por IP (sección 7). Si lo supera, 429 y **no** se cuenta en el tope de registros del sitio. Se ejecuta después de la revisión CSRF (un 419 no cuenta).
1. Contar el intento en el tope de registros (sección 7). Cuenta todo POST que llegue acá, aunque después sea inválido. Si lo supera, 429.
2. Validar los campos. Si hay errores, 302 de vuelta.
3. Calcular la edad con `fecha_nacimiento` y **descartarla**: no se guarda ni se registra.
4. Calcular el hash (sección 6).
5. Insertar la cuenta. El índice único sobre el correo en minúsculas es la defensa real contra duplicados, también con pedidos simultáneos.
6. Regenerar el identificador de sesión, iniciar sesión y redirigir.

**Idempotencia:** repetir el pedido (doble clic) no crea dos cuentas: el segundo encuentra el correo ya usado, o la sesión iniciada y redirige a `/`. Si el segundo pedido sale con la cookie anterior al registro, esa sesión ya fue reemplazada y la respuesta es 419 (página vencida); la cuenta sigue siendo una sola.

## 5. Ingreso (POST `/ingreso`) y cierre (POST `/salida`)

| Campo | Reglas |
|---|---|
| `correo` | Obligatorio; se normaliza igual que en el registro; hasta 254 caracteres |
| `contrasena` | Obligatorio; no se recorta; se aplica el mismo máximo de 72 bytes |

| Caso | Respuesta | Mensaje |
|---|---|---|
| Correcto | 302 a `/`; se regenera el identificador de sesión | (`/` muestra el apodo) |
| Correo inexistente, contraseña incorrecta o contraseña de más de 72 bytes | 302 a `/ingreso`, **idéntico** en todos los casos | "Correo o contraseña incorrectos." |
| Campos vacíos | 302 a `/ingreso` | "Completá el correo y la contraseña." |
| CSRF | 419 | El del registro |
| Tope global o del correo | 429 con `Retry-After` | "Demasiados intentos. Probá de nuevo en N minutos." |
| Tope por IP (D-080) | 429 con `Retry-After`, mostrando la página `/ingreso` (sin redirigir) | "Hiciste demasiados intentos desde tu conexión. Probá de nuevo en N segundos." (si faltan más de 60 s, en minutos, redondeado hacia arriba) |
| Base no disponible | 503 | El del registro |

Orden: (0, D-080) contar en el tope por IP; si lo supera, 429 sin tocar los otros contadores ni verificar nada; (1) contar en el tope global de ingresos; (2) si faltan campos, 302; (3) contar en el tope del correo y, si lo supera, 429 **sin verificar la contraseña** (aunque sea correcta); (4) verificar. Si el correo no existe o la contraseña supera 72 bytes, se hace igual una comprobación contra un hash falso, para que el tiempo de respuesta no delate nada; (5) si es correcta, reiniciar el contador de ese correo y regenerar la sesión. No hay "recordarme".

**Salida:** exige CSRF. Invalida la sesión en el servidor (se borra la fila), regenera el token CSRF y responde 302 a `/` con "Cerraste la sesión." Sin sesión responde igual. La cookie anterior deja de servir.

Repetir un ingreso correcto con la sesión ya iniciada redirige a `/`.

## 6. Contraseñas y sesión

| Tema | Regla |
|---|---|
| Almacén | PostgreSQL (`SESSION_DRIVER=database`), para poder invalidarla en el servidor |
| Cookie | `Secure`, `HttpOnly`, `SameSite=Lax`, cifrada, sin `Domain`. Regla de https en `estado-y-logs.md` |
| Duración | 120 minutos de inactividad |
| Regeneración | Al registrarse y al ingresar se regenera el identificador; al salir se invalida |
| **Sin IP ni navegador** | La tabla de sesiones **no tiene** columnas de dirección IP ni de agente de usuario, y el controlador de sesiones no las completa. Forma simple: definir la tabla sin esas dos columnas y sustituir el método que arma esos datos adicionales por uno que no agrega nada. El resto del comportamiento de la sesión no cambia |
| Hash | bcrypt con costo 12 (`BCRYPT_ROUNDS`) |
| Medición | Con 0,1 CPU el hash puede ser lento. Se mide en el sitio publicado. **Si el ingreso tarda más de 5 s, se frena y la persona responsable del proyecto decide antes de cambiar nada** |
| Piso | El costo nunca baja de 10. Ese mínimo está **pendiente de verificar con una fuente** |
| Secretos | La contraseña no se guarda en claro, ni se registra, ni se devuelve en ninguna página |

## 7. Límites provisorios

Desde D-080 se agrega el límite por IP (abajo); los otros tres quedan como complemento.

| Límite | Valor | Qué cuenta |
|---|---|---|
| Por IP (D-080), registro e ingreso | 10 por minuto, **contado por separado para cada ruta** (10 en `/registro` y 10 en `/ingreso` por IP) | Todo POST que llegue al paso 0 de esa ruta, válido o no, cualquiera sea el correo |
| Registros, todo el sitio | 30 por hora | Todo POST a `/registro`, válido o no |
| Ingresos, todo el sitio | 100 cada 15 minutos | Todo POST a `/ingreso` |
| Intentos por correo | 10 cada 15 minutos | Todo POST a `/ingreso` con ese correo (exista o no la cuenta), contado **antes** de verificar. Un ingreso correcto reinicia solo el contador de ese correo |

Es decir, el undécimo intento seguido sin éxito con un mismo correo recibe 429.

### 7.1 Límite por IP (D-080)

Se implementa con el limitador que trae Laravel (`RateLimiter` o el middleware `throttle`), sin dependencias nuevas. **Reemplaza** a `LimitePorIp`, que hoy devuelve siempre nulo: el punto de conexión sigue existiendo, pero ahora devuelve la IP efectiva o un rechazo. Se aplica la misma forma atómica y de ventana fija de arriba (si el limitador de Laravel no la garantiza, `backend` lo informa antes de seguir).

- **IP del visitante:** el valor del encabezado `CF-Connecting-IP` si viene y es una dirección IPv4 o IPv6 válida; si no viene o no es válida, `$request->ip()`. Render entrega el tráfico público a través de Cloudflare y el artículo `https://render.com/articles/host-pocketbase-on-render` usa ese encabezado como de confianza (fuente indirecta, no es la documentación oficial de Render).
- **Supuesto H-D080 (no confirmado):** que `CF-Connecting-IP` no puede falsificarse en `*.onrender.com`. Si un cliente lo falsifica, evade el límite y puede cargar el contador de otra IP. Hasta confirmarlo, el límite por IP es un freno adicional y **no** reemplaza el tope por correo ni los globales, que se mantienen.
- **Supuesto sin confirmar:** sin `CF-Connecting-IP` y sin `TRUSTED_PROXIES`, `$request->ip()` puede ser la dirección del proxy y todos los visitantes compartirían un mismo contador. Se mide en el sitio publicado y se informa a Adriel; no se sube el valor para compensarlo.
- **Qué se guarda:** la IP **no** va a los logs, a la base de datos de negocio, a sesiones ni a respuestas. Solo se usa como parte de la clave del contador en la caché de Laravel, con vencimiento al cerrar la ventana. **Duda para Adriel:** si esa clave lleva la IP tal cual o un HMAC (SHA-256 con clave derivada de `APP_KEY`) de la IP; el contrato recomienda el HMAC. La caché está sobre PostgreSQL (`CACHE_STORE=database`), así que la clave queda en una tabla hasta que vence.
- **Valor:** variable `SESION_TOPE_IP_MINUTO` (por defecto y máximo 10). Solo puede bajar el tope: tope efectivo = el menor entre la variable y 10; ausente usa 10; negativa o no entera equivale a 0 (con 0 se bloquea todo el ingreso y registro).
- **Retry-After:** segundos que faltan para cerrar la ventana de un minuto (entre 1 y 60).
- **Idempotencia y reintentos:** repetir un POST cuenta de nuevo (cada pedido es un intento). No hay reintentos automáticos del servidor. Un ingreso correcto **no** reinicia el contador de IP.
- **Datos:** la IP es un dato personal; hace falta solo para limitar abusos; no sale del sistema.

**Cómo se cuentan (atómico):** ventana fija desde el primer intento. Cada intento incrementa el contador con **una sola operación de la base** (insertar o sumar uno y devolver el valor) y decide con el valor devuelto, sin leer antes. Así, 60 pedidos simultáneos con un tope de 30 dejan pasar exactamente 30. `Retry-After` es el tiempo que falta para cerrar la ventana. Los contadores se guardan en la caché de Laravel sobre PostgreSQL; la clave del correo usa un hash del correo normalizado, nunca el correo.

**Riesgo provisorio:** alguien podría agotar un tope general (dejando sin registro o ingreso al resto por un rato) o bloquear durante hasta 15 minutos una cuenta cuyo correo conozca. Se acepta de forma temporal. El tope general no es el reemplazo definitivo.

## 8. Cuentas de prueba

Dos de jugador y una de administrador. Los correos, que no están en el repositorio, y las contraseñas se leen de variables de entorno. Los datos de acceso se entregan en privado a quien corrige. Ni los correos ni las contraseñas de estas cuentas van en el repositorio ni en los logs.

Variables (todas obligatorias): `CUENTA_JUGADOR_1_CORREO`, `CUENTA_JUGADOR_1_CLAVE`, `CUENTA_JUGADOR_2_CORREO`, `CUENTA_JUGADOR_2_CLAVE`, `CUENTA_ADMIN_CORREO`, `CUENTA_ADMIN_CLAVE`.

Se cargan en Render antes de la primera publicación con la aplicación y pueden quitarse después de comprobar el ingreso.

**Creación al iniciar, después de las migraciones, con `php artisan demo:preparar`:**

1. Si falta cualquiera de las seis variables o está vacía: no se crea nada (`sin_variables`).
2. Se validan todas: cada correo con las reglas de la sección 4 y el dominio `ejemplo.test`; los tres correos distintos; cada contraseña con las reglas de la sección 4. Si una es inválida, no se crea ninguna (`invalidas`).
3. En una sola transacción, con un bloqueo de la base para que dos arranques simultáneos no dupliquen: si la tabla de usuarios no está vacía, no se hace nada (`omitidas`); si está vacía, se insertan las tres cuentas (todo o nada) con apodos fijos ("Jugador de prueba 1", "Jugador de prueba 2", "Administrador de prueba"), la edad confirmada y las reglas de uso aceptadas en la versión vigente (`creadas`).
4. **Nunca modifica ni borra usuarios existentes.**
5. Si falla **solo la creación de las cuentas**, el comando termina sin código de error, el sitio sigue arrancando y se registra `error` (ver `estado-y-logs.md`). Si falla **una migración**, el arranque se detiene antes de crear las cuentas y de iniciar el servidor web.
6. El log del arranque dice solo el resultado: nunca correos, contraseñas ni cuál variable falló.

Rol `administrador`: puede usar el asistente sin topes por cuenta (sus llamadas cuentan en los topes del sitio) y elegir el modo del modelo en cada consulta (`reglamentos-y-asistente.md`, aprobado el 2 de diciembre de 2026, D-067). La prueba de IA (`prueba-ia.md`) queda apagada de forma permanente. Además, puede apagar y encender el asistente con el interruptor de `/admin/asistente` (aprobado por Adriel el 3 de diciembre de 2026, `asistente-proteccion.md`, 3.5); el interruptor también bloquea a la propia cuenta administrador, no guarda ni registra quién lo usó y no tiene tope propio. No puede borrar datos, cambiar topes ni cambiar contraseñas.

## 9. Datos

| Dato | Para qué | Se guarda | En logs |
|---|---|---|---|
| `apodo` | Mostrarlo en pantalla | Sí | No |
| `correo` | Ingreso | Sí, en minúsculas, único | **Nunca** |
| Contraseña | Ingreso | Solo su hash | **Nunca** |
| `fecha_nacimiento` | Comprobar 18 años | **No.** Se pide, se valida y se descarta. Se guarda solo "confirmó 18 años o más" y el momento | **Nunca** |
| IP y agente de usuario | Solo la IP, para el límite por IP (D-080, 7.1) | El agente de usuario **no se guarda**. La IP **no** se guarda en sesiones, cuentas ni logs; solo existe como clave (o su HMAC, duda de 7.1) de un contador de caché que vence en un minuto o una hora | **Nunca** |
| Reglas de uso | Constancia | Versión y momento de aceptación | Solo la versión |
| Número de usuario | Seguimiento | Sí | Solo en eventos de sesión con éxito |

Tabla de usuarios: id, apodo, correo único, hash, rol (`jugador` o `administrador`), `mayor_de_18_confirmado_en`, `reglas_uso_version`, `reglas_uso_aceptadas_en`, fechas de creación y actualización.

## 10. Logs de este contrato

Eventos `sesion.registro`, `sesion.ingreso` y `sesion.salida` (formato general en `estado-y-logs.md`), con:

- `resultado`: `ok`, `rechazado`, `fallido` o `bloqueado`.
- `motivo`: `edad`, `dominio`, `duplicado`, `validacion`, `credenciales`, `limite_registro`, `limite_ingreso_global`, `limite_ingreso_correo`, y (D-080) `limite_ip_registro` o `limite_ip_ingreso`, con `resultado: bloqueado`. Sin la IP.
- `usuario`: número, solo si hubo éxito.

## 11. Ejemplos ficticios

Registro correcto (campos del formulario):

```text
apodo=Jugadora Ficticia
correo=jugadora.ficticia@ejemplo.test
fecha_nacimiento=1990-05-17
contrasena=<CONTRASENA_DE_EJEMPLO_DE_8_O_MAS_CARACTERES>
contrasena_confirmation=<CONTRASENA_DE_EJEMPLO_DE_8_O_MAS_CARACTERES>
acepta_reglas=1
_token=<TOKEN_CSRF_DE_LA_PAGINA>
```

Respuesta: `302 Location: /`.

| Entrada | Resultado |
|---|---|
| `correo=alguien@example.com` | 302 a `/registro` con el mensaje del correo |
| `fecha_nacimiento=2015-01-01` | 302 a `/registro`: "Esta demo es solo para personas de 18 años o más." |
| `contrasena` de 7 caracteres | 302 a `/registro`: "...al menos 8 caracteres." |
| POST sin `_token` | 419 |
| Ingreso con correo inexistente | 302 a `/ingreso`: "Correo o contraseña incorrectos." |
| Undécimo intento seguido con el mismo correo | 429 con `Retry-After` |

## 12. Criterios de aceptación

### Automáticos

Se usan PostgreSQL real y la IA simulada.

1. `GET /`, `/registro`, `/ingreso` y `/reglas-de-uso` devuelven 200. Las tres primeras muestran el aviso de datos ficticios; `/reglas-de-uso` muestra el texto y la versión `v1`.
2. Un registro válido devuelve 302 a `/` y `/` muestra el apodo.
3. Un correo que no termina en `@ejemplo.test` (incluido `x@mail.ejemplo.test`) se rechaza; `A@EJEMPLO.TEST` se acepta y queda guardado en minúsculas.
4. Con 17 años y 364 días se rechaza; con 18 cumplidos hoy se acepta; una fecha futura o inexistente (`2000-02-31`) se rechaza.
5. Contraseñas: 7 caracteres rechazada; 8 aceptada; 8 letras `ñ` (16 bytes) aceptada; 7 emojis simples de 4 bytes (28 bytes, pero 7 caracteres) rechazada por corta; 72 bytes aceptada; 37 letras `ñ` (74 bytes) rechazada con el mensaje de "demasiado larga".
6. Una contraseña con espacios al principio y al final se guarda tal cual: el ingreso con los espacios funciona y sin ellos falla.
7. En el ingreso, una contraseña de más de 72 bytes da el mismo mensaje genérico que una incorrecta.
8. Sin `acepta_reglas` se rechaza; con ella se guardan la versión y el momento.
9. La base no guarda la fecha de nacimiento: el esquema no tiene ninguna columna que la contenga y solo existe la confirmación de 18 años y su momento.
10. Un POST sin `_token` o con uno incorrecto devuelve 419 en `/registro`, `/ingreso` y `/salida` y no cambia nada.
11. Dos registros simultáneos con el mismo correo (distintas mayúsculas) crean una sola cuenta; el otro recibe el mensaje de correo registrado.
12. Ingreso con correo inexistente y con contraseña errónea dan la misma respuesta (código y mensaje).
13. El identificador de sesión cambia al registrarse y al ingresar. Después de `POST /salida`, reutilizar la cookie anterior no da acceso, y repetir `POST /salida` responde 302 a `/`.
14. Tope de registros: el pedido 31 en una hora devuelve 429 con `Retry-After`; con 60 pedidos simultáneos pasan exactamente 30, incluidos los inválidos en la cuenta.
15. Tope de ingresos: el pedido 101 en 15 minutos devuelve 429; con pedidos simultáneos pasan exactamente 100.
16. Tope por correo: el undécimo intento seguido devuelve 429 **aunque la contraseña sea correcta**; funciona igual con un correo inexistente; con 15 pedidos simultáneos solo 10 llegan a verificar; un ingreso correcto antes del límite reinicia ese correo y no el de otro.
17. No hay IP ni agente de usuario en ningún almacenamiento: la tabla de sesiones no tiene esas columnas y las claves y valores de los contadores no contienen una IP. Las claves del correo usan un hash, no el correo.
18. Ninguna respuesta ni log contiene la contraseña, su hash, el correo, la fecha de nacimiento ni la IP usados en la prueba.
19. Cuentas de prueba: con la tabla vacía y las seis variables válidas se crean las tres con sus roles; si falta una variable, no se crea ninguna; con dominio distinto de `ejemplo.test`, correos repetidos, contraseña corta o de más de 72 bytes, no se crea ninguna; con un usuario existente no se crea ni cambia nada; dos arranques simultáneos dejan exactamente tres cuentas; el log trae solo el resultado.
20. Con la base caída, `POST /registro` y `POST /ingreso` devuelven 503 con el mensaje fijo y sin texto de excepción.
21. El repositorio no contiene valores de las variables `CUENTA_*`.

**Límite por IP (D-080).** Nota: los criterios 17 y 18 se leen así desde D-080: la IP no está en sesiones, cuentas ni logs, y solo puede aparecer (tal cual o como HMAC, según decida Adriel) en la clave de un contador de caché. Las pruebas simulan la IP con el encabezado `CF-Connecting-IP`, sin red real.

22. (D-080) `POST /ingreso` con `CF-Connecting-IP: 203.0.113.10` y correos distintos: los pedidos 1 a 10 del mismo minuto pasan al paso siguiente; el 11 devuelve 429 con `Retry-After` entre 1 y 60, la página `/ingreso` y el mensaje de la sección 5, sin verificar la contraseña (aunque sea correcta) y sin sumar en los contadores global ni de correo.
23. (D-080) Igual para `POST /registro`: el pedido 11 del minuto devuelve 429 con el mensaje de la sección 4, no crea cuenta y no suma en el tope de registros del sitio.
24. (D-080) Los contadores de `/registro` y `/ingreso` son independientes: con 10 pedidos a `/registro` desde una IP, el primero a `/ingreso` desde esa IP pasa.
25. (D-080) Una IP distinta (`CF-Connecting-IP: 203.0.113.11`) no comparte contador: con la primera ya bloqueada, la segunda pasa.
26. (D-080) Con 30 pedidos simultáneos desde la misma IP pasan exactamente 10 en ese minuto.
27. (D-080) Al pasar a la ventana siguiente (reloj controlado, 61 s después), la IP vuelve a poder intentar.
28. (D-080) Sin `CF-Connecting-IP`, se usa la IP del pedido (`$request->ip()`) como clave: 11 pedidos sin el encabezado desde la misma dirección simulada dan 429 en el 11. Con un `CF-Connecting-IP` que no es una dirección válida (`xxx`), se usa `$request->ip()`.
29. (D-080) Un ingreso correcto con la IP en el paso 5 no reinicia su contador: 10 ingresos correctos seguidos desde la misma IP bloquean el undécimo.
30. (D-080) Ningún log, fila de sesión, fila de usuario ni respuesta contiene la IP usada en la prueba. El evento `sesion.ingreso` o `sesion.registro` del bloqueo lleva `motivo` `limite_ip_ingreso` o `limite_ip_registro`, `resultado: bloqueado`, y ningún campo con la IP.
31. (D-080) Con `SESION_TOPE_IP_MINUTO=3`, el cuarto pedido del minuto devuelve 429; con `SESION_TOPE_IP_MINUTO=50` el tope sigue en 10; con `-1` o `abc`, el primer pedido ya devuelve 429. Un pedido sin `_token` devuelve 419 y no suma en el contador de IP.

### En el sitio publicado

1. La cookie de sesión lleva `Secure`, `HttpOnly` y `SameSite=Lax`.
2. Se ingresa con cada cuenta de prueba cargada en Render.
3. Se mide el tiempo del ingreso y del registro y se anota. Si el ingreso supera 5 s, se frena y decide la persona responsable.
4. Un ingreso con datos incorrectos muestra el mensaje genérico.
5. (D-080) Con la IP que llega por Render, se anota qué IP ve la aplicación (sin registrarla) y si dos redes distintas tienen contadores separados. Prueba del encabezado falso (`CF-Connecting-IP` inventado enviado por el cliente) para confirmar o descartar H-D080; el resultado se anota.

### Pendientes para el jueves 3 (obligatorios antes de cerrar la parte de seguridad)

0. (D-080) Los límites por IP quedan definidos en 7.1 (aprobado por Adriel el 3 de diciembre de 2026). Adriel eligió el HMAC en la clave. Falta confirmar H-D080. Los puntos 1 y 3 de abajo se leen con eso.
1. Se definen y aprueban los límites por IP para registro e ingreso, con la IP real comprobada (ver `estado-y-logs.md`, sección 8).
2. El tope general queda como complemento, no como reemplazo permanente; si no se agrega el límite por IP, la persona responsable acepta por escrito el riesgo de la sección 7.
3. Si se guarda una IP o su hash, se actualizan la sección de datos y los criterios de logs.
