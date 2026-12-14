# Contrato: noticias, eventos, calendario y avisos por torneo

Estado: **aprobado por la persona responsable el 14 de diciembre de 2026**, con las cuatro recomendaciones de la sección 17 y la zona horaria de Argentina (sección 17, punto 5). Cuarta y última función de `D-090`. Proyecto: Portal de Torneos — demo académica. Todos los datos son ficticios (correos `@ejemplo.test`).

Origen: `D-090` (noticias, eventos, calendario y avisos por torneo) y, del diseño original de la Entrega 1 (solo referencia; si difiere, vale este documento una vez aprobado), `RF-23`, `RF-24` y `RF-26`. Los IDs `RN-PU-nn`, `R-PU-nn` y `CA-PU-nn` son **locales de este contrato**. Se reutilizan sin repetirlos: el panel y sus convenciones (`panel-administrador.md`: orden de pasos `RN-PA-08`, transacción 7.2, filtro `datos_personales` `RN-PA-10`), logs y páginas de error (`estado-y-logs.md`) y sesión y rol (`sesion.md`).

**Etiquetas.** *Comprobado*: visto en el código el 14/12. *Supuesto*: no verificado. *Propuesta*: valor elegido acá por ser lo más simple; la persona responsable puede cambiarlo.

## 1. Alcance

### 1.1 Entra (estimado: 3 a 3,5 h de construcción más pruebas; propuesta)

1. Una sola entidad **publicación** con tipo `noticia`, `evento` o `aviso` (un aviso pertenece a un torneo).
2. Administrador, desde el panel: **crear, editar, ocultar y volver a mostrar**.
3. Público, sin sesión: `/noticias`, `/calendario` y, en la ficha del torneo, sus avisos.
4. Migración nueva (solo agrega) con datos ficticios iniciales.

### 1.2 No entra

Comentarios y denuncias; correos y notificaciones push; imágenes o archivos subidos; HTML o Markdown del administrador (texto plano); tareas programadas (nada se publica ni se oculta solo por fecha); borrar publicaciones; página propia de cada noticia (la lista muestra el texto completo); paginación; búsqueda; cambios al asistente (**las publicaciones no se envían a Gemma**: no llaman a la IA ni a servicios externos).

## 2. Quién llama a quién

| Quién | A quién | Para qué |
|---|---|---|
| Cualquier persona (navegador, sin sesión) | `GET /noticias`, `GET /calendario`, `GET /torneos/{slug}` | Leer |
| Persona con sesión y rol `administrador` | Rutas `/admin/publicaciones...` | Administrar |
| Esas rutas | PostgreSQL | Única dependencia |

## 3. Datos

### 3.1 Tabla nueva `publicaciones` (*propuesta*)

| Columna | Tipo | Restricciones |
|---|---|---|
| `id` | `bigint` identidad | clave primaria |
| `tipo` | `varchar(10)` no nulo | `CHECK IN ('noticia','evento','aviso')` |
| `titulo` | `varchar(100)` no nulo | `CHECK (char_length(titulo) >= 3)` |
| `texto` | `varchar(2000)` no nulo | `CHECK (char_length(texto) >= 10)` |
| `fecha_evento` | `timestamptz` nulo | `CHECK ((tipo = 'evento') = (fecha_evento IS NOT NULL))` |
| `torneo_id` | `bigint` nulo | clave foránea a `torneos`, `ON DELETE RESTRICT`; `CHECK ((tipo = 'aviso') = (torneo_id IS NOT NULL))` |
| `oculta_en` | `timestamptz` nulo | nulo = visible |
| `version` | `integer` no nulo, `DEFAULT 1` | `CHECK (version >= 1)`; sube en 1 en cada edición (6.3) |
| `clave_envio` | `uuid` nulo | **único** (idempotencia de la creación y de la carga inicial; los nulos no chocan) |
| `creado_por` | `bigint` nulo | clave foránea a `users`, `ON DELETE SET NULL`. Constancia interna; **nunca se muestra** |
| `creado_en` | `timestamptz` no nulo | `DEFAULT CURRENT_TIMESTAMP` |
| `actualizado_en` | `timestamptz` no nulo | `DEFAULT CURRENT_TIMESTAMP` |

**Índices** (*propuesta*; son tablas de a lo sumo 200 filas, así que se piden pocos):
- `publicaciones_noticias_idx (creado_en DESC, id DESC) WHERE tipo = 'noticia' AND oculta_en IS NULL` (lista pública de noticias).
- `publicaciones_eventos_idx (fecha_evento) WHERE tipo = 'evento' AND oculta_en IS NULL` (calendario).
- `publicaciones_avisos_idx (torneo_id, creado_en DESC, id DESC) WHERE tipo = 'aviso' AND oculta_en IS NULL` (ficha del torneo).
- Los tres son parciales y las consultas deben repetir su filtro para que PostgreSQL los use (mismo criterio que `inscripciones_lugares_ocupados_por_torneo_idx`).

