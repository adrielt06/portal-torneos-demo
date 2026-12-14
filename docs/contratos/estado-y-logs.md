# Contrato: salud, estado, errores, https y logs

Estado: aprobado el 1 de diciembre de 2026

Proyecto: Portal de Torneos — demo académica. Todos los datos de este documento son ficticios.

## 1. Mapa de rutas: con y sin sesión

| Ruta | Formato | Sesión | Base | Caché de la base |
|---|---|---|---|---|
| `GET /salud` | JSON | No | **No** | **No** |
| `GET /estado` | HTML | No | Sí, una consulta mínima al abrirla | No (usa un archivo local) |
| `GET /reglas-de-uso` | HTML | No | No | No |
| Páginas de error (403, 404, 409, 419, 422, 429, 500, 503) | HTML | No | No | No |
| `/`, `/registro`, `/ingreso`, `/salida`, `/admin/prueba-ia` | HTML | Sí | Sí | Sí |
| `GET /torneos`, `GET /torneos/{slug}`, `GET /torneos/{slug}/reglamento/{version}` *(aprobado el 2 de diciembre de 2026, `reglamentos-y-asistente.md`)* | HTML | Grupo web (se leen sin iniciar sesión) | Sí | Sí |
| `GET /noticias`, `GET /calendario` *(aprobado el 14 de diciembre de 2026, `publicaciones.md`)* | HTML | Grupo web (se leen sin iniciar sesión) | Sí | Sí |
| `GET` y `POST /admin/publicaciones...` *(aprobado el 14 de diciembre de 2026, `publicaciones.md`)* | HTML (formularios, no JSON) | Sí, rol `administrador` | Sí | Sí |
| `GET` y `POST /asistente/consentimiento` *(aprobado el 2 de diciembre de 2026)* | HTML | Sí | Sí | Sí |
| `POST /asistente/consultas` *(aprobado el 2 de diciembre de 2026)* | JSON | Sí | Sí | Sí |
| `GET /perfil`, `POST /perfil/apodo` *(aprobado el 10 de diciembre de 2026, `perfil-e-historial.md`)* | HTML (formulario, no JSON) | Sí | Sí | Sí |
| `GET` y `POST /admin/torneos...` *(panel del administrador, `panel-administrador.md`, sección 3: R-PA-01 a R-PA-12)* | HTML (formularios, no JSON) | Sí, rol `administrador` | Sí | Sí |
| `GET /admin/asistente`, `POST /admin/asistente/apagar`, `POST /admin/asistente/encender` *(aprobado el 3 de diciembre de 2026, `asistente-proteccion.md`, 3.5)* | HTML (formularios, no JSON) | Sí, rol `administrador` | Sí | Sí |

Ninguna de estas rutas llama a la IA, salvo `POST /asistente/consultas` *(aprobado el 2 de diciembre de 2026, `reglamentos-y-asistente.md`)* y la prueba temporal de `/admin/prueba-ia` (ver `prueba-ia.md`), que queda apagada de forma permanente. Las rutas sin sesión quedan **fuera del grupo web**: sin middleware de sesión, cookies cifradas, CSRF ni limitador de velocidad (ese limitador usa la caché, que está en PostgreSQL).

## 2. `GET /salud`

Ruta JSON de esta versión (aparece en `docs/openapi.yaml`). La otra es `POST /asistente/consultas` *(aprobado el 2 de diciembre de 2026, `reglamentos-y-asistente.md`)*.

- Respuesta: `200`, `application/json`, cuerpo `{"estado":"ok"}`, `Cache-Control: no-store`. Sin `Set-Cookie`. No hay otro código: si el proceso no responde, Render lo detecta por la falta de respuesta.
- **No usa la base, la sesión ni la caché.** Vale para la ruta completa: ningún middleware global ni de la ruta puede usarlas, ni un limitador de velocidad, ni el registro de accesos en la base.
- No escribe líneas de log (Render la consulta seguido y taparía los eventos útiles).
- Motivo: cada consulta a la base mantiene despierta a Neon y gasta su cupo mensual.