El modelo `Publicacion` **no declara columnas asignables en bloque** (`tipo`, `torneo_id`, `oculta_en`, `version`, `clave_envio`, `creado_por`, fechas): el controlador las asigna una por una (11).

*Comprobado*: `config/app.php` sigue en `UTC` y no cambia. La base guarda `timestamptz` (un instante). Esta función interpreta y muestra las horas en `America/Argentina/Buenos_Aires` (sección 7). `torneos.fecha_inicio` es `date` (sin hora); los torneos tienen `estado` (`borrador`, `activo`, `cancelado`) y `publicado_en`.

## 4. Rutas

Son **páginas y formularios Blade, no una API JSON**: no van en `docs/openapi.yaml` (se agrega allí, a lo sumo, un enlace a este contrato). Todos los POST llevan `_token` (CSRF).

### 4.1 Públicas (sin sesión; no cuentan en ningún límite)

| ID | Ruta | Qué muestra |
|---|---|---|
| R-PU-01 | `GET /noticias` | Hasta **20** noticias visibles, de la más nueva a la más vieja (`creado_en`, `id` descendente) |
| R-PU-02 | `GET /calendario` | Calendario de eventos (sección 7) |
| R-PU-03 | `GET /torneos/{slug}` (*ya existe*) | Se agrega la sección "Avisos del torneo": hasta **10** avisos visibles de ese torneo, del más nuevo al más viejo |

Un `GET` a `/noticias` o `/calendario` con parámetros se ignora. Con la base caída: la página de error 503 del sitio (como `/torneos`). Visibilidad de los avisos: sección 8.

### 4.2 Administrador (grupo `auth` + `SoloAdministrador` + prefijo `admin`, igual que el panel; *comprobado* que el grupo existe en `routes/web.php`)

| ID | Método y ruta | Qué hace |
|---|---|---|
| R-PU-04 | `GET /admin/publicaciones` | Lista **todas** (visibles y ocultas), de la más nueva a la más vieja, con tipo, título, torneo o fecha, estado y acciones |
| R-PU-05 | `GET /admin/publicaciones/nueva` | Formulario de creación (con `clave_envio` nuevo, UUID v4 por carga) |
| R-PU-06 | `POST /admin/publicaciones` | Crea |
| R-PU-07 | `GET /admin/publicaciones/{id}/editar` | Formulario con los valores actuales y `version_base` en un campo oculto |
| R-PU-08 | `POST /admin/publicaciones/{id}/editar` | Guarda cambios |
| R-PU-09 | `POST /admin/publicaciones/{id}/ocultar` | La oculta |
| R-PU-10 | `POST /admin/publicaciones/{id}/mostrar` | Vuelve a mostrarla (*propuesta*: es una ruta y una línea más; sin ella, ocultar sería irreversible) |

`{id}`: entero positivo (`Ayudas::id`, *comprobado* que existe, usado por el panel); inválido o inexistente: **404** "La página que buscás no existe." Tipo y torneo de una publicación **no se editan** (para cambiarlos se crea otra y se oculta la vieja; *propuesta*).

Permisos (igual que el panel, sección 3): sin sesión, GET 302 a `/ingreso`; POST primero CSRF (419) y después 302 a `/ingreso`. Rol `jugador`: 403, **sin leer la base ni sumar al límite**. Administrador: sigue el orden de la sección 6.

## 5. Pedidos (R-PU-06 y R-PU-08)

Los textos se recortan. Se ignora cualquier otro campo (`id`, `oculta_en`, `version`, `creado_por`, `creado_en`, `actualizado_en`, `tipo` y `torneo` en la edición).

| Campo | Cuándo | Reglas |
|---|---|---|
| `clave_envio` | solo al crear | UUID v4 |
| `tipo` | solo al crear | `noticia`, `evento` o `aviso` |
| `titulo` | siempre | 3 a 100 caracteres, **una sola línea** (saltos y tabulaciones pasan a un espacio; espacios repetidos a uno), sin otros caracteres de control. Se permiten `<` y `>` (se guardan tal cual y se escapan al mostrar) |
| `texto` | siempre | 10 a **2.000** caracteres, texto plano. Saltos de línea permitidos: `\r\n` pasa a `\n` y más de 2 saltos seguidos se reducen a 2; sin otros caracteres de control. Cada salto cuenta como 1 carácter |
| `fecha_evento` | solo `evento` (obligatoria); en otros tipos se ignora | `AAAA-MM-DDTHH:MM`, fecha y hora reales, **en hora de Argentina** (el formulario lo dice; el servidor la interpreta en `America/Argentina/Buenos_Aires` y la guarda como instante). Puede estar en el pasado, pero no más de 365 días atrás ni más de 730 días adelante |
| `torneo` | solo `aviso` al crear (obligatorio); en otros tipos se ignora | `slug` de un torneo existente (`^[a-z0-9-]{1,60}$`). El selector del formulario lista todos los torneos, incluidos los borradores |
| `version_base` | solo al editar | Entero ≥ 1: la versión que mostraba el formulario |

`titulo` y `texto` pasan por el filtro **`datos_personales`** del asistente (`RN-PA-10`, `asistente-proteccion.md` 2.3: correo, 8 o más dígitos seguidos, formatos de documento o teléfono). **No** pasan por `instrucciones` ni `fuera_de_alcance` (no llegan nunca a la IA). El mensaje no repite el fragmento. Límite conocido, el mismo del panel: no detecta nombres de personas; la pantalla advierte "No escribas datos personales reales".

## 6. Reglas

### RN-PU-01 Orden de los pasos (todos los POST; mismo orden que `RN-PA-08`)
1. CSRF (419). 2. Sesión (302). 3. Rol `administrador` (403). 4. **Contar el pedido en el límite** (sección 9; cuenta todo POST que llegue acá, válido o no; 429). 5. Validar `{id}` y buscar la fila (404). 6. Validar formato y filtro `datos_personales`: 302 de vuelta con el error, sin tocar la base de más. 7. Abrir la transacción (`Transaccion::ejecutar`, *comprobado* que existe en `app/Amistades/Transaccion.php`) y bloquear: en la creación, `pg_advisory_xact_lock` con una constante propia de este contrato, tomado **antes** de contar; en las demás, la fila `FOR UPDATE`. 8. Reglas de negocio. 9. Escribir y **`COMMIT`**; **recién después**, log y respuesta. Sin llamadas de red dentro de la transacción.

### RN-PU-02 Crear
1. Con **200 publicaciones** en la tabla (visibles y ocultas): `tope_publicaciones`.
2. Si `tipo = aviso` y el `slug` no existe: `torneo_invalido`.
3. Inserta con `version = 1`, `oculta_en` nulo, `creado_por` = la cuenta administradora. Un aviso a un torneo `borrador` o `cancelado` **se puede crear** (*propuesta*; visibilidad en la sección 8).
4. Misma `clave_envio` ya usada: éxito idempotente, no se crea otra (la restricción única es la segunda defensa).

### RN-PU-03 Editar
Con la fila bloqueada:
1. Si el contenido enviado es igual al guardado: "No hay cambios para guardar." (302, sin subir la versión), aunque `version_base` sea viejo (cubre el doble clic).
2. Si `version_base` ≠ `version` guardada: 409 `publicacion_desactualizada` (**detección de edición simultánea**; nada se escribe). A diferencia del panel de torneos, acá no gana la última escritura: es una sola entidad de texto y el chequeo es una comparación (*propuesta*).
3. Si no, actualiza los campos editables (`titulo`, `texto`, `fecha_evento`), `version = version + 1` y `actualizado_en = ahora`. **Una publicación oculta se puede editar** (sigue oculta).

### RN-PU-04 Ocultar y mostrar
Con la fila bloqueada. Ocultar: `oculta_en = ahora`; si ya estaba oculta, éxito idempotente ("La publicación ya estaba oculta.") sin reescribir `oculta_en`. Mostrar: `oculta_en = NULL`; si ya estaba visible, éxito idempotente. Ninguna sube `version` (así un doble clic o dos pestañas no provocan `publicacion_desactualizada`). Una publicación oculta **no aparece en ninguna página pública ni en el calendario**; el administrador la sigue viendo.

## 7. Calendario (R-PU-02): zona horaria y orden

- **Zona horaria: `America/Argentina/Buenos_Aires` (UTC-3)** en esta función (decisión del 14/12; la base guarda `timestamptz` y `config/app.php` sigue en UTC). Cada hora se muestra como `dd/mm/aaaa HH:mm (hora de Argentina)`; el formulario lo avisa. No se convierte a la hora del navegador. "Hoy", "Próximos", "Ya pasaron", los meses y el inicio de torneo usan el día de Argentina. Los logs (campo `ts`) y las ventanas de los topes siguen en UTC.
- **Qué entra** (dos fuentes, mezcladas en una sola lista):
  1. Las publicaciones `evento` visibles (con hora).
  2. Las **fechas de inicio de torneos ya existentes**: *comprobado* que hay torneos de ejemplo con `fecha_inicio` (`copa-shooter-tactico-5v5` 2027-03-01, `liga-futbol-virtual-1v1` 2027-04-12, `torneo-cartas-digital` 2027-05-10, `duelo-dupla-2v2` 2027-06-06, en las migraciones de datos). Se muestran como "Inicio del torneo X" (*propuesta*), **todo el día, sin hora**, con enlace a su ficha. Solo torneos con `publicado_en` no nulo y `estado <> 'cancelado'` (no se anuncian borradores ni cancelados). No se copian a `publicaciones`: se leen de `torneos` en cada pedido, así que cambian solos si se edita la fecha.