## 3. `GET /estado`

Página pública en HTML, no incluida en `openapi.yaml` (no hay versión JSON).

Muestra: nombre del sitio; "Sitio: En línea"; "Base de datos: Disponible" o "No disponible"; hora de la revisión en hora de Argentina, con el formato `dd/mm/aaaa HH:mm:ss (hora de Argentina)` (cambio del 14/12/2026; los logs siguen en UTC). **No muestra** nombre ni dirección de la base, usuario, versiones de software, mensajes de error, cantidad de cuentas, commit ni variables.

Reglas:

1. Consulta la base (`SELECT 1`) **solo cuando alguien abre la página**, nunca de forma programada.
2. **Nunca llama a la IA.** No acepta parámetros.
3. Espera a la base 5 s para conectar (valor propuesto; el tiempo real de Neon al despertar no está medido). Sin reintentos.
4. El resultado se reutiliza 15 s, guardado en un archivo local del servidor (no en la base), para que recargar sin parar no despierte a Neon.
5. No usa la sesión: funciona aunque la base esté caída.

| Caso | Respuesta |
|---|---|
| Base disponible | 200 con "Base de datos: Disponible" |
| Base caída o con tiempo agotado | 503 con `Retry-After: 30` y la **misma página** con "No disponible", sin texto de excepción |

## 4. Páginas de error y base caída

Las páginas de error se muestran **sin leer la sesión ni la base** (por ejemplo, sin mostrar el apodo ni el token): son vistas fijas con un diseño propio. La regla vale para mostrar la página: la ruta que produce el error sí puede haber usado la sesión o la base antes (por ejemplo, para revisar un permiso). Así, todas se ven bien aunque la base falle.

Las rutas con sesión, cuando la base no responde, devuelven 503 con: "El servicio no está disponible en este momento. Probá de nuevo en un minuto." Nunca se muestran trazas, rutas internas ni mensajes de excepción (`APP_DEBUG=false` en producción).

Textos generales, cuando otro contrato no define un mensaje para el caso:

| Código | Mensaje |
|---|---|
| 404 | "La página que buscás no existe." |
| 429 | "Hay demasiados pedidos en este momento. Probá de nuevo en unos minutos." |
| 500 | "Ocurrió un error interno. Probá de nuevo más tarde." |

Códigos de error del sitio: 403 sin permiso, 404 no existe, 409 prueba de IA en curso, 419 CSRF, 422 pedido inválido de la prueba de IA, 429 tope o límite, 500 error interno, 503 base o configuración no disponibles.

Códigos que suma el asistente *(aprobado el 2 de diciembre de 2026 como parte de `reglamentos-y-asistente.md`; los textos están en su sección 4.4)*: 401 sin sesión (la ruta JSON no redirige); 403 también por falta de consentimiento; 409 también por consulta en curso, misma clave en curso o interrumpida; 422 también por pedido inválido del asistente y clave reutilizada; 429 también por los topes del asistente (cuenta por hora y por día, sitio por día y por mes); 502 falla o respuesta inválida del proveedor de IA; 503 también por asistente apagado, no disponible o sin cupo del proveedor; 504 el proveedor de IA no respondió en 20 s. Aprobado el 3 de diciembre de 2026 (`asistente-proteccion.md`): 422 también `pregunta_desviada` (filtro de entrada) y 503 `asistente_no_disponible` con `respuestas_guardadas` opcional. Las respuestas JSON del asistente tienen el formato de esa sección y no usan estas páginas.

## 5. Https

En producción (`APP_ENV=production`):

- `APP_URL` empieza con `https://`.
- La aplicación fuerza el esquema `https` al generar enlaces, formularios y redirecciones.
- La cookie de sesión lleva `Secure` (`SESSION_SECURE_COOKIE=true`).
- **No se confía en ningún encabezado reenviado** (`X-Forwarded-Proto`, `X-Forwarded-For`, etc.) para decidir esto: hoy no se configuran intermediarios de confianza.
- El comportamiento del proxy de Render no se afirma acá: se comprueba en el sitio publicado.