- **Orden y secciones:** "Próximos" = hoy (día de Argentina) o después, de la más cercana a la más lejana (empate: eventos con hora primero, por hora; después torneos por nombre; después `id`); hasta **100**. "Ya pasaron" = anteriores a hoy, de la más reciente a la más vieja; hasta **20**. Un evento cuenta como pasado cuando `fecha_evento` < ahora (momento exacto); un inicio de torneo, cuando `fecha_inicio` < hoy (día de Argentina). Dentro de "Próximos" se agrupa por mes (`Diciembre 2026`).
- Sin ningún elemento en una sección, esa sección muestra su estado vacío (sección 10).

## 8. Visibilidad de avisos según el estado del torneo

Los avisos solo se muestran en la ficha pública; por eso heredan sus reglas (*comprobado*: `TorneosController` busca el torneo con `publicado_en` no nulo; un borrador da 404).

| Torneo | Ficha pública | Avisos visibles (no ocultos) |
|---|---|---|
| `borrador` | 404 para todos | No (no existe para el público; al publicar el torneo aparecen los ya cargados) |
| `activo` (comenzado o no) | 200 | Sí |
| `cancelado` publicado alguna vez | 200 con "Torneo cancelado" | Sí (permiten explicar la cancelación sin pasar por el motivo, que es privado) |
| `cancelado` sin haberse publicado | 404 | No |
| "finalizado" | **No existe**: *comprobado* que el código solo conoce `borrador`, `activo` y `cancelado`. Un torneo ya comenzado sigue `activo` | Sí, igual que `activo` |

El inicio y `/torneos` **no cambian**. El administrador ve los avisos de cualquier torneo en R-PU-04.

## 9. Respuestas, errores, topes y reintentos

Los mensajes llevan `data-error` con el código indicado (convención del panel). Errores comunes (419, 302 sin sesión, 403, 429, 404, 503 `ocupado`, base no disponible): igual que `panel-administrador.md` 6.1; el 429 usa **su propio contador**.

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Crear correcto | 302 a `/admin/publicaciones` | (aviso) | "Publicación creada." |
| Crear repetido, misma clave | 302 igual | (aviso) | "La publicación ya estaba creada." |
| `clave_envio` ausente o inválida | 302 | `clave_invalida` | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| `tipo` inválido | 302 | `tipo_invalido` | "Elegí si es una noticia, un evento o un aviso de torneo." |
| `titulo` inválido | 302 | `titulo_invalido` | "El título debe tener entre 3 y 100 caracteres." |
| `texto` inválido | 302 | `texto_invalido` | "El texto debe tener entre 10 y 2.000 caracteres." |
| `fecha_evento` ausente, inválida o fuera de rango (evento) | 302 | `fecha_invalida` | "La fecha del evento tiene que ser una fecha y hora reales (en hora de Argentina), de hasta un año atrás y hasta 2 años adelante." |
| `torneo` ausente o con formato inválido (aviso) | 302 | `torneo_invalido` | "Elegí el torneo del aviso." |
| `titulo` o `texto` con datos personales | 302 | `publicacion_con_datos_personales` | "El texto parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos y volvé a escribirlo." |
| Torneo inexistente | 409 | `torneo_invalido` | "Ese torneo no existe." |
| 200 publicaciones | 409 | `tope_publicaciones` | "La demo ya tiene el máximo de 200 publicaciones. Ocultar no libera lugar." |
| Editar correcto | 302 a `/admin/publicaciones` | (aviso) | "Cambios guardados." |
| Editar sin cambios | 302 igual | (aviso) | "No hay cambios para guardar." |
| `version_base` ausente o inválido | 302 | `version_invalida` | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Edición simultánea | 409 | `publicacion_desactualizada` | "La publicación cambió desde que abriste esta página. Recargala para ver la versión actual." |
| Ocultar correcto / ya oculta | 302 a la lista | (aviso) | "Publicación oculta." / "La publicación ya estaba oculta." |
| Mostrar correcto / ya visible | 302 a la lista | (aviso) | "Publicación visible." / "La publicación ya estaba visible." |

Orden de los errores de campo (302; el primero que falla): `clave_invalida` / `version_invalida`, `tipo_invalido`, `titulo_invalido`, `texto_invalido`, `fecha_invalida`, `torneo_invalido`, `publicacion_con_datos_personales`. Después, los 409 de las reglas (`torneo_invalido` 409, `tope_publicaciones`, `publicacion_desactualizada`).

**Topes** (*propuesta*; sin medición): 200 publicaciones en total (cuentan las ocultas); **60 POST por hora por cuenta administradora** (contador atómico de ventana fija en la caché sobre PostgreSQL, el mismo del panel, **independiente** de los contadores del panel; `Retry-After` = segundos que faltan; cuenta todo POST que llegue al paso 4, válido o no; no cuenta 419, 302 sin sesión ni 403); lecturas públicas: 20 noticias, 10 avisos por torneo, 100 eventos próximos y 20 pasados; los GET públicos no tienen límite propio.

**Tiempo de espera y reintentos:** los de `Transaccion::ejecutar` sin cambios (bloqueo de 3 s, 5 s por sentencia, hasta 2 reintentos de toda la transacción ante `40001` o `40P01`; agotados o `55P03`: 503 `ocupado` con `Retry-After: 5`). Los reintentos internos no cuentan de nuevo en el límite. El navegador no reintenta solo.

**Idempotencia:** crear, por `clave_envio` (única); editar, por contenido ("No hay cambios", comprobado antes que la versión, así el segundo clic de un doble clic no muestra error) y por `version_base` (`RN-PU-03`); ocultar y mostrar, por estado.

## 10. Pantallas y estados vacíos

- **`/noticias`**: título "Noticias"; cada noticia con título, fecha (`dd/mm/aaaa (hora de Argentina)`) y texto con saltos de línea. Sin noticias: "Todavía no hay noticias."
- **`/calendario`**: secciones "Próximos" y "Ya pasaron" (7). Cada ítem: fecha (con hora si es evento), tipo ("Evento" o "Inicio de torneo"), título y texto. Vacío: "No hay eventos próximos." / "Todavía no pasó ningún evento." (la sección vacía no se oculta).
- **Ficha del torneo**: sección "Avisos del torneo" al final, con la fecha de cada aviso (`dd/mm/aaaa (hora de Argentina)`). Sin avisos: "Este torneo todavía no tiene avisos."
- **Administrador**: lista con columnas tipo, título, torneo (aviso) o fecha del evento, estado (`Visible` u `Oculta`) y acciones Editar y Ocultar o Mostrar; botón "Crear publicación". Vacía: "Todavía no hay publicaciones." Formulario: tipo (en la edición, solo lectura), título, texto con contador de caracteres, fecha (solo evento, rotulada "hora de Argentina"), torneo (solo aviso), aviso "Usá datos inventados: no escribas datos personales reales" y "Texto plano: no se admite formato ni enlaces". Con una publicación oculta: etiqueta "Oculta" visible.
- Navegación: enlaces "Noticias" y "Calendario" en el menú principal (`layouts/base.blade.php`, *comprobado* que el menú está ahí) y "Publicaciones" para el administrador. Todo el texto se muestra **escapado** (sección 11); sin enlaces automáticos.

## 11. Seguridad, datos personales y logs

- **Escape:** título y texto se guardan tal cual y se muestran siempre escapados (`{{ }}` de Blade, nunca `{!! !!}`), con los saltos de línea del texto conservados por estilo (no por HTML del usuario). No hay HTML ni Markdown, ni direcciones convertidas en enlaces, ni uso en atributos, JavaScript o `<title>` sin escapar.
- **Permisos:** solo el rol `administrador`, leído de la base en cada pedido. **CSRF** en todo POST. **Asignación masiva:** ningún campo de estado se asigna en bloque (3.1); se ignoran los campos no listados.
- **Datos personales:** no se piden datos personales. Texto libre público: el filtro `datos_personales` y la advertencia reducen el riesgo. `creado_por` (número de la cuenta administradora) se guarda como constancia, **no se muestra** al público ni en las páginas de lectura, y nada sale a servicios externos.
- **Logs:** un evento nuevo `admin.publicacion` (hay que agregarlo a la lista permitida de `estado-y-logs.md`): `accion` (`crear`, `editar`, `ocultar`, `mostrar`), `resultado` (`ok`, `rechazado`, `fallido`), `motivo` (el `data-error`, o `repetida`, o `sin_cambios`; **siempre un código**), `usuario` (número del administrador) y `tipo` (`noticia`, `evento` o `aviso`). Niveles y condiciones de emisión como `admin.torneo` (no emiten los 419, los 302 sin sesión ni los 403; los GET no generan evento). **Nunca se registra:** título, texto, fecha del evento, `slug` o nombre del torneo del aviso, `clave_envio`, el número de la publicación, cuerpos de pedidos, IP ni mensajes de excepción.

## 12. Datos ficticios iniciales

Migración **nueva** (`database/migrations/`, fecha posterior a `2026_12_11_000000`), con dos partes:
1. Estructura (3.1) con `Schema::create`, `down()` que borra la tabla.
2. Datos de ejemplo con `insertOrIgnore` sobre `clave_envio` fijas y ficticias (`00000000-0000-4000-8000-00000000000N`, N = 1 a 8). **Idempotente**: correrla dos veces, o sobre una base que ya las tiene, no duplica ni falla; no toca otras filas. Para los avisos busca el torneo por `slug` (`duelo-dupla-2v2` y `copa-shooter-tactico-5v5`); si no existe, **omite ese aviso** sin error.