En local y en CI (`APP_ENV` distinto de `production`), se puede usar `http`, con `APP_URL` en `http://` y `SESSION_SECURE_COOKIE=false`.

## 6. Logs

### Formato

- Una línea JSON por evento, UTF-8, a la salida de errores (`stderr`) del contenedor. **Todas las líneas que emite la aplicación** cumplen este formato, incluidos avisos y errores de Laravel y de PHP que pasan por su manejador.
- Campos comunes: `ts` (UTC, ISO 8601), `nivel` (`info`, `warning`, `error`), `evento`, `solicitud`.
- `solicitud` es un identificador aleatorio generado por el sitio para cada pedido, nunca tomado de un encabezado del cliente. `app.arranque` no viene de un pedido: lleva un identificador aleatorio generado **una vez por arranque**.
- Solo se emiten los campos de una lista permitida por evento. Lo que no figure se descarta, aunque venga en el contexto.
- Supuesto, por confirmar en el servicio: Render muestra lo que sale por `stderr`.

### Eventos de esta versión

| Evento | Campos propios | Cuándo |
|---|---|---|
| `app.arranque` | `cuentas_prueba` (`creadas`, `omitidas`, `sin_variables`, `invalidas`, `error`), `ms` (duración de `demo:preparar`) | Al terminar `php artisan demo:preparar`, después de las migraciones |
| `http.solicitud` | `metodo`, `ruta` (plantilla, por ejemplo `/registro`, o `desconocida`), `http`, `ms` | Al terminar cada pedido, salvo `/salud`. Sin cadena de consulta |
| `sesion.registro`, `sesion.ingreso`, `sesion.salida` | `resultado`, `motivo`, `usuario` (número, solo con éxito) | Ver `sesion.md` |
| `estado.consulta` | `base` (`ok` o `falla`), `ms`, `reutilizado` | Al abrir `/estado` |
| `perfil.apodo` *(aprobado el 10 de diciembre de 2026, `perfil-e-historial.md`)* | `resultado` (`ok`, `rechazado`, `bloqueado`, `fallido`), `motivo` (`sin_cambios`, `apodo_invalido`, `apodo_prohibido`, `apodo_tomado`, `apodo_bloqueado`, `apodo_espera`, `limite_usuario`), `usuario` (número propio). Sin apodos ni correos | Cada `POST /perfil/apodo` que llega al límite por hora. Las rutas `GET /perfil` y `POST /perfil/apodo` exigen sesión; ver la página no genera evento propio |
| `admin.publicacion` *(aprobado el 14 de diciembre de 2026, `publicaciones.md`, sección 11)* | `accion` (`crear`, `editar`, `ocultar`, `mostrar`), `resultado` (`ok`, `rechazado`, `fallido`), `motivo` (código: el `data-error`, `repetida` o `sin_cambios`), `usuario` (número del administrador), `tipo` (`noticia`, `evento` o `aviso`). Sin título, texto, fecha, torneo, clave de envío ni número de la publicación | Cada POST de `/admin/publicaciones...` que llega al límite por hora. No emiten los 419, los 302 sin sesión ni los 403; los GET no generan evento |
| `error.excepcion` | `clase`, `archivo` (solo el nombre), `linea` | Excepción no controlada |
| `ia.prueba`, `ia.prueba_rechazada` | Ver `prueba-ia.md` | Prueba temporal (apagada de forma permanente) |
| `asistente.consulta` *(aprobado el 2 de diciembre de 2026)* | Ver `reglamentos-y-asistente.md`, sección 11.3: `modo`, `por_admin`, `estado`, `resultado`, `http`, `ms`, tokens, `neuronas`, contadores, sin texto de la pregunta ni de la respuesta | Al terminar la llamada a Cloudflare del asistente |
| `asistente.consulta_rechazada` *(aprobado el 2 de diciembre de 2026; motivos nuevos: aprobados el 3 de diciembre de 2026, `asistente-proteccion.md`)* | `motivo`, `http`; con `motivo` `no_disponible`, el campo opcional `causa` (`apagado_manual`, `apagado_por_clave` o `disyuntor_abierto`) | Consulta rechazada antes de llamar, o repetida. Motivos nuevos: `filtro_datos_personales`, `filtro_instrucciones`, `filtro_fuera_de_alcance` (422, nivel `warning`) |
| `asistente.estado` *(aprobado el 3 de diciembre de 2026, `asistente-proteccion.md`, sección 6)* | `de`, `a` (`cerrado`, `abierto` o `prueba`), `motivo` (`fallas_seguidas`, `prueba_iniciada`, `prueba_ok`, `prueba_fallida`, `prueba_liberada`, `prueba_vencida`, `cupo`), `fallas` | Cada cambio del disyuntor. `warning` al abrir o reabrir; `info` en el resto |
| `asistente.apagado` *(aprobado el 3 de diciembre de 2026)* | `motivo` (`clave` o `manual`) | Al apagarse el asistente (el sistema por clave, la persona por el interruptor). `warning` |
| `asistente.encendido` *(aprobado el 3 de diciembre de 2026)* | `motivo` (`manual`) | Al reencender desde el interruptor |
| `asistente.interruptor` *(aprobado el 3 de diciembre de 2026)* | `accion` (`apagar` o `encender`), `cambio` (booleano: `false` si ya estaba así) | Cada POST aceptado de `/admin/asistente/apagar` o `/encender`. **Sin usuario** |
| `asistente.consentimiento` *(aprobado el 2 de diciembre de 2026)* | `resultado`, `version`; sin usuario | Al enviar el formulario de consentimiento |
| `admin.torneo` *(panel del administrador, `panel-administrador.md`, sección 9; no se repiten acá los valores)* | `accion`, `resultado` (`ok`, `rechazado`, `fallido`), `motivo` (código de error, nunca texto escrito por la persona), `usuario` (número del administrador), `torneo` (el `slug`) | Cada POST de `/admin/torneos...` que llega al límite. Nunca lleva nombre, descripción ni reglamento del torneo, motivos de cancelación o descalificación, apodos ni nombres de equipo |