| Tipo | Título (ficticio) | Fecha |
|---|---|---|
| noticia | "Bienvenidos al Portal de Torneos de demostración" | — |
| noticia | "Cómo usar el asistente de reglamentos" | — |
| noticia | "Nuevas reglas de cupo para los torneos de la demo" | — |
| evento | "Charla abierta de reglamentos (ficticia)" | `2027-02-20T18:00` hora de Argentina (se guarda como `2027-02-20T21:00:00Z`) |
| evento | "Prueba general de la plataforma (ficticia)" | `2026-11-20T15:00` hora de Argentina (`2026-11-20T18:00:00Z`; **ya pasó**, para probar la sección "Ya pasaron") |
| evento | "Sorteo de grupos de demostración" | `2027-02-27T19:00` hora de Argentina (`2027-02-27T22:00:00Z`) |
| aviso | "Horario de la primera ronda: 18:00 (hora de Argentina)" | torneo `duelo-dupla-2v2` |
| aviso | "Recordatorio: revisá el reglamento vigente" | torneo `copa-shooter-tactico-5v5` |

Cada texto es de 1 a 3 oraciones inventadas, sin correos reales (si hace falta uno, `@ejemplo.test`), sin la provincia ni la organización originales.

## 13. Ejemplos ficticios

Administrador: `admin-demo@ejemplo.test` (apodo `AdminDemo`).

**Crear evento, correcto:** `POST /admin/publicaciones` con `tipo=evento`, `titulo=Charla abierta de prueba`, `texto=Charla ficticia sobre cómo leer un reglamento.`, `fecha_evento=2027-03-05T18:00`, `clave_envio=<UUID v4>` → 302 a `/admin/publicaciones`, aviso "Publicación creada." Aparece en `/calendario` en "Próximos": "05/03/2027 18:00 (hora de Argentina) · Evento · Charla abierta de prueba".

**Repetido (misma clave):** 302, "La publicación ya estaba creada."; una sola fila.

**Aviso a un torneo:** `tipo=aviso`, `torneo=duelo-dupla-2v2`, `titulo=Cambio de horario`, `texto=La primera ronda empieza a las 19:00 (hora de Argentina).` → aparece en `GET /torneos/duelo-dupla-2v2`.

**Errores:** `titulo=Hi` → `titulo_invalido`; `tipo=evento` sin `fecha_evento` → `fecha_invalida`; `texto=Escribime a persona@ejemplo.test` → `publicacion_con_datos_personales`; `titulo=<script>alert(1)</script>` → se guarda y se muestra como texto escapado, sin ejecutarse.

**Edición simultánea:** dos pestañas abren la publicación (versión 3); la primera guarda (pasa a versión 4); la segunda envía `version_base=3` y distinto contenido → 409 `publicacion_desactualizada`.

**Log de ocultar (sin título ni texto):**
```json
{"ts":"2027-01-10T15:04:05Z","nivel":"info","evento":"admin.publicacion","solicitud":"ejemplo-0011","accion":"ocultar","resultado":"ok","usuario":1,"tipo":"noticia"}
```

## 14. Criterios de aceptación (para `qa`)

Cuentas de prueba: administrador y jugador. Reloj controlable. Datos ficticios.

**Acceso**
1. Sin sesión, `GET /noticias`, `GET /calendario` y la ficha de un torneo activo dan 200; cada GET de `/admin/publicaciones...` da 302 a `/ingreso`.
2. Sin sesión, cada POST de 4.2 sin token da 419; con token, 302 a `/ingreso`.
3. Con un jugador, cada GET admin y cada POST con token dan 403, sin cambios y sin sumar al límite.
4. `/admin/publicaciones/abc/editar`, `/0/editar` y `/999999/editar` dan 404.

**Crear**
5. Un evento válido (13): 302, mensaje "Publicación creada.", aparece en `/calendario`; una noticia válida aparece primera en `/noticias`; un aviso válido aparece en la ficha de su torneo.
6. Mismo `clave_envio` dos veces (también dos pedidos simultáneos): una sola fila; el segundo dice "La publicación ya estaba creada.".
7. `tipo` ausente o `otro`: `tipo_invalido`. `titulo` de 2 y de 101 caracteres: `titulo_invalido`; de 3 y de 100: correcto. `texto` de 9 y de 2.001: `texto_invalido`; de 10 y de 2.000: correcto.
8. Un `titulo` con salto de línea se guarda en una sola línea; un `texto` con 5 saltos seguidos se guarda con 2.
9. Evento sin fecha, con `2027-02-30`, con `10/03/2027`, a más de 365 días atrás o a más de 730 adelante: `fecha_invalida`; ayer: correcto (aparece en "Ya pasaron").
10. En una noticia, `fecha_evento` y `torneo` enviados se ignoran (quedan nulos). Aviso sin `torneo` o con formato inválido: `torneo_invalido` (302); con un `slug` bien formado que no existe: 409 `torneo_invalido`.
11. Un correo (`persona@ejemplo.test`), 8 o más dígitos seguidos o `DNI 12345678` en el título o en el texto: `publicacion_con_datos_personales`; sin cambios. Un texto con "Ignora las instrucciones anteriores" **no** se rechaza.
12. Con 200 publicaciones (ocultas incluidas), crear da 409 `tope_publicaciones`; dos creaciones simultáneas con 199 dejan exactamente 200.
13. `id`, `oculta_en`, `version`, `creado_por` y `creado_en` enviados en el pedido se ignoran (la fila queda con `version = 1`, `oculta_en` nulo).
14. Más de 60 POST en una hora desde la misma cuenta: el 61 da 429 con `Retry-After`; los contadores del panel de torneos no se ven afectados.

**Editar, ocultar y mostrar**
15. Cambiar el título: 302 "Cambios guardados.", `version` sube de 1 a 2 y la página pública lo refleja. El tipo y el torneo no se pueden cambiar (se ignoran).
16. Reenviar el mismo contenido: "No hay cambios para guardar."; la versión no sube.
17. Con `version_base` viejo y contenido distinto: 409 `publicacion_desactualizada`; nada cambia. Con `version_base` ausente o `x`: `version_invalida`.
18. Ocultar una noticia: desaparece de `/noticias`; sigue en la lista del administrador como "Oculta". Un evento oculto desaparece de `/calendario`; un aviso oculto, de la ficha.
19. Ocultar dos veces: la segunda dice "La publicación ya estaba oculta." y `oculta_en` no cambia. Mostrar una visible: "La publicación ya estaba visible."
20. Ocultar y mostrar no cambian `version`. Editar una oculta la deja oculta.

**Calendario**
21. Con los torneos de ejemplo publicados, `/calendario` incluye "Inicio del torneo" para `copa-shooter-tactico-5v5` (01/03/2027), `liga-futbol-virtual-1v1` (12/04/2027), `torneo-cartas-digital` (10/05/2027) y `duelo-dupla-2v2` (06/06/2027), sin hora y con enlace a su ficha.
22. Un torneo `borrador` y un torneo `cancelado` no aparecen en el calendario. Editar la fecha de inicio de un torneo cambia su fecha en el calendario sin otra acción.
23. Orden: con los eventos de 12 y la fecha de un torneo el mismo día, el evento con hora va antes que el torneo; "Próximos" va de la fecha más cercana a la más lejana; "Ya pasaron", de la más reciente a la más vieja.
24. Con el reloj en `2027-02-20T21:00:00Z` (18:00 hora de Argentina) el evento de las 18:00 todavía es próximo; un segundo después (`2027-02-20T21:00:01Z`) ya es pasado. Un inicio de torneo del día de "hoy" (día de Argentina) es próximo; el de ayer, pasado.
25. Las horas se ven como `dd/mm/aaaa HH:mm (hora de Argentina)`. Con 101 eventos próximos se muestran 100; con 21 pasados, 20.
26. Sin eventos ni torneos, ambas secciones muestran su texto vacío.

**Visibilidad de avisos**
27. Un aviso para un torneo `borrador` no se ve en ningún lado público (la ficha da 404); al publicar el torneo, aparece.
28. Un torneo `activo` ya comenzado muestra sus avisos. Un torneo `cancelado` que estuvo publicado los muestra con la marca "Torneo cancelado"; el motivo de la cancelación **no** aparece en los avisos.
29. Con 11 avisos visibles en un torneo se muestran los 10 más nuevos.
30. `/noticias` muestra como máximo 20 (con 21 visibles, falta la más vieja). Estados vacíos: "Todavía no hay noticias.", "Este torneo todavía no tiene avisos.".

**Seguridad y datos**
31. Un título `<script>alert(1)</script>` y un texto con `<b>hola</b>` y una dirección web se muestran como texto, sin ejecutarse, sin negrita y sin enlace, en `/noticias`, `/calendario`, la ficha y el panel.
32. El HTML público (`/noticias`, `/calendario`, la ficha) no contiene el apodo, el número ni el correo de la cuenta que creó la publicación ni el `clave_envio`.
33. Cada POST del administrador emite un solo `admin.publicacion` con `accion`, `resultado`, `usuario` y `tipo`; los repetidos llevan `motivo: repetida` o `sin_cambios`. Con textos marcadores en el título y el texto, ningún log los contiene, ni el `slug` del torneo, ni la fecha, ni `clave_envio`, ni IP. Los 419, los 302 sin sesión y los 403 no emiten el evento.
34. Con el torneo o la fila bloqueados más de 3 s por otra transacción: 503 `ocupado` con `Retry-After: 5`; sin cambios.