Ejemplo:

```json
{"ts":"2026-12-01T15:04:05Z","nivel":"info","evento":"sesion.ingreso","solicitud":"ejemplo-0001","resultado":"fallido","motivo":"credenciales"}
```

### Qué NO se registra nunca

- Texto de preguntas o respuestas, de personas o del modelo. Tampoco el fragmento ni la regla exacta con que coincidió un filtro de entrada, el texto de las respuestas guardadas ni cuál se abrió.
- Quién usó el interruptor del asistente (ni siquiera el número de usuario): `asistente.interruptor`, `asistente.apagado` y `asistente.encendido` no llevan `usuario`.
- Correos, apodos, fechas de nacimiento, contraseñas ni hashes.
- IP (completa o parcial), agente de usuario, cookies, identificadores de sesión, tokens CSRF, encabezados y cuerpos de pedidos.
- Cadenas de consulta ni rutas con valores reales.
- Claves, tokens, el identificador de cuenta de Cloudflare, `DB_URL` y direcciones completas de servicios externos.
- **Mensajes de excepción** ni consultas SQL con valores: pueden incluir direcciones de conexión, identificadores de cuenta o cuerpos de respuesta. La notificación de excepciones se reemplaza por `error.excepcion` (clase, archivo y línea). El registro de consultas queda apagado.

### Líneas que no emite Laravel

No se promete que sean JSON, pero no pueden incluir datos sensibles:

| Origen | Regla |
|---|---|
| Registro de accesos del servidor web (Apache, si el contenedor lo usa) | **Desactivado.** Guarda IP y rutas con cadena de consulta |
| Registro de errores del servidor web | A `stderr`, nivel `warn`, con un formato que **no incluye la IP del cliente** |
| Scripts de inicio (migraciones, cuentas de prueba) | Imprimen solo mensajes fijos y el resultado. No reenvían la salida de los comandos (puede traer direcciones de conexión), no usan modo de traza (`set -x`) y no imprimen variables de entorno |
| PHP | `display_errors=Off`. Lo que pasa por Laravel sale como `error.excepcion` |
| Composer y la construcción de la imagen | No imprimen variables de entorno ni claves. Los logs de construcción de Render no son parte de esta regla |

Supuesto: Render puede guardar sus propios registros de acceso, fuera del alcance de la aplicación. No está confirmado.

## 7. Variables de entorno

Lista para esta versión, reunida de los tres contratos. Las claves se cargan directamente en Render y nunca van en el repositorio.

| Variable | Propósito | Secreta | Valor en Render |
|---|---|---|---|
| `APP_NAME` | Nombre público | No | `Portal de Torneos — demo académica` |
| `APP_ENV` | Entorno | No | `production` |
| `APP_KEY` | Clave de la aplicación | Sí | — |
| `APP_DEBUG` | Detalle de los errores | No | `false` |
| `APP_URL` | Dirección pública con https | No | `https://portal-torneos-demo.onrender.com` |
| `DB_CONNECTION` | Tipo de conexión | No | `pgsql` |
| `DB_URL` | Conexión directa y cifrada a la base | Sí | — |
| `SESSION_DRIVER` | Sesión en la base | No | `database` |
| `SESSION_LIFETIME` | Minutos de inactividad | No | `120` |
| `SESSION_SECURE_COOKIE` | Cookie solo por https | No | `true` |
| `CACHE_STORE` | Contadores de los límites en la base | No | `database` |
| `BCRYPT_ROUNDS` | Costo del hash | No | `12` |
| `REGLAS_USO_VERSION` | Versión de las reglas de uso | No | `v1` |
| `LOG_CHANNEL` | Canal JSON a `stderr` | No | Nombre que defina la implementación |
| `LOG_LEVEL` | Nivel mínimo | No | `info` |
| `CUENTA_JUGADOR_1_CORREO`, `CUENTA_JUGADOR_2_CORREO`, `CUENTA_ADMIN_CORREO` | Correos de las cuentas de prueba | No, pero no se publican | — |
| `CUENTA_JUGADOR_1_CLAVE`, `CUENTA_JUGADOR_2_CLAVE`, `CUENTA_ADMIN_CLAVE` | Contraseñas de las cuentas de prueba | Sí | — |
| `PRUEBA_IA_HABILITADA` | Interruptor de la prueba de IA | No | `false` |
| `PRUEBA_IA_MAX_LLAMADAS` | Tope acumulado de la prueba; máximo efectivo de 12 | No | `0` |
| `WORKERS_AI_ACCOUNT_ID` | Identificador de cuenta de Cloudflare | Se trata como secreta | — |
| `WORKERS_AI_TOKEN` | Clave con permisos solo para Workers AI | Sí | — |
| `ASISTENTE_HABILITADO` *(aprobado el 2 de diciembre de 2026)* | Interruptor del despliegue del asistente | No | `false` hasta autorización |
| `ASISTENTE_CONSENTIMIENTO_VERSION` *(aprobado el 2 de diciembre de 2026)* | Versión del consentimiento | No | `v1` |
| `ASISTENTE_MODO_MODELO` *(aprobado el 2 de diciembre de 2026)* | Modo del modelo (`C`, `B` o `A`) para las cuentas que no son administrador | No | `C` |
| `ASISTENTE_TOPE_CUENTA_HORA`, `ASISTENTE_TOPE_CUENTA_DIA`, `ASISTENTE_TOPE_SITIO_DIA`, `ASISTENTE_TOPE_SITIO_MES` *(aprobado el 2 de diciembre de 2026)* | Solo pueden bajar los topes. `ASISTENTE_TOPE_CUENTA_*` aplican solo al jugador (10 y 5); los del sitio (250 y 7.500) (cambio del 8/12/2026; antes 500 y 15.000, D-094) | No | Sin definir |
| `ASISTENTE_TOPE_ADMIN_HORA`, `ASISTENTE_TOPE_ADMIN_DIA` *(D-079, propuesta del 3 de diciembre de 2026)* | Solo pueden bajar los topes de la cuenta administrador (30 por hora y 30 por día, cambio del 8/12/2026); no cambian los del jugador | No | Sin definir (valen 30 y 30) |
| `SESION_TOPE_IP_MINUTO` *(D-080, propuesta del 3 de diciembre de 2026)* | Solo puede bajar el tope de intentos por IP y por minuto en `POST /registro` y `POST /ingreso` (10). Negativa o no entera equivale a 0 | No | Sin definir (vale 10) |
| `ASISTENTE_TOPE_IP_HORA` *(D-080, propuesta del 3 de diciembre de 2026)* | Solo puede bajar el tope de consultas del asistente por IP y por hora (30). Negativa o no entera equivale a 0 | No | Sin definir (vale 30) |
| `ASISTENTE_FILTRO_INYECCION` *(aprobado el 3 de diciembre de 2026, `asistente-proteccion.md`, sección 5; D-076)* | `activo` o `apagado`: la categoría `instrucciones` del filtro de entrada. Se apaga solo durante la evaluación del modelo, con permiso de la persona responsable | No | `activo` |
| `ASISTENTE_DISYUNTOR_FALLAS` *(aprobado el 3 de diciembre de 2026)* | Fallas seguidas que abren el disyuntor (1 a 10) | No | `3` |
| `ASISTENTE_DISYUNTOR_VENTANA_SEGUNDOS` *(aprobado el 3 de diciembre de 2026)* | Ventana de la racha de fallas (60 a 3.600) | No | `600` |
| `ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS` *(aprobado el 3 de diciembre de 2026)* | Espera antes de la prueba de reapertura (30 a 3.600) | No | `300` |