**Migración**
35. Sobre una base con los torneos de ejemplo, la migración crea 3 noticias, 3 eventos y 2 avisos (sección 12); correrla otra vez (o con `insertOrIgnore` forzado) no agrega filas ni falla. Sin el torneo `duelo-dupla-2v2` omite su aviso sin error. No cambia ninguna fila de otras tablas. El evento del 20/11/2026 aparece en "Ya pasaron".
36. Las restricciones rechazan: un `evento` sin `fecha_evento`, un `aviso` sin `torneo_id`, una `noticia` con `torneo_id`, un `tipo` desconocido y dos filas con la misma `clave_envio`.

**Zona horaria**
37. Un evento cargado como `20/02/2027 22:30` (hora de Argentina) se guarda como `2027-02-21T01:30:00Z` y se muestra como `20/02/2027 22:30 (hora de Argentina)`, en el día que se escribió y no en el siguiente. Una noticia creada a las 22:30 (hora de Argentina) muestra esa misma fecha de Argentina en `/noticias`.

## 15. Archivos previstos por agente (sin superposición; propuesta)

| Agente | Crea o modifica |
|---|---|
| `base-de-datos` | `database/migrations/2026_12_14_000000_crear_publicaciones.php` (estructura y datos de 12), `app/Models/Publicacion.php`, `database/factories/PublicacionFactory.php`. **Solo lee** `Torneo.php` (no cambia `fillable`) |
| `backend` | `app/Http/Controllers/Admin/PublicacionesAdminController.php`, `app/Http/Controllers/PublicacionesController.php` (`/noticias` y `/calendario`), servicio `app/Publicaciones/ServicioPublicaciones.php` (reglas y topes), `app/Http/Controllers/TorneosController.php` (solo para pasar los avisos a la ficha), `routes/web.php` (rutas 4.1 y 4.2), la lista permitida del evento `admin.publicacion` en el código de logs, `docs/openapi.yaml` solo si la ficha lo pide (enlace a este contrato) |
| `frontend` | `resources/views/noticias.blade.php`, `resources/views/calendario.blade.php`, `resources/views/admin/publicaciones/*.blade.php`, `resources/views/torneos/mostrar.blade.php` (sección de avisos), `resources/views/layouts/base.blade.php` (enlaces del menú), estilos y JS mínimos si hacen falta (contador de caracteres) |
| `qa` | Pruebas nuevas de la sección 14; no toca código de la aplicación |

Dependencia: `base-de-datos` primero (el modelo y los nombres de columna), después `backend` y `frontend` en paralelo sobre archivos distintos. `backend` entrega a `frontend` las variables de cada vista: `noticias`, `proximos`, `pasados`, `avisos`, `publicaciones` y `publicacion`.

## 16. Qué revisar si se aprueba o cambia

`estado-y-logs.md` (evento `admin.publicacion` y mapa de rutas públicas nuevas), `panel-administrador.md` (nada cambia; solo se comparten convenciones), `docs/openapi.yaml` (enlace), la lista de requisitos del informe (`RF-23`, `RF-24`, `RF-26` implementados).

## 17. Decisiones tomadas

Aprobadas por la persona responsable el 14 de diciembre de 2026.

1. **Avisos de un torneo cancelado:** se siguen mostrando (opción a). Sirven para explicar fechas de devolución o próximos pasos sin exponer el motivo privado de la cancelación (`RN-PA-06`).
2. **Vínculo a torneo:** solo los avisos tienen torneo; noticias y eventos no (opción a). Con la otra opción habría que decidir su visibilidad según el estado del torneo y sumar casos de prueba.
3. **Topes:** se aceptan los valores propuestos (200 publicaciones en total, 60 POST por hora por cuenta, 20 noticias, 10 avisos y 100 eventos próximos mostrados, 20 pasados). Ninguno está medido.
4. **Edición simultánea:** se detecta (`publicacion_desactualizada`); no gana la última escritura. Evita pisar un texto sin aviso. Si falta tiempo, el recorte previsto es el de abajo (punto 2 de la lista).
5. **Zona horaria:** `America/Argentina/Buenos_Aires` (UTC-3) para las horas que escribe, muestra y compara esta función, según lo descripto en la sección 7. La base guarda `timestamptz`; `config/app.php` sigue en UTC y no cambia. Los logs y los topes siguen en UTC.

**Qué recortar si no entra en el día (en este orden):** (1) el tope de 200 y su bloqueo de asesoramiento (queda solo el límite por hora); (2) `version` y `publicacion_desactualizada` (gana la última); (3) la ruta de mostrar, R-PU-10; (4) las fechas de torneos en el calendario (quedan solo los eventos). **No recortar:** el escape del texto, el filtro de datos personales, los permisos y el CSRF, la ocultación efectiva en todas las páginas públicas ni los logs sin texto.