`PORT` la define Render y no se carga a mano. `TRUSTED_PROXIES` no se usa en esta versión: queda pendiente para el jueves 3 (sección 8). En local y en CI se usan valores propios, nunca los de producción.

## 8. IP del visitante detrás de Render (pendiente)

**Nota de cambio, 3 de diciembre de 2026 (D-080, decisión de la persona responsable; aprobado por la persona responsable el 3 de diciembre de 2026):** la aplicación usa la IP solo como clave del límite por IP, con el encabezado `CF-Connecting-IP` si viene y válido, y si no `$request->ip()`. No se guarda ni se registra (`sesion.md`, 7.1). El supuesto **H-D080** (que `CF-Connecting-IP` no puede falsificarse en `*.onrender.com`) **no está confirmado en documentación oficial de Render**; su fuente es un artículo de Render sobre otro producto. Las pruebas 1 y 2 de abajo se hacen con ese encabezado, y `TRUSTED_PROXIES` sigue sin usarse salvo que la prueba muestre que hace falta. Los pendientes de esta sección se leen con esto. **Hay que revisar** los criterios de logs (12) y los de abajo.

Antes de D-080: **la aplicación no usaba ni guardaba la IP**. Quedan para el jueves 3, antes de cerrar la parte de seguridad.

Supuestos sin confirmar (ni la documentación leída ni una prueba real los respaldan): el proxy de Render reenvía la IP del visitante en un encabezado como `X-Forwarded-For`; no se sabe cuántos intermediarios hay, si conserva un valor falso enviado por el cliente ni si su dirección es estable.

Regla: la aplicación debe confiar solo en los intermediarios que correspondan y nunca en cualquier valor del encabezado (la variable `TRUSTED_PROXIES` se define ese día). Las pruebas, sin registrar IPs:

1. Varios pedidos desde un equipo con distintos `X-Forwarded-For` falsos: el límite por IP los sigue contando como un único origen.
2. Un pedido desde otra red (datos móviles): no comparte el contador con la primera.

## 9. Criterios de aceptación

### Automáticos

1. `GET /salud` devuelve 200, `application/json` y `{"estado":"ok"}`, sin `Set-Cookie`.
2. Con la base inalcanzable, `/salud` sigue devolviendo 200.
3. Durante `GET /salud` hay cero consultas a la base y no se crea ninguna fila de sesión ni de caché. No escribe líneas de log.
4. `GET /estado` con la base disponible devuelve 200 con "Disponible" y la hora con el formato `dd/mm/aaaa HH:mm:ss (hora de Argentina)`, sin `Set-Cookie`.
5. Con la base inalcanzable, `GET /estado` devuelve 503 con `Retry-After: 30`, "No disponible" y sin texto de excepción, dirección ni nombre de base.
6. Dos aperturas de `/estado` en 15 s hacen una sola consulta. `/estado` no contiene versiones, rutas internas, variables ni números de cuentas.
7. Ningún pedido a `/salud`, `/estado` ni `/reglas-de-uso` llama al cliente de IA (el simulado registra cero llamadas).
8. Con la base inalcanzable, las vistas de error 403, 404, 409, 419, 422, 429, 500 y 503 se pueden mostrar sin consultar la base ni la sesión, y no contienen trazas, rutas internas ni apodo.
9. Con `APP_DEBUG=false`, una ruta inexistente y un error interno provocado devuelven páginas sin trazas.
10. Con `APP_ENV=production` y `APP_URL` con `https`, los enlaces, la acción de los formularios y los `Location` de las redirecciones empiezan con `https://`, aunque el pedido llegue por `http` y con un `X-Forwarded-Proto` falso. Con `APP_ENV=testing` se generan con `http://`.
11. Cada línea de log es JSON válido de una sola línea con `ts`, `nivel`, `evento` y `solicitud`; `app.arranque` lleva un identificador propio del arranque.
12. Tras un registro y un ingreso de prueba, los logs capturados no contienen el correo, el apodo, la contraseña, la fecha, la IP ni la cookie usados.
13. Con una excepción cuyo mensaje contiene `MARCADOR-SECRETO-123`, el log no lo contiene y trae solo clase, archivo y línea.
14. Los archivos de configuración del contenedor tienen el registro de accesos desactivado, el formato de errores sin IP y los scripts de inicio sin modo de traza ni impresión de variables.
15. Si falla una migración, el arranque termina con error y no inicia el servidor web. Si falla solo la creación de las cuentas de prueba, el servidor web inicia y `app.arranque` indica `cuentas_prueba: error`. En los dos casos, la salida no muestra claves ni la dirección de la base.

### En el sitio publicado

1. La comprobación automática de Render usa `/salud` y marca el servicio como saludable.
2. Las URL de los enlaces, formularios y redirecciones y la cookie de sesión (`Secure`) usan https; se anota qué comportamiento se observó con el proxy de Render.
3. Las líneas de log de la aplicación se ven en los logs de Render y son JSON de una línea. Se revisa que ninguna línea del servidor web contenga IP ni cadenas de consulta.

### Pendientes para el jueves 3 (obligatorios antes de cerrar la parte de seguridad)

1. Se comprueba cómo llega la IP desde el proxy de Render y se configura `TRUSTED_PROXIES` solo para los intermediarios necesarios.
2. Prueba del encabezado falso (sección 8, prueba 1) hecha en el sitio publicado, con resultado anotado.
3. Prueba desde otra red (sección 8, prueba 2) hecha, con resultado anotado.
4. Si se logra la IP real, los límites por IP de `sesion.md` se activan y se prueban; si no, se informa y decide la persona responsable.
