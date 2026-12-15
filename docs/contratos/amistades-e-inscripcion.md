# Contrato: amistades e inscripción de equipos con cupo

Estado: **propuesta, pendiente de aprobación de la persona responsable** (7 de diciembre de 2026). Las preguntas Q1 a Q10 fueron resueltas por la persona responsable el 7 de diciembre (D-095, D-096 y D-097; sección 13). Lo marcado `[RESPONSABLE]` en esa sección es lo que sigue pendiente.

**Nota de cambio, 7 de diciembre de 2026 (D-095, decisión de la persona responsable; propuesta, pendiente de aprobación de la persona responsable):** el apodo es único (`sesion.md`, sección 4) y la solicitud de amistad se envía **por apodo**, no por código de amigo. Se quitan el código (columna `users.codigo_amigo`, su generación, `RN-AI-02`, la ruta del código en `/amigos`, los errores `codigo_*`) y se agrega la búsqueda por apodo exacto. Q1 queda resuelta. Cambian: 1.1, 1.2, 3 (R-AI-01 y R-AI-02), 4.1 (RN-AI-01, 02 y 10), 5.1, 5.3 (aclaración de `nombre_clave`), 8.1, 8.3, 9, 12.1, 12.2, 13, 13.1, 14 (criterios 2 a 6, 19, 24, 59, 61, 62, 65 y nuevos 67 a 69), 15 y 16. **Hay que revisar** `base-de-datos` (no crear `codigo_amigo`; si ya existe una migración con la columna, hay que quitarla con otra migración nueva), `backend` (búsqueda por `lower(apodo)`), `frontend` (formulario con apodo, mensajes), `qa` (criterios) y `estado-y-logs.md`. Depende de la migración del índice único sobre `lower(apodo)` de `sesion.md`.

**Nota de cambio, 7 de diciembre de 2026 (D-096, decisión de la persona responsable; propuesta, pendiente de aprobación de la persona responsable):** se mantiene el apodo único (D-095) y **vuelve el código de amigo** de 8 caracteres como alternativa para enviar la solicitud, porque con tildes y caracteres especiales el apodo puede ser engorroso de escribir. Se recuperan la columna `users.codigo_amigo`, `RN-AI-02`, la pantalla del propio código y los errores `codigo_*`. Cambian: 1.1, 3 (R-AI-01 y 02), 4.1 (RN-AI-01, 02 y 10), 5.1, 8.1, 8.3, 9, 12, 13 (Q1), 13.1, 14 (criterios 2, 19, 61 y 62 retocados; nuevos 70 a 79), 15 y 16. **Hay que revisar** `base-de-datos` (columna y restricción, migración nueva), `backend` (generación al primer uso y búsqueda por apodo o código), `frontend` (formulario con dos campos y código propio), `qa` y `sesion.md` (tabla de usuarios).

**Nota de cambio, 7 de diciembre de 2026 (D-097, decisión de la persona responsable; propuesta, pendiente de aprobación de la persona responsable):** la persona responsable respondió Q2 a Q8. Cambian: nueva sección 4.3 (bloqueos y salida del equipo, `RN-AI-24` a `RN-AI-30`) y modificadas `RN-AI-05`, `RN-AI-07`, `RN-AI-09` y `RN-AI-23`; 1.1, 1.2, 3 (rutas nuevas R-AI-12 a R-AI-15), 5.5 y la tabla nueva 5.6 (`bloqueos`), 6.2, 7, 8.1, 8.2, 9, 10, 11, 12, 13 (Q2 a Q8 resueltas), 14 (criterios 12 y 65 retocados; nuevos 80 a 111), 15 y 16, y una tabla final de cambios (sección 17). **Hay que revisar** `base-de-datos` (tabla `bloqueos`, cuarto torneo y su reglamento), `backend` (reintento tras 1 hora, bloqueos, salida del equipo), `frontend` (listas de bloqueados, botones y mensajes), `qa` y `estado-y-logs.md` (rutas y eventos nuevos).

**Nota de cambio, 7 de diciembre de 2026 (tope de solicitudes pendientes recibidas, RN-AI-31; hallazgo del red-team):** Agregado el 7/12 por hallazgo del red-team; aprobado por la persona responsable. Hasta ahora no había tope de solicitudes pendientes recibidas por persona, y varias cuentas podían llenar la bandeja de alguien. Cambian: RN-AI-08, RN-AI-31 (nueva), 6.2 (Enviar), 7.2, 8.1 (orden del envío y tabla de errores), 10 (Abuso), 13 (Q7 y puntos resueltos) y 14 (criterios 115 a 118). **Hay que revisar** `backend` (orden de validaciones y recuento dentro de la transacción), `frontend` (mensaje y `data-error` en el formulario de envío) y `qa` (criterios 115 a 118).

**Nota de cambio, 8 de diciembre de 2026 (cupo completo en la ficha y en la inscripción; pedido por la persona responsable el 8/12 como "cambio aprobado"; el contrato completo sigue como propuesta hasta su aprobación):** con plazo abierto y cupo lleno (N ≥ M, solo en torneos con `cupo_equipos`), la ficha pública muestra "Cupo completo" en lugar de "Inscripciones abiertas hasta ...", no aparece "Inscribirme" para quien no está inscripto y `GET /torneos/{slug}/inscripcion` se titula "Cupo completo". Si se libera un lugar por baja, vuelve a "Inscripciones abiertas hasta ...". Cambian: 8.2 (vista `cupo_completo` y títulos), 8.3 (Estado y Botón), criterios 119 a 125 y Q12 (sección 13). Sin cambio en `POST /torneos/{slug}/inscripcion`, que sigue respondiendo 409 `cupo_completo`. **Hay que revisar** `backend` (estado calculado con el conteo de inscripciones activas), `frontend` (ficha, botones y título) y `qa` (criterios 119 a 125).

**Nota de cambio, 8 de diciembre de 2026 (mejoras de interfaz; pedidas por la persona responsable el 8/12 como "aprobadas"; el contrato completo sigue como propuesta hasta su aprobación):** cuatro cambios solo de pantalla: (1) íconos con explicación para "mostrar contraseña", "eliminar amigo" y "bloquear amigo"; (2) cartel de confirmación antes de eliminar o bloquear a un amigo; (3) lista de amigos en un desplegable en `/amigos`; (4) apodo y "Cerrar sesión" (o "Ingresar") arriba a la derecha. **No cambian rutas, permisos, respuestas ni mensajes del servidor.** Agrega la sección 18 (reglas `RI-01` a `RI-30` y dudas `D8-1` a `D8-8`) y los criterios 126 a 162 (los 158 a 162 recogen las respuestas de la persona responsable del 8/12: el "Bloquear" de solicitudes recibidas y el botón de enviar solicitud también pasan a ícono, la confirmación es un panel deslizable con X "Cancelar", y el bloque de sesión no va en `/estado`, `/reglas-de-uso` ni páginas de error). **Hay que revisar** `frontend` (vistas `amistades/index`, `sesion/*`, `inicio`, `layouts/base`, `mostrar-contrasena.js`, estilos), `qa` (criterios 126 a 162; los criterios 3, 9, 19 y 29 siguen valiendo porque la lista sigue en el HTML) y `sesion.md` (nota breve en la sección 1). Las dudas `D8-*` no están resueltas.

Proyecto: Portal de Torneos — demo académica. Todos los datos de este documento son ficticios (correos `@ejemplo.test`, apodos y códigos inventados).

Origen del alcance: `D-090` (primera de las cuatro funciones). El diseño de la Entrega 1 (`RF-09`, `RF-11`, `RF-15`, `RN-03`, `RN-04`, `RN-06`, `RN-09`, `RN-10`, `RN-13`, `RN-17`, `RN-18`, `CU-04`, `CU-06`, `FL-02`) es solo referencia: si algo difiere, vale este documento una vez aprobado. Los IDs `RN-AI-nn` y `CA-AI-nn` son **locales de este contrato** y no son los `RN` del diseño de la Entrega 1.

Las páginas con y sin sesión, el formato de los logs, el esquema https y las páginas de error están en `estado-y-logs.md`. El registro, el ingreso, los topes atómicos y la tabla `users` están en `sesion.md`. Los torneos y reglamentos, en `reglamentos-y-asistente.md`. Este documento no los repite.

## 1. Alcance

### 1.1 Entra (unas 2,5 jornadas de 4 h, más la prueba)

1. **Amistades:** enviar una solicitud escribiendo el apodo exacto de la otra persona **o** su código de amigo (D-096), aceptar, rechazar, cancelar una solicitud enviada, eliminar a un amigo, **bloquear y desbloquear** a una persona (D-097), y ver las listas.
2. **Inscripción de un equipo a un torneo con cupo:** el capitán nombra al equipo, elige amigos, suma un suplente si el torneo lo admite y acepta el reglamento vigente. Controla cierre de inscripción, cupo máximo, tamaño del equipo, nombre repetido y doble inscripción.
3. **Baja** de la inscripción por el capitán y **salida de un integrante** que no es capitán, cuando el equipo sigue completo (D-097).
4. **Ver** mi inscripción y mis inscripciones; en la ficha pública del torneo, cupo ocupado y equipos inscriptos.
5. Columnas nuevas de torneos (cupo, tamaño del equipo, suplente, cierre) y su carga para los torneos de ejemplo.

### 1.2 No entra (queda explícito)

| No entra | Por qué / qué pasa en su lugar |
|---|---|
| Pagos, cuota, estados "pendiente de pago", "vencida" y devoluciones (`RN-07`, `RN-08`, `RN-12`) | Pago simulado es un extra posterior (`D-090`). Toda inscripción queda **activa** apenas se crea |
| Traspaso de capitanía, reemplazo de integrantes, baja o descalificación automática por equipo incompleto (`RF-12`, `RF-13`, `RF-42`, `RN-25`); el ascenso del suplente solo ocurre al salir un titular (`RN-AI-27`) | El equipo no se completa ni se reemplaza después de creado. Hay dos salidas: la baja del capitán y la salida de un integrante (D-097 y cambio del 7/12, `RN-AI-27`). No hay descalificación automática, salvo la baja del equipo cuando sale un titular sin suplente (cambio del 7/12, `RN-AI-27`) |
| Historial de cambios de estado de la inscripción (`ENT-HistorialInscripcion`) | Solo se conserva la inscripción dada de baja, con su fecha (5.3). El historial del perfil es la segunda función |
| Avisos a los integrantes, correos o notificaciones (`RF-12`) | No se envía nada. El integrante ve su inscripción en `/mis-inscripciones` |
| Cambio de nickname de la inscripción (`RF-14`, `RN-11`) | No hay nickname por inscripción: se usa el apodo de la cuenta |
| Panel del administrador, cancelar torneo, descalificar, ver datos de inscriptos (`RF-16`, `RF-17`, `RF-30`) | **Cambiado el 11/12 por `panel-administrador.md`:** el panel existe y tiene su propio contrato. En **las rutas de este contrato** el administrador sigue sin permisos distintos a los de un jugador (no da de baja equipos ajenos; 404). El panel puede cancelar torneos (las inscripciones no se tocan) y descalificar equipos (estado `descalificada`, con motivo); el administrador ve solo apodos, nunca correos (D-118) |
| Aceptación del integrante antes de ser inscripto | El capitán inscribe a amigos suyos (`RN-03`); el integrante no confirma. Si no quiere estar, puede salir con `RN-AI-27` o bloquear al capitán (Q5, resuelta por D-097) |
| Denuncia, búsqueda parcial o listado de personas por apodo, sugerencias de amigos, chat | No se piden. Solo se envía una solicitud escribiendo el apodo **completo** (D-095) |
| Challonge, correos, tareas programadas | Fuera de `D-090` |
| Equipos permanentes o reutilizables | Un equipo existe solo dentro de su inscripción (`RN-17`) |
| Borrado de cuenta | Función aparte (`D-090`, extra). Las claves foráneas de este contrato lo tendrán en cuenta (sección 5) |

## 2. Quién llama a quién

| Quién | A quién | Para qué |
|---|---|---|
| Persona con sesión (navegador) | Rutas de la sección 3 | Gestionar amistades, inscribirse, dar de baja |
| Persona sin sesión | `GET /torneos/{slug}` (ya existente) | Ver cupo y equipos inscriptos (solo lectura) |
| Las rutas de este contrato | PostgreSQL | Única dependencia. **No llaman a la IA ni a servicios externos.** El asistente sigue sin decidir cupos ni inscripciones |

## 3. Rutas

Son **páginas y formularios Blade, no una API JSON**: por eso no están en `docs/openapi.yaml`. Todos los POST llevan `_token` (CSRF). Todas las rutas de esta tabla exigen sesión, salvo el agregado a `GET /torneos/{slug}`. Sin sesión: `GET` responde 302 a `/ingreso`; `POST` pasa primero por CSRF (419) y después responde 302 a `/ingreso`.

| ID | Método | Ruta | Para qué | Quién puede |
|---|---|---|---|---|
| R-AI-01 | GET | `/amigos` | Mi código de amigo, mis amigos, solicitudes recibidas y enviadas, **mis bloqueados con el botón "Desbloquear"** (D-097), formulario para enviar por apodo o por código | Cualquier cuenta con sesión; ve **solo lo propio** |
| R-AI-02 | POST | `/amigos/solicitudes` | Enviar solicitud con `apodo` **o** `codigo` (uno solo) | Cuenta con sesión |
| R-AI-03 | POST | `/amigos/solicitudes/{amistad}/aceptar` | Aceptar | Solo el **destinatario** |
| R-AI-04 | POST | `/amigos/solicitudes/{amistad}/rechazar` | Rechazar | Solo el **destinatario** |
| R-AI-05 | POST | `/amigos/solicitudes/{amistad}/cancelar` | Cancelar una solicitud pendiente enviada | Solo el **solicitante** |
| R-AI-06 | POST | `/amigos/{amistad}/eliminar` | Eliminar una amistad aceptada | Cualquiera de las **dos** personas |
| R-AI-07 | GET | `/torneos/{slug}/inscripcion` | Formulario de inscripción, o mi inscripción si ya la tengo, o el motivo por el que no se puede | Cuenta con sesión; ve **solo la propia** |
| R-AI-08 | POST | `/torneos/{slug}/inscripcion` | Crear la inscripción | Cuenta con sesión (será el capitán) |
| R-AI-09 | GET | `/mis-inscripciones` | Mis inscripciones activas y dadas de baja (como capitán o integrante) | Cuenta con sesión; solo las propias |
| R-AI-10 | POST | `/inscripciones/{inscripcion}/baja` | Dar de baja el equipo | Solo el **capitán** |
| R-AI-11 | GET | `/torneos/{slug}` *(ya existe, `reglamentos-y-asistente.md` 2.3; se **agrega** un bloque)* | Estado de inscripción, cupo y equipos inscriptos | Cualquiera (sin sesión también) |
| R-AI-12 | POST | `/amigos/solicitudes/{amistad}/bloquear` | (D-097) Bloquear a quien me envió una solicitud pendiente | Solo el **destinatario** |
| R-AI-13 | POST | `/amigos/{amistad}/bloquear` | (D-097) Bloquear a un amigo (amistad aceptada) | Cualquiera de las **dos** personas |
| R-AI-14 | POST | `/amigos/bloqueos/{bloqueo}/desbloquear` | (D-097) Desbloquear | Solo quien **bloqueó** |
| R-AI-15 | POST | `/inscripciones/{inscripcion}/salir` | (D-097) Salir de un equipo | Solo un **integrante que no es capitán** |

`{amistad}`, `{bloqueo}` e `{inscripcion}` son el número de fila de la base (entero positivo). Si no es un entero positivo: 404. **Nunca se confía en el número**: siempre se verifica que la persona de la sesión participe (sección 9).

El `administrador` usa estas rutas como un jugador: no puede aceptar, cancelar ni dar de baja por otros.

## 4. Reglas de negocio

### 4.1 Amistades

| ID | Regla |
|---|---|
| RN-AI-01 | **Se identifica a la persona por su apodo exacto (D-095) o por su código de amigo (D-096)**; con el apodo, comparado **sin distinguir mayúsculas** (`lower(apodo) = lower(:apodo)`, resuelto en la base). El apodo es único entre cuentas (`sesion.md`, sección 4), así que la búsqueda devuelve a lo sumo una cuenta. Solo coincide el apodo **completo**: no hay coincidencias parciales. Los espacios internos repetidos se reducen a uno y las tildes cuentan (Q9 y Q10, resueltas) |
| RN-AI-02 | **Código de amigo (D-096, vuelve a regir; D-095 lo había quitado).** 8 caracteres del alfabeto `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` (sin `0`, `O`, `1`, `I`, que se confunden). Es único. Se genera **al primer uso** de `/amigos` o de `POST /amigos/solicitudes` (no se toca el registro), con un generador aleatorio seguro; si la base rechaza el código por repetido (`23505`), se genera otro, hasta 5 intentos, y si no se logra, 503 con el mensaje de base no disponible. Cada persona lo ve **solo en su propia página `/amigos`**, y nadie más. No se puede cambiar. Con código se identifica a la persona sin escribir su apodo; el resultado no revela nada más que el apodo (RN-AI-10) |
| RN-AI-03 | Entre dos cuentas hay **a lo sumo una fila** de amistad, sin importar quién la envió (índice único sobre el par ordenado). No hay duplicados |
| RN-AI-04 | No se puede enviar una solicitud a uno mismo |
| RN-AI-05 | Estados: `pendiente`, `aceptada`, `rechazada`. Transiciones válidas: `pendiente`→`aceptada` (destinatario), `pendiente`→`rechazada` (destinatario), `pendiente`→(fila borrada) cancelar (solicitante), `aceptada`→(fila borrada) eliminar (cualquiera de los dos), `rechazada`→`pendiente` en dos casos (D-097, Q3): (a) **quien había rechazado** envía una solicitud a la otra persona, **en cualquier momento** (la fila se reutiliza con los roles invertidos); (b) **el solicitante original** reintenta cuando pasó **1 hora o más** desde `respondida_en` (la fila vuelve a `pendiente` en el mismo sentido, con `respondida_en` nulo y `creada_en` en el momento actual). La hora se mide con el reloj UTC del servidor. Además, bloquear (RN-AI-24) borra la fila en cualquier estado |
| RN-AI-06 | Si A envía a B y B ya había enviado una pendiente a A, **no se acepta sola**: se responde 409 `solicitud_recibida` y B la acepta desde su lista |
| RN-AI-07 | Si A envía a B y la solicitud de A a B ya está pendiente, **o fue rechazada por B hace menos de 1 hora**, la respuesta es el mismo éxito "Solicitud enviada." y **no cambia nada** (no se revela el rechazo). Si fue rechazada hace **1 hora o más**, el reintento la vuelve `pendiente` (RN-AI-05b), con la misma respuesta "Solicitud enviada." y sujeta a los topes de RN-AI-08. B puede rechazar otra vez y el ciclo se repite; lo frena el límite de 10 envíos por hora de A. Si B bloqueó a A, ver RN-AI-26 |
| RN-AI-08 | Topes: **50 amigos** por cuenta, **20 solicitudes enviadas pendientes** por cuenta y **50 solicitudes pendientes recibidas** por destinatario (RN-AI-31). El tope de amigos se verifica al enviar (la cuenta que envía) y al aceptar (las dos). Pasarse por una condición de carrera no es aceptable: se verifica dentro de la transacción con bloqueo (6.1) |
| RN-AI-31 | **Tope de solicitudes pendientes recibidas (agregado el 7/12 por hallazgo del red-team; aprobado por la persona responsable).** Una persona no puede tener más de **50** solicitudes `pendiente` recibidas (las filas con `destinatario_id` = esa persona y `estado = 'pendiente'`). Si el destinatario ya tiene 50, un envío que crearía o reactivaría una pendiente hacia él responde 409 `tope_recibidas_otra_persona` ("Esa persona tiene demasiadas solicitudes pendientes. Probá más tarde.") y no crea ni modifica nada. El recuento se hace **después** de bloquear las dos filas de `users` (6.2), en la misma transacción, así dos envíos simultáneos a la misma persona no superan 50. Las solicitudes aceptadas, rechazadas, canceladas o eliminadas dejan de contar. El chequeo va **después** de los topes propios de quien envía y **después** de la verificación de bloqueos (RN-AI-26): quien fue bloqueado por el destinatario sigue recibiendo el éxito aparente (302 "Solicitud enviada.") aunque haya 50, para que la respuesta no revele el bloqueo. Al log `amistad.enviar` le corresponde `resultado: rechazado` y `motivo: tope_recibidas_otra_persona`; el evento lleva solo el número de quien envía, nunca el de quien recibe |
| RN-AI-09 | Eliminar, cancelar o bloquear (RN-AI-24) **borra la fila**: las dos personas pueden volver a enviarse una solicitud. Eliminar a un amigo **no** lo saca de equipos ya inscriptos (el vínculo se exige solo al inscribir) |
| RN-AI-10 | Una persona solo ve de la otra su **apodo**. Nunca correo, código de amigo ajeno, número de usuario, fecha ni rol. Escribir un apodo o un código no es una búsqueda abierta: no hay listado ni coincidencia parcial, y el resultado solo dice si la solicitud se envió o no |

### 4.2 Equipo e inscripción

| ID | Regla |
|---|---|
| RN-AI-11 | Cada torneo define: `titulares_por_equipo` (1 a 10; **incluye al capitán**), `permite_suplente` (sí/no), `cupo_equipos` (1 a 256, o vacío = sin cupo) y `cierre_inscripcion` (momento guardado en `timestamptz`, escrito y mostrado en hora de Argentina, o vacío = inscripciones no habilitadas) |
| RN-AI-12 | Con `titulares_por_equipo` = 1 el torneo es **individual**: el equipo es solo el capitán, no se piden amigos ni nombre de equipo y no hay suplente |
| RN-AI-13 | Con más de 1, el capitán elige **exactamente** `titulares_por_equipo − 1` amigos (el capitán es el primer titular). Ni más ni menos |
| RN-AI-14 | Suplente: opcional, **máximo uno**, solo si `permite_suplente`; tiene cuenta y es amigo del capitán (`RN-06`, `RN-03` del diseño) |
| RN-AI-15 | Todos los integrantes y el suplente deben ser **amigos con solicitud aceptada** del capitán al momento de inscribir (`RN-03`). Se comprueba en el servidor, dentro de la transacción |
| RN-AI-16 | Una cuenta no puede estar en dos inscripciones **activas** del mismo torneo, sea como capitán, titular o suplente (`RN-04`) |
| RN-AI-17 | El nombre del equipo no se repite entre inscripciones **activas** del mismo torneo, sin distinguir mayúsculas (`RN-18`). Se compara el nombre normalizado (recortado, espacios internos reducidos a uno, minúsculas Unicode) |
| RN-AI-18 | Las inscripciones se aceptan solo si `cierre_inscripcion` no está vacío y el momento actual es **anterior** al cierre. En el instante exacto del cierre ya está cerrado |
| RN-AI-19 | Cupo: la cantidad de inscripciones **activas** del torneo debe ser menor que `cupo_equipos` para crear otra. Las dadas de baja no cuentan (liberan el lugar) |
| RN-AI-20 | El capitán acepta el reglamento **vigente** del torneo por todo el equipo (`RN-13`). Se guarda la versión aceptada y el momento. Si la versión enviada ya no es la vigente al confirmar, se rechaza |
| RN-AI-21 | Al crearse, la inscripción queda **activa**. No hay estados intermedios (sin pago). *Desde el 11/12:* el administrador puede pasarla a `descalificada` (`panel-administrador.md`, RN-PA-07); esa inscripción no se da de baja ni se sale de ella |
| RN-AI-21b | *Desde el 11/12, estados del torneo (`panel-administrador.md`, 11.2; no se repiten acá):* `borrador` (no existe para el público: 404, sin inscripción), `activo` (reglas de esta sección) y `cancelado` (409 `torneo_cancelado` al inscribir, dar de baja o salir). El cupo (RN-AI-19) cuenta **lugares ocupados**: `activa` más `descalificada` que no liberó el cupo |
| RN-AI-22 | La baja la hace solo el capitán, mientras el torneo no haya comenzado (antes de `fecha_inicio` 00:00 de Argentina), con confirmación explícita. La inscripción queda `baja`, se borran sus integrantes (la cuenta puede volver a inscribirse si hay cierre abierto y cupo) y se libera el cupo |
| RN-AI-23 | Un equipo no se edita. Para cambiar algo hay que dar de baja e inscribir de nuevo (mientras haya inscripciones abiertas y cupo). **Única excepción (D-097):** la salida de un integrante permitida por RN-AI-27, que no suma ni reemplaza a nadie (y, si sale un titular sin suplente, da de baja la inscripción: RN-AI-27, c; cambio del 7/12) |

### 4.3 Bloqueos y salida del equipo (D-097)

| ID | Regla |
|---|---|
| RN-AI-24 | **Bloquear.** Una persona (la que bloquea) puede bloquear a otra (la bloqueada) de dos maneras: desde una solicitud **pendiente recibida** (R-AI-12, solo el destinatario) o desde la lista de **amigos** (R-AI-13, cualquiera de los dos). No hay bloqueo de una persona que no tenga ninguna de esas dos relaciones con quien bloquea. Un bloqueo es **de una dirección**: lo ve y lo gestiona solo quien bloquea |
| RN-AI-25 | **Efectos de bloquear**, todos dentro de una sola transacción: (1) se guarda el bloqueo; (2) se **borra** la fila de amistad entre las dos personas en cualquier estado y sentido: si eran amigos deja de haber amistad, y las solicitudes pendientes entre ambas (en un sentido o en otro) y las rechazadas desaparecen; (3) las **inscripciones existentes no se tocan**: si los dos están en el mismo equipo, siguen en él; (4) no se avisa a la persona bloqueada. Bloquear a quien ya está bloqueado es éxito sin cambios |
| RN-AI-26 | **Qué no puede hacer la persona bloqueada, sin enterarse.** (a) Enviar una solicitud a quien la bloqueó: recibe **la misma respuesta de éxito que cualquier envío**, 302 "Solicitud enviada." (la misma de RN-AI-07 para el caso rechazado), y **no se crea nada** (no hay fila ni aviso). No se usa ningún mensaje ni código distinto, ni diferencia de tiempo apreciable, para que no pueda distinguir el bloqueo de una solicitud rechazada hace poco o de una pendiente. Límite residual aceptado por la persona responsable (D-097, ver sección 10): como la solicitud no se crea, nunca aparece en "Enviadas" de la bloqueada; una persona atenta podría notarlo. (b) Ser sumada a un equipo por quien la bloqueó: la bloqueada ya no es amiga, y además el paso 12 de 8.2 rechaza con `no_es_amigo` si hay un bloqueo en cualquier sentido. (c) Quien bloqueó **no puede** enviar solicitudes a la persona bloqueada mientras dure el bloqueo: recibe 409 `bloqueaste_a_esa_persona` ("Bloqueaste a esa persona. Desbloqueala para enviarle una solicitud."), un mensaje que solo ve quien bloqueó |
| RN-AI-27 | **Salir del equipo.** *Cambio del 7/12 por hallazgo del red-team; aprobado por la persona responsable.* Un integrante con rol `titular` o `suplente` de una inscripción **activa** puede salir, con confirmación (`confirmar=1`), en **cualquier formato** (individual, 2 contra 2, 3 contra 3, etc.), siempre que el torneo no haya comenzado (antes de `fecha_inicio` 00:00 de Argentina, como la baja). El capitán nunca sale: da de baja. Según quién salga y si hay suplente: (a) sale el **suplente**: se borra su fila; el equipo sigue `activa`; (b) sale un **titular y hay suplente**: se borra su fila y **el suplente pasa automáticamente a titular en la misma transacción** (D-097, Q11); el equipo sigue `activa` (RN-AI-28); (c) sale un **titular y no hay suplente**: en la misma transacción la inscripción del equipo pasa a `baja` (con `baja_en`; libera el cupo y el índice único por torneo) y se borran **todas** las filas de `integrantes` del equipo, igual que en la baja del capitán (RN-AI-22). Solo el capitán ve el equipo en `baja` en `GET /mis-inscripciones` (antes del 302 con baja, el capitán sigue viendo su inscripción, ahora en estado `baja`); los demás integrantes ya no lo ven y pueden inscribirse en otro equipo de ese torneo. En individual no hay integrantes distintos del capitán, así que la regla no tiene efecto (supuesto). |
| RN-AI-28 | **Qué cambia al salir:** se borra la fila de `integrantes` de esa persona; **si salió un titular, en la misma transacción la fila del suplente cambia de `suplente` a `titular`** (el equipo queda sin suplente y no se puede sumar otro). Si salió un titular y hubo suplente, la inscripción sigue `activa`, el cupo no cambia, el nombre del equipo sigue ocupado y no se suma ni reemplaza a nadie. Si salió un titular y no había suplente, la inscripción pasa a `baja` y el cupo se libera (RN-AI-27, c; cambio del 7/12). La persona que salió queda libre para inscribirse en otro equipo del mismo torneo si hay cierre abierto y cupo (RN-AI-16). No se avisa al capitán (no hay avisos, 1.2); verá el cambio en la lista del equipo |
| RN-AI-29 | **Desbloquear** borra el bloqueo. No restaura la amistad ni las solicitudes borradas. Desde ese momento la persona desbloqueada puede volver a enviar una solicitud con normalidad. Solo quien bloqueó puede desbloquear |
| RN-AI-30 | **Tope aceptado por la persona responsable el 7/12 (D-097):** **100 bloqueados** por cuenta (provisorio, sin medición real). Al intentar el 101: 409 `tope_bloqueos`. Se verifica dentro de la transacción de bloqueo |

## 5. Datos

Migraciones nuevas de `base-de-datos`. **Nunca borran ni recrean**: solo agregan. Las claves foráneas a `users` usan `restrictOnDelete` en inscripciones e integrantes y `cascadeOnDelete` en amistades; el borrado de cuenta (extra) deberá resolverlo.

### 5.1 Cambios en tablas existentes

Esta función depende del índice único sobre `lower(apodo)` que agrega la migración nueva descrita en `sesion.md`, sección 4 (D-095).

| Tabla | Columna | Tipo y reglas |
|---|---|---|
| `users` | `codigo_amigo` (D-096) | `varchar(8)`, **nulo permitido**, único (los nulos no chocan), `CHECK (codigo_amigo ~ '^[A-HJ-NP-Z2-9]{8}$')`. Se completa al primer uso (RN-AI-02). Migración **nueva** que solo agrega |
| `torneos` | `titulares_por_equipo` | `smallint` no nulo, por defecto 1, `CHECK` entre 1 y 10 |
| `torneos` | `permite_suplente` | `boolean` no nulo, por defecto `false`. `CHECK (NOT permite_suplente OR titulares_por_equipo > 1)` |
| `torneos` | `cupo_equipos` | `smallint` nulo, `CHECK (cupo_equipos BETWEEN 1 AND 256)` |
| `torneos` | `cierre_inscripcion` | `timestamptz` nulo |

Los valores de los torneos de ejemplo se cargan con una migración de datos que **solo completa donde la columna está en su valor por defecto o nula** y nunca toca reglamentos ni artículos. Los valores están en la sección 11 (Q2, resuelta por D-097). Esto **modifica** la regla de `reglamentos-y-asistente.md` 2.2 ("nunca actualiza"), que valía para la migración de carga original: hay que revisar ese texto.

### 5.2 `amistades`

| Columna | Tipo y reglas |
|---|---|
| `id` | bigint, clave primaria |
| `solicitante_id`, `destinatario_id` | bigint no nulos, claves foráneas a `users`. `CHECK (solicitante_id <> destinatario_id)` |
| `estado` | `varchar(10)`, `CHECK IN ('pendiente','aceptada','rechazada')` |
| `creada_en` | `timestamptz` no nulo, por defecto ahora |
| `respondida_en` | `timestamptz` nulo. `CHECK ((estado = 'pendiente') = (respondida_en IS NULL))` |

Índices: **único** sobre `(LEAST(solicitante_id, destinatario_id), GREATEST(solicitante_id, destinatario_id))` (defensa real contra duplicados y contra cruces simultáneos); `(destinatario_id, estado)`; `(solicitante_id, estado)`.

### 5.3 `inscripciones`

| Columna | Tipo y reglas |
|---|---|
| `id` | bigint, clave primaria; además **único** `(id, torneo_id)` |
| `torneo_id` | bigint no nulo, clave foránea a `torneos` |
| `capitan_id` | bigint no nulo, clave foránea a `users` |
| `nombre_equipo` | `varchar(40)` nulo (nulo solo en torneos individuales); lo que ve el público |
| `nombre_clave` | `varchar(40)` nulo: el nombre normalizado (RN-AI-17), calculado por la aplicación. Nulo si `nombre_equipo` es nulo. `CHECK ((nombre_equipo IS NULL) = (nombre_clave IS NULL))` |
| `estado` | `varchar(10)`, `CHECK IN ('activa','baja')`, por defecto `activa`. **Cambiado el 11/12 por `panel-administrador.md`:** pasa a `CHECK IN ('activa','baja','descalificada')`; la descalificada **conserva** sus filas de `integrantes` (nadie del equipo puede volver a inscribirse), no puede darse de baja (`inscripcion_descalificada`) y deja libre el nombre. Columnas nuevas (nulas): `descalificada_en`, `descalificada_por`, `descalificada_motivo`, `descalificada_libera_cupo`. El lugar queda libre solo si el cierre no había vencido al descalificar; si no, sigue ocupado. El índice de cupo pasa a cubrir los lugares ocupados (`activa`, o `descalificada` sin liberar). **Revisar 4.2 y 6.1** (conteo de cupo), que este cambio no edita |
| `reglamento_id` | bigint no nulo. **Clave foránea compuesta** `(reglamento_id, torneo_id)` a `reglamentos(id, torneo_id)` (ya existe ese índice único): el reglamento aceptado es del mismo torneo |
| `reglamento_aceptado_en` | `timestamptz` no nulo |
| `clave_envio` | `uuid` no nulo (idempotencia, sección 7) |
| `creada_en` | `timestamptz` no nulo, por defecto ahora |
| `baja_en` | `timestamptz` nulo. `CHECK ((estado = 'baja') = (baja_en IS NOT NULL))` |

Índices: **único** `(capitan_id, clave_envio)`; **único parcial** `(torneo_id, nombre_clave) WHERE estado = 'activa' AND nombre_clave IS NOT NULL`; `(torneo_id) WHERE estado = 'activa'` (cupo); `(capitan_id)`.

**`nombre_clave` (RN-AI-17, RN-18 del diseño):** la aplicación lo guarda **siempre normalizado**: minúsculas Unicode, sin espacios en los extremos y con las secuencias de espacios internos reducidas a uno. El índice único parcial compara este valor, no `nombre_equipo` (que conserva lo que escribió el capitán, ya recortado y con espacios reducidos, 8.2). Dos nombres que solo difieren en mayúsculas o en espacios chocan.

### 5.4 `integrantes`

| Columna | Tipo y reglas |
|---|---|
| `id` | bigint, clave primaria |
| `inscripcion_id`, `torneo_id` | bigint no nulos. **Clave foránea compuesta** `(inscripcion_id, torneo_id)` a `inscripciones(id, torneo_id)` con borrado en cascada |
| `cuenta_id` | bigint no nulo, clave foránea a `users` |
| `rol` | `varchar(10)`, `CHECK IN ('capitan','titular','suplente')` |
| `creado_en` | `timestamptz` no nulo, por defecto ahora |

Índices: **único** `(torneo_id, cuenta_id)` (RN-AI-16, también con pedidos simultáneos); **único parcial** `(inscripcion_id) WHERE rol = 'capitan'`; **único parcial** `(inscripcion_id) WHERE rol = 'suplente'`; `(cuenta_id)`.

Solo existen filas de integrantes para inscripciones **activas**: la baja borra los integrantes (la fila de la inscripción se conserva) y la salida de un integrante (RN-AI-27, D-097) borra solo su fila, salvo que salga un titular sin suplente: en ese caso la inscripción pasa a `baja` y se borran todas sus filas, como en la baja del capitán (RN-AI-27, c). La cantidad exacta de titulares la verifica la aplicación dentro de la transacción.

### 5.5 Qué se borra y qué se conserva

| Hecho | Efecto |
|---|---|
| Cancelar o eliminar amistad | Se borra la fila |
| Rechazar | Se conserva la fila en `rechazada`, con `respondida_en` (Q3, D-097); desde ese momento corre 1 hora para el reintento del solicitante |
| Bloquear (D-097) | Se crea la fila de `bloqueos` y se **borra** la fila de amistad entre ambas personas, sea cual sea su estado. No se tocan inscripciones |
| Desbloquear (D-097) | Se borra la fila de `bloqueos`; no se restaura nada |
| Salir de un equipo (D-097) | Se borra la fila de `integrantes` de quien sale; la inscripción sigue activa |
| Baja de inscripción | La inscripción queda `baja` con `baja_en`; se borran sus integrantes. Se conserva: torneo, capitán, nombre, reglamento aceptado y fechas |
| Todo | La demo puede borrar datos en cualquier momento (`reglas-de-uso`, punto 4) |

### 5.6 `bloqueos` (D-097)

| Columna | Tipo y reglas |
|---|---|
| `id` | bigint, clave primaria |
| `bloqueador_id`, `bloqueado_id` | bigint no nulos, claves foráneas a `users` con borrado en cascada. `CHECK (bloqueador_id <> bloqueado_id)` |
| `creado_en` | `timestamptz` no nulo, por defecto ahora |

Índices: **único** `(bloqueador_id, bloqueado_id)` (un solo bloqueo por dirección, también con pedidos simultáneos); `(bloqueado_id)` (para revisar rápido si alguien me bloqueó). Cada dirección es independiente: A puede haber bloqueado a B y B a A. Migración **nueva** que solo agrega.

## 6. Concurrencia

Aislamiento por defecto de PostgreSQL (`READ COMMITTED`) **más** un bloqueo explícito de filas y restricciones únicas. No se usa `SERIALIZABLE`.

### 6.1 Cupo y reglas de equipo

Una inscripción es **una sola transacción** que:

1. Abre la transacción con `lock_timeout` de 3 s y `statement_timeout` de 5 s.
2. Toma `SELECT ... FROM torneos WHERE id = :torneo FOR UPDATE`. Esto **serializa todas las inscripciones y bajas de ese torneo** (y no bloquea a otros torneos). Es el primer bloqueo de la transacción, siempre, para evitar interbloqueos.
3. Con el torneo bloqueado verifica idempotencia, cierre, cupo (`COUNT` de activas), reglamento vigente, amigos, ocupados y nombre (orden en 8.2).
4. Inserta la inscripción y los integrantes.
5. **Cierra la transacción con `COMMIT`** antes de redirigir, registrar el log o armar la página. Dentro de la transacción no hay llamadas de red, ni a la IA, ni renderizado.

Si dos capitanes piden el último lugar a la vez, el segundo espera el bloqueo (unos milisegundos), ve el cupo lleno y recibe 409 `cupo_completo`. Las restricciones únicas (5.3 y 5.4) son la **segunda defensa**: si algo fallara en el bloqueo, la base igual rechaza el mismo nombre activo, la misma cuenta dos veces y el mismo `(capitan, clave_envio)`. Una violación de unicidad (código PostgreSQL `23505`) se traduce al error de negocio que corresponde según la restricción que saltó, nunca a un 500.

La **baja** toma el mismo bloqueo del torneo antes de cambiar el estado, de modo que el recuento de cupo es siempre coherente. *Desde el 11/12:* con el torneo bloqueado se comprueba también que no esté `cancelado` (409 `torneo_cancelado`), y el recuento de cupo es el de lugares ocupados (RN-AI-21b); el orden completo está en `panel-administrador.md`, 11.2 puntos 2 a 4.

La **salida de un integrante** (RN-AI-27, D-097) toma el **mismo bloqueo del torneo** (se obtiene el torneo de la inscripción, como en la baja) y recién entonces cuenta los titulares restantes. La transacción de salida incluye el ascenso del suplente (D-097), así que el borrado y el cambio de rol se confirman juntos. Dos salidas simultáneas (o una salida contra una baja) se ejecutan una detrás de otra: la segunda ve el equipo ya modificado y se evalúa con el recuento real (por ejemplo, con un solo suplente, si dos titulares salen a la vez, el primero sale y el suplente asciende; el segundo ya no tiene suplente, así que la inscripción pasa a `baja` y responde 302 con el aviso de baja, cambio del 7/12), de modo que **nunca queda un equipo activo con menos titulares que `titulares_por_equipo`**. Con el torneo bloqueado primero y las filas de `users` después (si hiciera falta), el orden de bloqueos es siempre el mismo.

### 6.2 Amistades

- **Enviar:** orden dentro de la transacción (los pasos se cortan en el primero que aplica):
  1. Se bloquean las filas de `users` de **las dos personas en orden de número ascendente** (así un envío no se cruza con un bloqueo simultáneo; D-097). Este bloqueo también cubre el recuento de pendientes recibidas del destinatario (RN-AI-31).
  2. Se lee la fila del par, si existe, y se aplican RN-AI-05 a RN-AI-07: ya son amigos (409 `ya_son_amigos`), solicitud recibida (409 `solicitud_recibida`), o pendiente o rechazada hace menos de 1 hora (302 sin cambios). Estos casos no pasan a los pasos siguientes.
  3. Topes propios de quien envía: 20 pendientes enviadas (`tope_solicitudes`) y 50 amigos (`tope_amigos`). Solo aplican si el envío crearía o reactivaría una pendiente.
  4. Bloqueos (RN-AI-26): si quien envía bloqueó al destinatario, 409 `bloqueaste_a_esa_persona`; si el destinatario bloqueó a quien envía, 302 "Solicitud enviada." sin cambios (no se crea nada y se corta acá).
  5. Tope de 50 pendientes recibidas del destinatario (RN-AI-31): 409 `tope_recibidas_otra_persona`.
  6. Se crea la pendiente (`INSERT ... ON CONFLICT DO NOTHING` sobre el índice único del par, o reactivación de la `rechazada` cuando corresponde) y se hace `COMMIT`. Recién después, log y respuesta.
  Así, A→B y B→A simultáneos dejan **una fila**: gana el primero y el otro recibe 409 `solicitud_recibida`.
- **Aceptar:** se bloquean las dos filas de `users` **en orden de número ascendente** (evita interbloqueos) para verificar el tope de 50 de ambos, y luego `UPDATE amistades SET estado='aceptada', respondida_en=now() WHERE id=:id AND destinatario_id=:yo AND estado='pendiente'`. Si afecta 0 filas, se relee para decidir la respuesta (7.2).
- Cancelar, rechazar y eliminar usan un `UPDATE`/`DELETE` condicionado por estado y por participante, sin leer antes.
- **Bloquear (D-097):** se bloquean las dos filas de `users` en orden ascendente; se cuenta el tope de 100 (RN-AI-30); `INSERT ... ON CONFLICT DO NOTHING` sobre `(bloqueador_id, bloqueado_id)`; `DELETE FROM amistades` del par; `COMMIT`. Dos bloqueos mutuos simultáneos (A→B y B→A) dejan las dos filas de `bloqueos` y ninguna de amistad. **Desbloquear:** `DELETE ... WHERE id=:id AND bloqueador_id=:yo`.

### 6.3 Tiempo de espera y reintentos

| Qué | Valor |
|---|---|
| Espera de bloqueo (`lock_timeout`) | 3 s. Si vence: **503**, `ocupado`, `Retry-After: 5`, mensaje "Hay mucha demanda en este momento. Probá de nuevo en unos segundos." No se reintenta en el servidor |
| Tiempo máximo de una sentencia | 5 s. Si vence: 503 con el mensaje de base no disponible de `estado-y-logs.md` |
| Reintento del servidor | **Hasta 2 reintentos** de **toda la transacción** ante `40001` (fallo de serialización) o `40P01` (interbloqueo), con pausa de 50 a 150 ms. No se reintenta nada más. Pasados los 2 reintentos: 503 `ocupado` |
| Cómo cuenta en los topes | Un pedido cuenta **una vez**, sin importar cuántos reintentos internos haya (los reintentos no vuelven a sumar) |
| Reintento de la persona | Es seguro: repetir con la misma `clave_envio` no duplica (sección 7) |

## 7. Idempotencia

### 7.1 Inscripción

El formulario (`GET /torneos/{slug}/inscripcion`) incluye `clave_envio`, un UUID v4 que genera el servidor **en cada carga del formulario**. En `POST`:

| Situación | Resultado |
|---|---|
| Ya existe una inscripción de este capitán con esa `clave_envio` (cualquiera sea su estado) | **Éxito sin cambios**: 302 a `/torneos/{slug}/inscripcion` con "Tu inscripción ya estaba registrada." No inserta, no cuenta cupo de nuevo. Se evalúa **antes** del cierre y del cupo, para que un doble clic sobre el último lugar no responda "cupo completo" a quien ya lo ocupó |
| El capitán ya está inscripto en ese torneo con **otra** `clave_envio` (formulario cargado dos veces) | 409 `capitan_ya_inscripto` |
| Dos pedidos simultáneos con la misma clave | El segundo espera el bloqueo del torneo y cae en la primera fila: una sola inscripción, dos respuestas de éxito |

### 7.2 Amistades

| Pedido repetido | Resultado |
|---|---|
| Enviar a la misma persona | Una sola fila. El segundo envío: 302 "Solicitud enviada." (RN-AI-07) |
| Enviar a una persona que ya tiene 50 pendientes recibidas (RN-AI-31) | Cada pedido responde 409 `tope_recibidas_otra_persona` y no crea nada; repetirlo no cambia la base |
| Bloquear (R-AI-12 o R-AI-13) dos veces | La segunda vez la fila de amistad ya no existe: **404** (como cancelar o eliminar lo ya borrado). El bloqueo sigue siendo uno solo |
| Desbloquear dos veces | **404**: el bloqueo ya no existe |
| Aceptar una ya aceptada (por esa misma cuenta destinataria) | 302 "Solicitud aceptada." sin cambios |
| Rechazar una ya rechazada | 302 "Solicitud rechazada." sin cambios |
| Cancelar o eliminar lo ya borrado | **404**: la fila ya no existe y no se distingue de una ajena (sin efecto duplicado) |
| Aceptar lo rechazado o rechazar lo aceptado | 409 `solicitud_no_pendiente` |

### 7.3 Baja

Repetir la baja del capitán sobre una inscripción ya dada de baja: 302 "La inscripción ya estaba dada de baja." sin cambios.

### 7.4 Salida del equipo (D-097)

Repetir la salida de quien ya salió: la persona ya no participa, así que responde **404** (igual que un número inexistente) y no cambia nada. Una salida simultánea doble de la misma persona deja una sola fila borrada y la segunda responde 404.

## 8. Pedidos y respuestas

Convenciones (siguen `sesion.md`):

- Error de **campo o formato** → **302** de vuelta a la página, con el mensaje junto al campo y los valores anteriores.
- Error de **estado o de negocio** → **409** mostrando la misma página con el mensaje, **sin redirigir**, conservando lo escrito. Cada mensaje de error lleva en el HTML el atributo `data-error="<codigo>"` (ver tablas) para que las pruebas no dependan del texto.
- 419, 429 y 503 como en `sesion.md` y `estado-y-logs.md`.
- Éxito → 302 con mensaje (`data-aviso`). Campos desconocidos se ignoran. **Nunca** se lee del pedido `capitan_id`, `estado`, `solicitante_id`, `destinatario_id`, `torneo_id` ni `rol`.
- Textos recortados; los campos no son contraseñas, por lo que se recortan los espacios de los extremos.

### 8.1 Amistades

**`POST /amigos/solicitudes`**

| Campo | Obligatorio | Reglas |
|---|---|---|
| `apodo` | sí | Se recorta y se reducen los espacios internos a uno (igual que en el registro, D-095). 3 a 30 caracteres: letras, números, espacios, `_`, `-`, `.` (las mismas reglas del registro, `sesion.md`). Se compara con `lower(apodo)` de la base, sin distinguir mayúsculas; el valor escrito **no** se guarda |
| `codigo` (D-096) | sí, **si no viene `apodo`** | Se recorta, se pasa a mayúsculas y se quitan espacios y guiones internos. Debe cumplir `^[A-HJ-NP-Z2-9]{8}$`. El valor escrito **no** se guarda |

**Dos campos separados, no uno (D-096):** el formulario tiene `apodo` y `codigo`, y debe venir **exactamente uno** con contenido. Se eligió así porque un apodo de 8 letras (por ejemplo "Jugador1") tiene la misma forma que un código y un solo campo sería ambiguo. Si vienen los dos con contenido o ninguno: 302 con `destino_invalido`.

Orden: (1) CSRF; (2) sesión; (3) límite 10 envíos por hora y por cuenta (cuenta todo pedido que llegue acá, válido o no); (4) validar que venga exactamente uno de `apodo` o `codigo` y su formato; (5) buscar la cuenta, por `lower(apodo)` o por `codigo_amigo` (una sola consulta, con el valor como parámetro); (6) si es la propia cuenta, `apodo_propio` o `codigo_propio` según el campo usado; (7) transacción de 6.2, con el orden de sus pasos 1 a 6 (existente, topes propios, bloqueos, tope de pendientes recibidas por el destinatario y escritura). Desde ahí el resultado es igual venga por apodo o por código. El código propio se genera antes si todavía no existe (RN-AI-02).

Nota sobre la búsqueda por apodo (D-095): el apodo es un dato que las inscripciones activas ya muestran al público (8.3), así que averiguar si existe no revela algo nuevo. Aun así se mantiene el límite de 10 por hora por cuenta, y la respuesta de "no existe" es la misma sin importar el motivo (no se distingue cuenta borrada de apodo nunca usado).

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Correcto, repetido, rechazada hace menos de 1 hora, reintento después de 1 hora, o **enviada a quien me bloqueó** (RN-AI-05, 07 y 26; todos dan **exactamente** la misma respuesta) | 302 a `/amigos` | (aviso) | "Solicitud enviada." |
| Envío a una persona que yo bloqueé (D-097) | 409 | `bloqueaste_a_esa_persona` | "Bloqueaste a esa persona. Desbloqueala para enviarle una solicitud." |
| CSRF | 419 | | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Límite | 429 + `Retry-After` | `limite_usuario` | "Hiciste demasiados intentos. Probá de nuevo en N minutos." |
| Vienen `apodo` y `codigo` a la vez, o ninguno (D-096) | 302 a `/amigos` | `destino_invalido` | "Escribí el apodo o el código de amigo de la persona, pero no los dos." |
| Código con formato inválido (7 o 9 caracteres, o con `0`, `O`, `1`, `I`) | 302 a `/amigos` | `codigo_invalido` | "Escribí el código de amigo: 8 letras y números." |
| Código bien formado pero inexistente | 302 a `/amigos` | `codigo_inexistente` | "No encontramos a nadie con ese código." |
| Es el código propio | 302 a `/amigos` | `codigo_propio` | "No podés enviarte una solicitud a vos mismo." |
| Apodo con formato inválido |  302 a `/amigos` | `apodo_invalido` | "Escribí el apodo completo de la persona: de 3 a 30 caracteres." |
| Apodo bien formado pero que no existe | 302 a `/amigos` | `apodo_inexistente` | "No encontramos a nadie con ese apodo." |
| Es el apodo propio (aunque cambien las mayúsculas) | 302 a `/amigos` | `apodo_propio` | "No podés enviarte una solicitud a vos mismo." |
| Ya son amigos | 409 | `ya_son_amigos` | "Ya son amigos." |
| La otra persona ya te envió una solicitud | 409 | `solicitud_recibida` | "Esa persona ya te envió una solicitud. Aceptala en \"Solicitudes recibidas\"." |
| 20 pendientes enviadas | 409 | `tope_solicitudes` | "Tenés 20 solicitudes pendientes. Cancelá alguna o esperá una respuesta." |
| 50 amigos | 409 | `tope_amigos` | "Llegaste al máximo de 50 amigos." |
| La persona ya tiene 50 solicitudes pendientes recibidas (RN-AI-31; agregado el 7/12 por hallazgo del red-team; aprobado por la persona responsable). Misma forma de respuesta que `tope_amigos_otra_persona`: 409, sin redirigir, con el mensaje junto al formulario | 409 | `tope_recibidas_otra_persona` | "Esa persona tiene demasiadas solicitudes pendientes. Probá más tarde." |
| Base no disponible | 503 | | Mensaje de `estado-y-logs.md` |

**`POST /amigos/solicitudes/{amistad}/aceptar|rechazar|cancelar` y `POST /amigos/{amistad}/eliminar`**

Sin campos más allá de `_token`. Éxito: 302 a `/amigos` con "Solicitud aceptada.", "Solicitud rechazada.", "Solicitud cancelada." o "Amistad eliminada."

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Número no entero positivo, fila inexistente, **o fila donde la persona no participa** | **404** (idéntico en los tres casos) | | "La página que buscás no existe." |
| Participa pero con el rol que no corresponde (el solicitante intenta aceptar o rechazar; el destinatario intenta cancelar) | 403 | `sin_permiso` | "No tenés permiso para hacer eso." |
| `aceptar`/`rechazar` sobre una solicitud que ya no está pendiente en otro sentido; `eliminar` sobre una que no está `aceptada` | 409 | `solicitud_no_pendiente` | "Esa solicitud ya no está pendiente." (en eliminar: "Esa amistad no está activa.") |
| `aceptar` con 50 amigos propios | 409 | `tope_amigos` | "Llegaste al máximo de 50 amigos." |
| `aceptar` y quien envió ya tiene 50 | 409 | `tope_amigos_otra_persona` | "Esa persona alcanzó el máximo de amigos." |
| Límite: 60 acciones por hora por cuenta (suman aceptar, rechazar, cancelar, eliminar, **bloquear y desbloquear**, D-097; cuenta todo pedido que llegue acá) | 429 + `Retry-After` | `limite_usuario` | Igual que arriba |
| CSRF / sin sesión / base | 419 / 302 a `/ingreso` / 503 | | Como arriba |

**`POST /amigos/solicitudes/{amistad}/bloquear` (R-AI-12), `POST /amigos/{amistad}/bloquear` (R-AI-13) y `POST /amigos/bloqueos/{bloqueo}/desbloquear` (R-AI-14), D-097**

Sin campos más allá de `_token`. Orden: CSRF; sesión; límite (el de 60 por hora de arriba, que cuenta todo pedido que llegue acá); número válido; transacción de 6.2. Éxito: 302 a `/amigos` con "Usuario bloqueado. No se enterará." o "Usuario desbloqueado." Se muestra el apodo en la lista de bloqueados, nunca otro dato.

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Número no entero positivo, fila inexistente o ajena (la persona no participa) | **404**, idéntico | | "La página que buscás no existe." |
| R-AI-12 por el **solicitante** de la solicitud (participa pero no es el destinatario) | 403 | `sin_permiso` | "No tenés permiso para hacer eso." |
| R-AI-12 sobre una solicitud que no está `pendiente`; R-AI-13 sobre una amistad que no está `aceptada` | 409 | `solicitud_no_pendiente` | "Esa solicitud ya no está pendiente." (en R-AI-13: "Esa amistad no está activa.") |
| R-AI-14 sobre un bloqueo de otra persona | **404** | | Igual que arriba |
| 100 bloqueados (RN-AI-30) | 409 | `tope_bloqueos` | "Llegaste al máximo de 100 personas bloqueadas." |
| Límite / CSRF / sin sesión / base | 429 / 419 / 302 a `/ingreso` / 503 | | Como arriba |

### 8.2 Inscripción

**`GET /torneos/{slug}/inscripcion`** (200 con una de estas vistas, según el estado):

| Estado | Qué muestra | `data-estado` |
|---|---|---|
| Ya tengo inscripción **activa** en este torneo | El equipo: nombre, integrantes con su rol (solo apodos), versión de reglamento aceptada, el botón de baja (si es capitán y el torneo no comenzó) y, desde D-097, el botón "Salir del equipo" (si soy integrante que no es capitán, `titulares_por_equipo` ≥ 3 y el torneo no comenzó; es informativo, lo decisivo se revalida en el POST) | `inscripto` |
| No habilitada (`cierre_inscripcion` vacío) | "Este torneo todavía no tiene inscripciones abiertas." Sin formulario | `no_habilitada` |
| Cerrada | "Las inscripciones de este torneo están cerradas." Sin formulario | `cerrada` |
| Cupo completo | "El cupo de este torneo se completó." Sin formulario. Subtítulo del estado (h2): "Cupo completo" (cambio del 8/12; el título principal h1 sigue "Inscripción: <nombre del torneo>") | `cupo_completo` |
| Sin reglamento vigente | "Este torneo todavía no tiene reglamento publicado." Sin formulario | `sin_reglamento` |
| Abierta | El formulario, con el cierre en formato `dd/mm/aaaa HH:mm (hora de Argentina)`, el cupo libre si hay cupo, la lista de **mis amigos** (cuando el torneo es de equipo), el enlace al reglamento vigente y el aviso "Usá nombres inventados". Si el torneo pide amigos y no tengo suficientes, lo dice y enlaza a `/amigos` | `abierta` |
| `slug` inexistente | 404, "La página que buscás no existe." | |

Si hay varias condiciones, el orden de prioridad es: inscripto, no habilitada, cerrada, sin reglamento, cupo completo, abierta. Esta pantalla es **informativa**: lo decisivo se revalida en el POST.

*Cambiado el 11/12 por `panel-administrador.md`:* (a) un torneo en `borrador` no existe para el público: esta ruta (GET y POST) da 404; (b) vista nueva `cancelado` ("Este torneo fue cancelado.", con el motivo solo para quien tiene o tuvo una inscripción en el torneo), con prioridad sobre todas, incluida `inscripto`; (c) vista nueva `descalificada` ("Tu equipo fue descalificado de este torneo.") para quien participa en una inscripción descalificada, con prioridad sobre las demás salvo `cancelado`; (d) el "cupo completo" cuenta lugares ocupados, no solo inscripciones activas; (e) si el reglamento aceptado no es el vigente, la vista `inscripto` muestra el aviso "El reglamento se actualizó a la versión M. Revisalo." con enlace, según `panel-administrador.md` RN-PA-12 (D-120; sin obligar a aceptar de nuevo). El POST suma, **después de la idempotencia y antes del paso 8**, el rechazo 409 `torneo_cancelado` ("Este torneo fue cancelado."). La baja y la salida suman 409 `torneo_cancelado` ("El torneo fue cancelado: no se puede dar de baja la inscripción." / "…no se puede salir del equipo.") y la baja suma 409 `inscripcion_descalificada` ("Tu equipo fue descalificado: no se puede dar de baja."), evaluado antes de tocar nada. `GET /mis-inscripciones` muestra además el estado `Descalificada` y la marca "Torneo cancelado" con su motivo (solo para quien participa).

Subtítulos del estado (cambio del 8/12, h2): la vista `cupo_completo` muestra "Cupo completo" y la vista `abierta` "Inscripciones abiertas". El título principal (h1) sigue siendo "Inscripción: <nombre del torneo>" en todas las vistas. La vista `cupo_completo` solo aparece con plazo abierto (RN-AI-18) y N ≥ M; con plazo cerrado la vista es `cerrada`. El contrato no definía títulos antes; ver Q12.

**`POST /torneos/{slug}/inscripcion`**

| Campo | Obligatorio | Tipo y reglas |
|---|---|---|
| `nombre_equipo` | solo si `titulares_por_equipo` > 1 (en individuales se ignora) | Texto, recortado, espacios internos reducidos a uno. 3 a 40 caracteres: letras Unicode, números, espacios, `_`, `-`, `.`. Sin HTML |
| `integrantes[]` | solo si `titulares_por_equipo` > 1 | Lista de **exactamente** `titulares_por_equipo − 1` enteros positivos (números de usuario de amigos), sin repetir, sin incluir al capitán. Más de 10 elementos se rechaza **sin consultar la base** |
| `suplente` | no | Entero positivo. Solo si el torneo admite suplente. Distinto de los anteriores y del capitán |
| `reglamento_version` | sí | Entero positivo. Debe ser la versión vigente |
| `acepta_reglamento` | sí | `1` |
| `clave_envio` | sí | UUID v4 |

**Orden de los pasos:**

1. CSRF (419).
2. Sesión (302 a `/ingreso`).
3. Contar el pedido en el límite (10 inscripciones por hora y por cuenta). Cuenta todo POST que llegue acá, válido o no. Si lo supera, 429.
4. Buscar el torneo por `slug` (404 si no existe).
5. Validar forma y formato de los campos (302 de vuelta). **Sin tocar la base de más** y sin bloqueos.
6. Abrir la transacción y bloquear el torneo (6.1).
7. Idempotencia por `(capitan, clave_envio)` (7.1).
8. Inscripciones habilitadas y abiertas (RN-AI-18) → `inscripcion_no_habilitada` / `inscripciones_cerradas`.
9. Cupo (RN-AI-19) → `cupo_completo`.
10. Reglamento vigente existe y coincide con `reglamento_version` → `sin_reglamento` / `reglamento_cambiado`.
11. El capitán no tiene otra inscripción activa en el torneo → `capitan_ya_inscripto`.
12. Todos los elegidos son amigos aceptados del capitán y **ninguno tiene un bloqueo con el capitán en ningún sentido** (D-097) → `no_es_amigo` (un número inexistente, o un bloqueado, da **el mismo error**).
13. Ningún elegido está en otra inscripción activa del torneo → `integrante_ocupado`.
14. Nombre no repetido → `nombre_repetido`.
15. Insertar inscripción e integrantes (el capitán con rol `capitan`, los demás `titular`, el último `suplente`).
16. `COMMIT`. Recién después: log y respuesta.

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Correcto | 302 a `/torneos/{slug}/inscripcion` | (aviso) | "Inscripción confirmada. Tu equipo ya tiene lugar en el torneo." |
| Repetido con la misma clave | 302 a la misma | (aviso) | "Tu inscripción ya estaba registrada." |
| CSRF | 419 | | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Límite | 429 + `Retry-After` | `limite_usuario` | "Hiciste demasiados intentos. Probá de nuevo en N minutos." |
| `slug` inexistente | 404 | | "La página que buscás no existe." |
| `nombre_equipo` inválido | 302 | `nombre_invalido` | "El nombre del equipo debe tener entre 3 y 40 caracteres: letras, números, espacios, guion, guion bajo o punto." |
| Cantidad de `integrantes[]` distinta de la pedida, formato inválido o más de 10 | 302 | `integrantes_cantidad` | "Elegí exactamente N amigos para completar el equipo." (N según el torneo; con 1: "1 amigo") |
| Integrante repetido | 302 | `integrante_repetido` | "Elegiste a la misma persona más de una vez." |
| Capitán entre los elegidos | 302 | `integrante_propio` | "Ya sos parte del equipo: elegí a otras personas." |
| `suplente` con torneo sin suplente | 302 | `suplente_no_permitido` | "Este torneo no admite suplente." |
| Falta aceptar el reglamento | 302 | `reglamento_sin_aceptar` | "Tenés que aceptar el reglamento del torneo." |
| `clave_envio` ausente o inválida | 302 | `clave_invalida` | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Torneo sin `cierre_inscripcion` | 409 | `inscripcion_no_habilitada` | "Este torneo todavía no tiene inscripciones abiertas." |
| Cierre pasado | 409 | `inscripciones_cerradas` | "Las inscripciones de este torneo están cerradas." |
| Cupo lleno | 409 | `cupo_completo` | "El cupo de este torneo se completó." |
| Sin reglamento vigente | 409 | `sin_reglamento` | "Este torneo todavía no tiene reglamento publicado." |
| Versión no vigente | 409 | `reglamento_cambiado` | "El reglamento del torneo cambió. Leé la versión vigente y volvé a aceptarla." |
| Ya inscripto (otra clave) | 409 | `capitan_ya_inscripto` | "Ya estás inscripto en este torneo." |
| Algún elegido no es amigo (o no existe) | 409 | `no_es_amigo` | "Solo podés elegir a tus amigos. Para sumar a alguien, enviale primero una solicitud de amistad." |
| Elegido ya en otro equipo | 409 | `integrante_ocupado` | "{apodo} ya está inscripto en otro equipo de este torneo." (el apodo es de un amigo del capitán, que ya lo ve) |
| Nombre repetido | 409 | `nombre_repetido` | "Ya hay un equipo con ese nombre en este torneo. Elegí otro." |
| Bloqueo vencido o reintentos agotados | 503 + `Retry-After: 5` | `ocupado` | "Hay mucha demanda en este momento. Probá de nuevo en unos segundos." |
| Base no disponible | 503 | | Mensaje de `estado-y-logs.md` |

**`POST /inscripciones/{inscripcion}/baja`**

| Campo | Obligatorio | Reglas |
|---|---|---|
| `confirmar` | sí | `1` |

Orden: CSRF, sesión, límite (20 bajas por hora y por cuenta, cuenta todo pedido que llegue acá), número válido, transacción con bloqueo del torneo de esa inscripción (se obtiene el torneo con la inscripción y se bloquea).

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Correcto | 302 a `/mis-inscripciones` | (aviso) | "Inscripción dada de baja. El lugar quedó libre." |
| Ya estaba dada de baja (capitán) | 302 | (aviso) | "La inscripción ya estaba dada de baja." |
| Número inválido, inexistente, **o la persona no participa en esa inscripción** | 404 | | "La página que buscás no existe." |
| Participa como titular o suplente, no capitán | 403 | `sin_permiso` | "Solo el capitán puede dar de baja al equipo." |
| Falta `confirmar` | 302 | `confirmacion_requerida` | "Confirmá la baja marcando la casilla." |
| Torneo ya comenzado (ahora ≥ `fecha_inicio` 00:00 de Argentina) | 409 | `torneo_comenzado` | "El torneo ya comenzó: no se puede dar de baja la inscripción." |
| Límite / CSRF / sesión / base | 429 / 419 / 302 / 503 | | Como arriba |

**`POST /inscripciones/{inscripcion}/salir` (R-AI-15, D-097)**

*Cambio del 7/12 por hallazgo del red-team; aprobado por la persona responsable.* Cualquier integrante que no sea capitán (titular o suplente) puede salir siempre antes del inicio del torneo, en cualquier formato. Se quitaron los errores `salida_no_permitida` y `equipo_incompleto`.

| Campo | Obligatorio | Reglas |
|---|---|---|
| `confirmar` | sí | `1` |

Orden: CSRF, sesión, límite (**comparte con las bajas** el tope de 20 por hora y por cuenta; cuenta todo pedido que llegue acá), número válido, transacción con el bloqueo del torneo de esa inscripción (6.1), y dentro de ella: participación y rol, inscripción `activa`, torneo no comenzado, decidir según RN-AI-27 (si sale un titular y no hay suplente, la inscripción pasa a `baja`), borrar la fila de `integrantes`, `COMMIT`; recién después, log y respuesta.

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Correcto, caso normal (si salió un titular, el suplente pasó a titular en la misma operación) | 302 a `/mis-inscripciones` | (aviso) | "Saliste del equipo." |
| Correcto, caso con baja (salió un titular y no había suplente; la inscripción pasa a `baja` y el cupo se libera) | 302 a `/mis-inscripciones` | (aviso) | "Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre." |
| Número inválido, inexistente, inscripción dada de baja, **o la persona no participa** (incluida la que ya salió) | **404** | | "La página que buscás no existe." |
| Participa como **capitán** | 403 | `sin_permiso` | "El capitán no puede salir: dá de baja al equipo." |
| Falta `confirmar` | 302 | `confirmacion_requerida` | "Confirmá la salida marcando la casilla." |
| Torneo ya comenzado | 409 | `torneo_comenzado` | "El torneo ya comenzó: no se puede salir del equipo." |
| Límite / CSRF / sesión / base | 429 / 419 / 302 / 503 | | Como arriba |

Prioridad de los 409: `torneo_comenzado` (único 409 de esta ruta).

Log `inscripcion.salir` (sección 12.2): `resultado` = `ok` en ambos casos correctos; `motivo` = `equipo_dado_de_baja` solo en el caso con baja. Supuesto: en el caso normal no se registra `motivo`, porque la ficha no lo indica.

**`GET /mis-inscripciones`:** lista (más reciente primero) de inscripciones donde la persona es capitán o integrante: torneo, nombre del equipo (o "Individual"), mi rol, estado (`activa`, `baja` o, desde el 11/12, `descalificada`, con el motivo solo para los integrantes de ese equipo), la marca "Torneo cancelado" con su motivo si corresponde y, si soy capitán y está activa en un torneo no cancelado, el botón de baja. Un equipo en `baja` solo aparece para su capitán; los integrantes que salieron o cuyas filas se borraron no lo ven. Sin datos de otras personas más que los apodos del propio equipo.

### 8.3 Bloque agregado en `GET /torneos/{slug}` (R-AI-11)

Debajo de la ficha y antes del reglamento:

- **Estado:** "Inscripciones abiertas hasta dd/mm/aaaa HH:mm (hora de Argentina)", "Cupo completo", "Inscripciones cerradas" o "Inscripciones no habilitadas".
  - "Cupo completo" (cambio del 8/12) se muestra solo si el torneo tiene `cupo_equipos` (no vacío), el plazo está abierto (RN-AI-18) y N (inscripciones activas) es ≥ M (`cupo_equipos`). Es igual para todas las personas, con o sin sesión. En ese caso no se muestra la fecha de cierre.
  - Con plazo cerrado o no habilitado, gana ese estado aunque el cupo esté lleno. Los torneos sin cupo nunca muestran "Cupo completo".
  - Si se da de baja una inscripción y N queda menor que M, vuelve a mostrarse "Inscripciones abiertas hasta ...". El estado se calcula al pedir la página (supuesto: si hubiera caché, debe invalidarse en el alta y en la baja).
- *Desde el 11/12 (`panel-administrador.md`, 11.2 puntos 1, 2, 5 y 8):* un torneo `borrador` no tiene ficha (404); uno `cancelado` muestra "Torneo cancelado" con prioridad sobre los demás estados, sin "Inscribirme" ni enlace de ingreso; "N" cuenta lugares ocupados (activas y descalificadas que no liberaron el cupo) y la lista sigue mostrando solo las `activa`.
- **Cupo:** "N de M equipos inscriptos" con cupo, o "N equipos inscriptos (sin cupo máximo)". En torneos individuales dice "participantes" en lugar de "equipos".
- **Lista de inscripciones activas** (orden de creación): nombre del equipo y apodos de sus integrantes con el rol; en los individuales, solo el apodo. Es información pública (RN-14 del diseño; Q6).
- **Botón:** con sesión, enlace a `/torneos/{slug}/inscripcion` ("Inscribirme", "Ver mi inscripción"); sin sesión y con cupo libre, enlace a `/ingreso` con el texto "Ingresar para inscribirme" (propuesto por frontend y aprobado por la persona responsable el 8/12).
  - Con "Cupo completo" (cambio del 8/12): "Inscribirme" no aparece para quien no está inscripto; "Ver mi inscripción" sigue para quien ya está inscripto, para que pueda darse de baja. Sin sesión y con cupo completo no hay ningún botón de inscripción: se oculta también el enlace a `/ingreso` (decidido por la persona responsable el 8/12; Q12).
- No expone correo, código de amigo, número de usuario ni rol de cuenta. Todo texto, incluidos apodos y nombres de equipo, se escapa (nunca se interpreta como HTML).
- Sigue funcionando sin sesión y los tres torneos existentes siguen mostrando su reglamento sin cambios.

## 9. Permisos y acceso a datos ajenos

| Riesgo (OWASP API) | Regla |
|---|---|
| API1, acceso a un objeto ajeno por número | Toda acción con `{amistad}` o `{inscripcion}` se consulta **siempre con la persona de la sesión como condición** (en la misma sentencia o antes de operar). Un objeto que existe pero es ajeno responde **404 igual que uno inexistente**, sin diferencia de texto, de código ni de tiempo apreciable. Solo si la persona **participa** y tiene el rol incorrecto se responde 403 |
| API1, páginas propias | `/amigos`, `/mis-inscripciones` y `GET /torneos/{slug}/inscripcion` no reciben número de persona: leen siempre la sesión. No hay forma de pedir los datos de otra cuenta |
| API3, asignación masiva | El servidor **ignora** `capitan_id`, `estado`, `solicitante_id`, `destinatario_id`, `torneo_id`, `rol`, `reglamento_id`, `respondida_en`, `baja_en`, `creada_en` aunque vengan en el pedido. Los valores salen de la sesión, la ruta y las reglas |
| API1, bloqueos (D-097) | `{bloqueo}` se consulta siempre con `bloqueador_id` = la persona de la sesión; un bloqueo ajeno da 404. Quien fue bloqueada **no tiene ninguna ruta ni dato** que le muestre el bloqueo: ni lista, ni mensaje, ni diferencia de código o de tiempo en el envío (RN-AI-26). La persona que bloqueó ve solo los apodos de sus bloqueados |
| API3, exposición excesiva | Las páginas muestran de otras personas solo el apodo. El número de usuario aparece únicamente como `value` de los controles que el capitán usa sobre **sus amigos**. El correo y el código ajeno nunca se envían |
| Enumeración de cuentas | Desde D-095 el apodo identifica a la persona y **no es secreto** (se muestra en inscripciones activas). Quien tenga sesión puede probar apodos, con tope de 10 intentos por hora por cuenta y 30 cuentas nuevas por hora en todo el sitio (`sesion.md`); solo se obtiene "existe" (la solicitud se envía) o "no existe". No hay listado ni coincidencia parcial. Riesgo aceptado: probar apodos uno por uno. El código (D-096) son 8 símbolos de 32 posibles (unos 1,1 billones), con el mismo tope de 10 por hora y la misma respuesta para "no existe"; probarlo al azar no es práctico y, de acertar, solo se obtiene el envío de una solicitud, sin ver más datos que el apodo. Un número de usuario inexistente da el mismo error `no_es_amigo` que uno que no es amigo |
| Rol | El rol `administrador` no suma permisos **en las rutas de este contrato**. *Cambiado el 11/12 por `panel-administrador.md`:* el administrador tiene su propio panel (`/admin/torneos`), con sus reglas, y ahí ve de los inscriptos solo el apodo (nunca el correo, D-118). Quien descalifica o cancela queda guardado (cuenta, fecha y motivo) y su identidad no se muestra a los inscriptos. Un equipo `descalificada` no puede darse de baja ni salir (404 en la salida) |
| CSRF | Todo POST exige el token; falta o vencido: 419 sin cambios |
| Inyección y XSS | Todo valor va como parámetro de consulta; toda salida se escapa |
| Abuso | Límites de 8; topes de 50 amigos, 20 pendientes enviadas, 50 pendientes recibidas por destinatario (RN-AI-31, 7/12) y 100 bloqueados; lista de integrantes acotada antes de consultar. El reintento tras un rechazo (1 hora) queda además acotado por los 10 envíos por hora |

## 10. Límites de pedidos

Contador atómico de ventana fija en la caché de Laravel sobre PostgreSQL, **como en `sesion.md`, sección 7** (una sola operación de base por intento; decide con el valor devuelto; clave por número de usuario, sin IP). Cuenta todo pedido que llegue al paso del límite, aunque después sea inválido, y **no** cuenta los 419 ni los 302 por falta de sesión.

| Límite | Valor | Ventana |
|---|---|---|
| Envío de solicitudes (R-AI-02) | 10 | 1 hora, por cuenta |
| Aceptar, rechazar, cancelar, eliminar, **bloquear y desbloquear** (R-AI-03 a 06 y R-AI-12 a 14; D-097) | 60 en total | 1 hora, por cuenta |
| Inscripciones (R-AI-08) | 10 | 1 hora, por cuenta |
| Bajas y **salidas del equipo** (R-AI-10 y R-AI-15; D-097) | 20 en total | 1 hora, por cuenta |
| Los GET | Sin límite propio | |

`Retry-After`: segundos que faltan para cerrar la ventana. Los valores de Q7 fueron aceptados por la persona responsable (D-097); el tope de 100 bloqueados fue aceptado después por la persona responsable (D-097).

**Límites conocidos (aceptados por la persona responsable, D-097):** (1) la persona bloqueada no ve su solicitud en "Enviadas" porque nunca se crea (RN-AI-26); una persona atenta podría notarlo y deducir que fue bloqueada o rechazada, sin poder distinguirlo; (2) el tope de 100 bloqueados no tiene medición real. Un ajuste de estos valores por variable de entorno **no** se define aquí.

## 11. Datos de ejemplo de los torneos

Valores **aceptados por la persona responsable el 7/12 (Q2, D-097)**, con el cuarto torneo. Los tres torneos existentes y el cuarto:

| `slug` | `titulares_por_equipo` | `permite_suplente` | `cupo_equipos` | `cierre_inscripcion` | Nota |
|---|---|---|---|---|---|
| `copa-shooter-tactico-5v5` | 5 | sí | 8 | 2027-02-28 00:00 (hora de Argentina) (un día antes del inicio) | Coherente con el reglamento v1: lista de hasta 8 personas, de las que 5 son titulares y a lo sumo 1 suplente (6 en total) |
| `liga-futbol-virtual-1v1` | 1 | no | 16 | 2027-04-11 00:00 (hora de Argentina) | El reglamento vigente (v2) ya dice "cupo de 16 participantes" |
| `torneo-cartas-digital` | 1 | no | vacío (sin cupo) | 2027-05-09 00:00 (hora de Argentina) | Muestra un torneo sin cupo |
| `duelo-dupla-2v2` *(aceptado, D-097)* | 2 | no | 1 | 2027-06-05 00:00 (hora de Argentina) | Permite que **las dos cuentas de jugador de prueba** muestren un equipo y el cupo completo. Necesita un reglamento ficticio vigente de 8 a 10 artículos que escribirá `base-de-datos` con las reglas de `reglamentos-y-asistente.md` 2.1 |

Con solo dos cuentas de prueba (`sesion.md`, sección 8) no se puede inscribir un equipo 5 contra 5; por eso el cuarto torneo.

## 12. Datos personales y logs

### 12.1 Datos

| Dato | Para qué | Se guarda | Sale del sistema | En logs |
|---|---|---|---|---|
| Apodo | Mostrarlo a amigos y, en las inscripciones activas, al público; y (D-095) encontrar a la persona al enviar una solicitud | Ya existe en `users`, único sin distinguir mayúsculas | No | **No** |
| Código de amigo (D-096) | Que otra persona la encuentre sin escribir su apodo | Sí, en `users`; solo su dueño lo ve | No | **Nunca** |
| Bloqueos (D-097) | Impedir solicitudes de alguien que no quiero cerca | Sí, en `bloqueos`: quién bloqueó a quién y cuándo. Solo quien bloquea ve su lista, con apodos | No | **Nunca** (ni quién ni a quién) |
| Número de usuario | Relacionar filas y, en los formularios, elegir amigos | Sí | No | Solo `usuario` (propio) |
| Nombre del equipo | Identificar al equipo en el torneo y mostrarlo al público | Sí, texto libre acotado | No | **Nunca** |
| Versión de reglamento aceptada y momento | Constancia (`RN-13`) | Sí | No | Solo la versión no se necesita: no se registra |
| Apodo o código escrito en el formulario de envío, `clave_envio` | Buscar y evitar duplicados | La clave sí; el apodo o código escrito **no** se guarda (solo queda la relación entre cuentas) | No | **Nunca** |
| Correo, fecha de nacimiento, contraseña, IP | | Ni se leen ni se muestran en estas rutas | No | Nunca |

No hay datos reales: el aviso de datos ficticios de `sesion.md` y el "Usá nombres inventados" del formulario lo recuerdan. No se envía nada a terceros.

### 12.2 Eventos nuevos (formato de `estado-y-logs.md`; hay que agregarlos a su lista permitida)

| Evento | Campos permitidos (además de los comunes) |
|---|---|
| `amistad.enviar`, `amistad.aceptar`, `amistad.rechazar`, `amistad.cancelar`, `amistad.eliminar`, `amistad.bloquear`, `amistad.desbloquear` (los dos últimos, D-097) | `resultado` (`ok`, `rechazado`, `bloqueado`, `fallido`), `motivo` (el `data-error` de las tablas, o `repetida`, o `reintento`; en un envío a quien me bloqueó, `resultado: rechazado` y `motivo: destino_no_acepta`, **solo en el log interno**, nunca en la respuesta), `usuario` (número de quien actúa) |
| `inscripcion.crear`, `inscripcion.baja`, `inscripcion.salir` (el último, D-097) | `resultado`, `motivo` (igual criterio), `usuario`, `torneo` (el `slug`, que es público) |

Nunca se registra: apodos y códigos de amigo (tampoco los escritos al buscar), nombres de equipo, números de las otras personas, el contenido de los campos, la IP, el valor de `clave_envio` ni mensajes de excepción.

## 13. Preguntas abiertas para la persona responsable

**Q1 Cómo se identifica a la persona al enviar una solicitud. RESUELTA por D-095 (decisión de la persona responsable, 7 de diciembre de 2026).** Se vuelve único el apodo (`RN-05` y `RN-20` del diseño; cambia `sesion.md`) y la solicitud se envía por apodo exacto, sin distinguir mayúsculas. **D-096 (7/12, la persona responsable):** el código de amigo vuelve como alternativa al apodo, porque con tildes y caracteres especiales el apodo puede ser engorroso de escribir. Las dos vías conviven (formulario con dos campos, 8.1). Dudas derivadas, ya resueltas (`sesion.md`, sección 13):

**Q9 Espacios internos del apodo. RESUELTA por la persona responsable el 7/12 (D-095): sí, se juntan.** El apodo escrito se recorta y se reducen los espacios internos a uno antes de validar y comparar.

**Q10 Tildes al comparar. RESUELTA por la persona responsable el 7/12 (D-095): cuentan.** "José" no encuentra a "Jose"; sin `unaccent`.

La tercera duda (reservar apodos de las cuentas de prueba) quedó resuelta como "sin reservar" (`sesion.md`, sección 13).

**Q2 Valores de los torneos de ejemplo y cuarto torneo 2 contra 2. RESUELTA por la persona responsable el 7/12 (D-097): se acepta la sección 11 con el cuarto torneo** (`duelo-dupla-2v2`, cupo 1, con reglamento ficticio nuevo de 8 a 10 artículos que escribirá `base-de-datos`).

**Q3 Qué hace "rechazar" (modificada). RESUELTA por la persona responsable el 7/12 (D-097).** La solicitud rechazada se conserva en `rechazada` y el solicitante no recibe aviso. El solicitante **puede reintentar pasada 1 hora** desde el rechazo (RN-AI-05b y 07); quien rechazó puede enviar una solicitud al otro **en cualquier momento** y eso crea una solicitud normal con los roles invertidos. Nuevo: **bloquear usuario** (RN-AI-24 a 26, 29 y 30; rutas R-AI-12 a 14; tabla 5.6).

**Q4 La baja conserva la inscripción. RESUELTA por la persona responsable el 7/12 (D-097): sí**, con `estado = baja` (RN-AI-22).

**Q5 Salida del integrante (modificada). RESUELTA por la persona responsable el 7/12 (D-097).** Un integrante que no es capitán **puede salir** si el equipo sigue cumpliendo los titulares mínimos; puede salir el suplente, y un titular si hay suplente (que asciende); en 1 contra 1 y 2 contra 2 no sale nadie y solo el capitán da de baja (RN-AI-27 y 28; ruta R-AI-15). El integrante sigue sin confirmar antes de ser inscripto. **Superada por el cambio del 7/12 (red-team, aprobado por la persona responsable):** ver RN-AI-27; cualquier integrante no capitán puede salir en cualquier formato, y un titular sin suplente da de baja la inscripción.

**Q6 Visibilidad pública de apodos. RESUELTA por la persona responsable el 7/12 (D-097): aceptada.** La ficha pública muestra el nombre del equipo y los apodos (8.3).

**Q7 Topes numéricos. RESUELTA por la persona responsable el 7/12 (D-097): aceptados** los de la sección 10, 50 amigos y 20 pendientes. El tope de 100 bloqueados (RN-AI-30) es nuevo y lo agregó este contrato como propuesta provisoria.

**Q8 Cierre de inscripción y baja. RESUELTA por la persona responsable el 7/12 (D-097): aceptado.** Inscripción hasta las 00:00 de Argentina del día anterior al inicio; baja hasta las 00:00 de Argentina del día de inicio (RN-AI-22; hora de Argentina desde el 14/12/2026, antes UTC). La salida del equipo usa el mismo límite que la baja.

**Q12 Cupo completo: tres puntos del cambio del 8/12. RESUELTA por la persona responsable el 8/12.** (a) Sin sesión y con cupo completo no hay ningún botón de inscripción: se oculta también el enlace a `/ingreso`. Respuesta de la persona responsable: "Ocultarlo" (8/12). (b) Los títulos "Cupo completo" e "Inscripciones abiertas" quedan como están en 8.2; lo confirmó la conversación principal por estar dentro de lo aprobado por la persona responsable el 8/12, no es respuesta directa de la persona responsable. (c) El POST con cupo lleno queda sin cambios (409 `cupo_completo`); misma fuente que (b).

**Q11 ¿Puede salir un titular si hay suplente? RESUELTA por la persona responsable el 7/12 (D-097): sí.** El suplente pasa automáticamente a titular en la misma transacción. Sin suplente, si la salida deja al equipo sin los titulares mínimos, no puede salir (solo el capitán da de baja). El capitán no puede salir (RN-AI-27 y 28; criterios 96 y 101 ajustados y 107 a 111). **Superada por el cambio del 7/12 (red-team, aprobado por la persona responsable):** un titular sin suplente sí puede salir, y la inscripción pasa a `baja` (RN-AI-27, c; criterios 96, 108 y 112).

**Puntos de este contrato resueltos por la persona responsable el 7/12 (D-097):** el tope de 100 bloqueados por cuenta, aceptado (RN-AI-30); y que la persona bloqueada no vea su solicitud en "Enviadas", aceptado como límite conocido (sección 10).

**Tope de 50 pendientes recibidas por destinatario (RN-AI-31). Agregado el 7/12 por hallazgo del red-team; aprobado por la persona responsable.** No responde a Q1 a Q11: es un tope nuevo.

### 13.1 Contradicciones y revisiones que genera este contrato

1. **Apodo único** (diseño `RN-05`) frente al apodo no único (`sesion.md`): **resuelta por D-095**; `sesion.md` pasó a apodo único (ver Q1).
2. **`reglamentos-y-asistente.md` 2.2** dice que la migración de datos "nunca actualiza": la sección 5.1 necesita completar columnas nuevas de torneos ya cargados.
3. **`reglamentos-y-asistente.md` 2.1** (tabla `torneos`): faltan las cuatro columnas nuevas.
4. **`sesion.md` sección 9** (tabla de usuarios): `sesion.md` ya recoge el apodo único (D-095) y la columna `codigo_amigo` (D-096).
5. **`estado-y-logs.md`**: el mapa de rutas (sección 1) y la lista de eventos (sección 6) no incluyen las rutas ni los eventos nuevos.
6. **Reglamento de la copa 5 contra 5** (artículo 2): admite hasta 8 personas en la lista; el contrato permite 5 titulares y 1 suplente. Es coherente, pero el diseño (`RN-06`) y el reglamento difieren en el máximo de suplentes. Se aplica el del diseño.

## 14. Criterios de aceptación

Para `qa`. Se usa PostgreSQL real; la IA no interviene. Los torneos con cupo, cierre o tamaño de equipo especiales se crean en la prueba; el reloj se controla (`Carbon::setTestNow`). Los casos de concurrencia usan varias conexiones reales. Cuentas ficticias: `jugadora.ficticia@ejemplo.test`, `jugador.ficticio@ejemplo.test` y las que haga falta. Las páginas se verifican por código HTTP y por `data-error`, `data-aviso` y `data-estado`.

### Amistades (funcionales)

1. Sin sesión: `GET /amigos` responde 302 a `/ingreso`; cada POST de la sección 8.1 con `_token` válido responde 302 a `/ingreso`; sin `_token`, 419.
2. (D-095, D-096) `GET /amigos` con sesión devuelve 200 y muestra un formulario con los campos `apodo` y `codigo`, y el código propio, que cumple `^[A-HJ-NP-Z2-9]{8}$`. Ver también 70 a 79.
3. A envía una solicitud con el apodo de B: 302 a `/amigos`, "Solicitud enviada.". A ve a B en "Enviadas" (con el apodo de B) y B ve a A en "Recibidas". Hay una fila `pendiente`.
4. El apodo se acepta con otras mayúsculas ("JUGADOR FICTICIO" encuentra a "Jugador Ficticio") con espacios en los extremos y con espacios internos repetidos ("Jugador   Ficticio"), y crea la misma solicitud. Un apodo parcial ("Jugador") no encuentra a nadie: `apodo_inexistente`.
5. Apodo vacío, de 2 o de 31 caracteres o con `<`: 302 con `apodo_invalido` y no se crea nada. Apodo bien formado que no existe: 302 con `apodo_inexistente`.
6. A envía su propio apodo, también con otras mayúsculas: 302 con `apodo_propio` y no se crea nada.
7. A envía dos veces a B: **una sola fila**; ambos pedidos responden 302 "Solicitud enviada.".
8. B ya envió a A una pendiente; A envía a B: 409 `solicitud_recibida`; sigue habiendo **una fila**, sin cambios.
9. B acepta: 302 "Solicitud aceptada."; A y B se ven como amigos (solo apodos) y la fila queda `aceptada` con `respondida_en`.
10. Aceptar dos veces seguidas: la segunda responde 302 "Solicitud aceptada." sin cambios.
11. B rechaza: 302 "Solicitud rechazada."; A **no** ve ninguna marca de rechazo (ni en Enviadas ni en otro lugar) y B ya no la ve en Recibidas.
12. Después de que B rechazó, A vuelve a enviar a B **antes de 1 hora** (D-097; reloj controlado): 302 "Solicitud enviada." y la fila **sigue** `rechazada` (sin cambios; B no recibe nada). Pasada 1 hora o más, ver 80.
13. Después de que B rechazó, B envía a A: 302 "Solicitud enviada."; la fila pasa a `pendiente` con A como destinatario, y A la ve en Recibidas.
14. A cancela una pendiente propia: 302 "Solicitud cancelada."; la fila se borra y B ya no la ve. A puede volver a enviar.
15. Cualquiera de los dos elimina una amistad `aceptada`: 302 "Amistad eliminada."; la fila se borra; ninguno aparece en la lista del otro.
16. Aceptar una ya rechazada, o rechazar una ya aceptada, o eliminar una pendiente: 409 `solicitud_no_pendiente`, sin cambios.
17. Con 20 pendientes enviadas, la solicitud 21 responde 409 `tope_solicitudes`. Con 50 amigos, enviar responde 409 `tope_amigos`; aceptar con 50 propios, 409 `tope_amigos`; aceptar cuando quien envió ya llegó a 50, 409 `tope_amigos_otra_persona`.
18. Eliminar a un amigo **no** saca a esa persona de un equipo ya inscripto (ver 37).
19. `/amigos` y sus mensajes muestran solo apodos: la respuesta HTML a un tercero con sesión no contiene el código, el correo ni el número de usuario de A ni de B; la página de A no contiene el correo de B ni el código de B.

### Amistades (seguridad y abuso)

20. **Objeto ajeno:** C (ni A ni B) hace `POST /amigos/solicitudes/{id de A→B}/aceptar`, `rechazar`, `cancelar` y `POST /amigos/{id}/eliminar`: las cuatro devuelven **404** con el mismo cuerpo que con un número inexistente (`999999999`), y la fila no cambia.
21. A (solicitante) intenta `aceptar` y `rechazar` su propia solicitud: 403 `sin_permiso`, sin cambios. B (destinatario) intenta `cancelar`: 403 `sin_permiso`, sin cambios.
22. Número no entero o negativo (`abc`, `-1`, `0`, `1.5`) en `{amistad}`: 404.
23. **Asignación masiva:** un POST de envío que incluye `solicitante_id`, `destinatario_id`, `estado=aceptada` y `respondida_en` crea una fila `pendiente` con los valores correctos y no usa los campos extra.
24. **Límite de envíos:** el pedido 11 de la hora por la misma cuenta devuelve 429 con `Retry-After` y no crea filas; cuenta también pedidos con apodo inválido; otra cuenta no queda afectada. Con 30 pedidos simultáneos pasan exactamente 10 al paso siguiente.
25. **Límite de acciones:** la acción 61 de la hora (sumando aceptar, rechazar, cancelar y eliminar) devuelve 429; las anteriores funcionaban.
26. Un pedido sin `_token` devuelve 419 y **no** suma en ningún contador.
27. **Concurrencia:** A→B y B→A enviados a la vez dejan **una sola fila** y exactamente una de las dos respuestas es 409 `solicitud_recibida`. Dos pedidos A→B simultáneos dejan una fila y dos respuestas 302 de éxito.
28. **Concurrencia de topes:** con una cuenta en 49 amigos y dos solicitudes pendientes de personas distintas aceptadas a la vez, termina con **exactamente 50** amigos y un 409 `tope_amigos`. Lo mismo con 19 pendientes enviadas y dos envíos simultáneos: termina con 20 y un 409.
29. `<script>alert(1)</script>` como apodo de un usuario aparece escapado en `/amigos`, sin ejecutarse como HTML.
30. Con la base caída, las rutas devuelven 503 con el mensaje fijo, sin texto de excepción.

### Inscripción (funcionales)

31. Sin sesión: `GET /torneos/{slug}/inscripcion` y `GET /mis-inscripciones` dan 302 a `/ingreso`; el POST sin `_token` da 419; con `_token` y sin sesión, 302 a `/ingreso`. Un `slug` inexistente con sesión: 404.
32. Torneo **individual** abierto (titulares 1, cupo 16): `GET` muestra `data-estado="abierta"` y un formulario **sin** campo de nombre ni de integrantes. El `POST` válido (reglamento vigente, `acepta_reglamento=1`, `clave_envio` UUID) devuelve 302 con "Inscripción confirmada. Tu equipo ya tiene lugar en el torneo."; queda una inscripción `activa` y un integrante `capitan`. El `GET` posterior muestra `data-estado="inscripto"`.
33. Torneo de equipo **3 contra 3** con suplente: capitán + 2 amigos aceptados + suplente amigo, nombre "Los Ficticios": 302 de éxito; hay 4 integrantes con roles `capitan`, `titular`, `titular`, `suplente`; el público ve en la ficha el nombre y los apodos.
34. Tamaño: en 3 contra 3, con 1 amigo (faltan), con 3 amigos (sobran) o sin `integrantes[]`: 302 `integrantes_cantidad` con el N correcto (2), sin crear nada. Más de 10 elementos: mismo error y **ninguna consulta de inscripción** en la base (se puede comprobar con el contador de consultas de la prueba).
35. Individual con `integrantes[]` o `nombre_equipo` enviados: se ignoran y la inscripción se crea con un solo integrante y `nombre_equipo` nulo.
36. Suplente: con torneo sin `permite_suplente`, 302 `suplente_no_permitido`. Con suplente repetido entre los titulares, 302 `integrante_repetido`. Capitán incluido en `integrantes[]`: 302 `integrante_propio`.
37. Un elegido **que no es amigo** (sin fila, o con fila `pendiente` o `rechazada`) y un número de usuario **inexistente**: ambos 409 `no_es_amigo` con el mismo texto; no se crea inscripción. Un amigo eliminado después de inscribirse **sigue** en su equipo.
38. Nombre: 2 caracteres o 41, con `<`, o vacío: 302 `nombre_invalido`. "  Rayo   Veloz " se guarda como "Rayo Veloz".
39. Nombre repetido en el mismo torneo, aunque con otras mayúsculas ("RAYO veloz"): 409 `nombre_repetido`. El mismo nombre en **otro** torneo se acepta. Después de la baja del primero, el nombre se puede reutilizar.
40. Un integrante ya inscripto en otro equipo activo del mismo torneo: 409 `integrante_ocupado`, con el apodo de ese amigo; no se crea nada (ni inscripción ni integrantes parciales). El capitán que ya está inscripto y vuelve a enviar con **otra** `clave_envio`: 409 `capitan_ya_inscripto`. Un capitán que ya es **integrante** de otro equipo del torneo: 409 `capitan_ya_inscripto`.
41. Cierre: con `cierre_inscripcion` = 2 s en el futuro, `POST` acepta; con el reloj exactamente en el cierre, 409 `inscripciones_cerradas`; con cierre vacío, 409 `inscripcion_no_habilitada`. El `GET` en esos estados muestra `data-estado` `cerrada` / `no_habilitada` y **no** muestra formulario.
42. Cupo: con `cupo_equipos` = 2 y dos inscripciones activas, la tercera da 409 `cupo_completo`; con una dada de baja, la tercera se acepta. El `GET` con cupo lleno muestra `data-estado="cupo_completo"`. Un torneo sin cupo acepta más de 256 inscripciones de prueba sin error por cupo.
43. Reglamento: con `reglamento_version` distinta de la vigente, 409 `reglamento_cambiado`; sin `acepta_reglamento`, 302 `reglamento_sin_aceptar`; en un torneo sin reglamento vigente, 409 `sin_reglamento`. La inscripción creada guarda el `reglamento_id` vigente y el momento de aceptación.
44. Prioridad de errores 409 del paso 8 a 14 (6.1 y 8.2): con torneo cerrado **y** lleno, responde `inscripciones_cerradas`; lleno y con nombre repetido, `cupo_completo`; con no-amigo y nombre repetido, `no_es_amigo`.
45. Un `clave_envio` ausente, vacío o que no es UUID v4: 302 `clave_invalida`. Un campo extra (`capitan_id`, `estado=baja`, `rol`, `torneo_id` de otro torneo) **no** cambia el resultado: el capitán es la sesión, el torneo es el de la ruta y el estado es `activa`.
46. Un `POST` con `_token` válido que supera 10 pedidos por hora de la misma cuenta devuelve 429 con `Retry-After` y no crea nada; cuenta los inválidos; un 419 no suma.
47. Un administrador se inscribe como cualquier jugador y no obtiene permisos distintos (por ejemplo, no puede dar de baja equipos ajenos: ver 55).

### Inscripción: idempotencia y concurrencia

48. **Doble envío:** dos `POST` con el mismo `clave_envio` y el mismo capitán, secuenciales o simultáneos, dejan **una** inscripción y **un** juego de integrantes; las dos respuestas son 302 de éxito (la segunda, "Tu inscripción ya estaba registrada."). Con cupo 1, el doble envío del último lugar no responde `cupo_completo` a quien ya lo ocupó.
49. **Último lugar:** con `cupo_equipos` = 1 y 8 capitanes distintos enviando a la vez, termina con **exactamente una** inscripción activa; los otros 7 reciben 409 `cupo_completo`. Con cupo N y 3N capitanes simultáneos, **exactamente N** activas.
50. **Mismo amigo en dos equipos:** dos capitanes eligen a la vez al mismo amigo (amigo de los dos): exactamente una inscripción se crea; la otra recibe 409 `integrante_ocupado` y **no deja filas parciales**.
51. **Mismo nombre a la vez:** dos capitanes envían el mismo nombre a la vez: una sola activa; la otra, 409 `nombre_repetido`.
    **Baja contra alta:** con cupo 1 lleno, una baja y una nueva inscripción simultáneas terminan en un estado coherente: nunca hay más de 1 activa, y la nueva inscripción se acepta si se ejecutó después de la baja.
52. **Sin interbloqueos ni 500:** en las pruebas de 48 a 51 ninguna respuesta es 500; si hay 503 `ocupado`, lleva `Retry-After: 5` y no deja datos parciales. Una violación de unicidad forzada (insertar directo en la base) se traduce a un error de negocio, no a 500.

### Baja y consulta

53. El capitán da de baja con `confirmar=1`: 302 "Inscripción dada de baja. El lugar quedó libre."; la inscripción queda `baja` con `baja_en`; **no hay integrantes** de esa inscripción; el cupo se libera; los integrantes pueden inscribirse en otro equipo; `GET /mis-inscripciones` la muestra como `baja`.
54. Baja repetida por el capitán: 302 "La inscripción ya estaba dada de baja." sin cambios. Sin `confirmar`: 302 `confirmacion_requerida` y no cambia.
55. Un titular o suplente intenta la baja: 403 `sin_permiso`; no cambia. **Una tercera persona** (incluido el administrador): **404**, igual que con un número inexistente; no cambia.
56. Con `fecha_inicio` ya alcanzada (reloj controlado): 409 `torneo_comenzado`, sin cambios.
57. Una baja después del cierre se permite si el torneo no comenzó; el lugar **no** puede ser ocupado por otra inscripción (el cierre sigue vigente).
58. `GET /mis-inscripciones`: lista solo las inscripciones propias (como capitán o integrante), incluidas las dadas de baja; **no** muestra las de otras cuentas ni apodos fuera del propio equipo.
59. `GET /torneos/{slug}` sin sesión muestra el estado, el cupo ("N de M equipos inscriptos" o la forma sin cupo) y la lista de equipos activos con nombre y apodos; no muestra correo ni número de usuario; un nombre de equipo con `<b>x</b>` aparece escapado; las inscripciones dadas de baja no aparecen ni cuentan. Sigue mostrando el reglamento como antes (los criterios de `reglamentos-y-asistente.md` siguen valiendo).
60. Los tres torneos existentes quedan con los valores de la sección 11 después de migrar, sin modificar reglamentos ni artículos; correr la migración dos veces no cambia nada.

### Datos, logs y restricciones de la base

61. Restricciones: insertar directo en la base una amistad de una cuenta consigo misma, un estado inválido, dos filas del mismo par (en los dos sentidos), una inscripción con `estado='baja'` sin `baja_en`, un `nombre_clave` duplicado entre activas del mismo torneo (y lo mismo permitido si una está en `baja`), un integrante repetido en el mismo torneo, dos capitanes o dos suplentes en una inscripción, un `reglamento_id` de otro torneo y un `codigo_amigo` con formato inválido o repetido: **todos fallan** con error de la base.
62. Logs: tras ejecutar los casos de éxito y error anteriores, cada línea es JSON válido y los eventos nuevos solo llevan los campos permitidos (12.2). Ningún log contiene: apodos ni códigos de amigo (tampoco los escritos al enviar una solicitud), nombres de equipo, correos, la IP, `clave_envio`, texto de excepciones ni el número de usuario de otra persona. Los eventos de bloqueo llevan `resultado: bloqueado` y `motivo: limite_usuario`.
63. Ninguna respuesta de estas rutas contiene el correo, el hash ni la fecha de nacimiento de nadie.
64. Con la base caída, las rutas de la sección 3 devuelven 503 con el mensaje fijo y sin texto de excepción.

### En el sitio publicado (pruebas manuales a cargo de la persona responsable y de la conversación principal)

65. Con las dos cuentas de jugador de prueba: se envían solicitudes por apodo, se aceptan y se inscribe un equipo en el torneo 2 contra 2 (Q2, aceptado por D-097); se ve el cupo completo y la baja libera el lugar.
66. Se anota el tiempo de una inscripción (con el bloqueo) y de una solicitud en el sitio publicado.

### Búsqueda por apodo (D-095)

67. Con "Jugador Ficticio" (cuenta B) y "Jugadora Ficticia" (cuenta C) registrados, A envía `apodo=jugador ficticio`: la solicitud queda dirigida a B y no a C; hay una sola fila. Con un apodo que existe solo en otra cuenta con otra escritura ("JUGADOR FICTICIO"), el resultado es el mismo.
68. (Q10, resuelta) `apodo=Jugador Ficticío` (con tilde distinta) da `apodo_inexistente`.
69. El apodo escrito en el formulario no aparece en ningún log ni en ninguna tabla; con `apodo_inexistente` no se crea ninguna fila; el mensaje y el código de `apodo_inexistente` son idénticos para un apodo que nunca existió y para uno cuya cuenta se borró.

### Código de amigo como alternativa (D-096)

70. `GET /amigos` muestra el código propio; una segunda carga muestra **el mismo** código; dos cuentas distintas tienen códigos distintos. Solo se genera al primer uso: la fila de una cuenta recién registrada tiene `codigo_amigo` nulo hasta entonces.
71. A envía una solicitud con `codigo` = el de B: 302 "Solicitud enviada."; queda una fila `pendiente`, igual que por apodo. El código se acepta en minúsculas, con espacios en los extremos y con guion en el medio (`k7m2-xq9r`).
72. Código vacío junto a apodo vacío, o `apodo` y `codigo` con contenido a la vez: 302 `destino_invalido` y no se crea nada.
73. Código de 7 o 9 caracteres o con `0`, `O`, `1` o `I`: 302 `codigo_invalido`. Código bien formado inexistente: 302 `codigo_inexistente`. Código propio: 302 `codigo_propio`. En ningún caso se crea una fila.
74. Mismo resultado por apodo y por código: A→B por apodo y luego A→B por código dejan **una sola fila**; las reglas (ya amigos, solicitud recibida, topes, rechazo oculto) responden igual que por apodo.
75. El código y el apodo de B se ven como "solo el apodo": la respuesta de un envío por código no contiene el código, el correo ni el número de usuario de B; la página de A no muestra el código de nadie más que el propio.
76. Concurrencia: dos cuentas que abren `/amigos` por primera vez a la vez obtienen códigos distintos; una colisión forzada de código (insertar directo uno ya usado) hace que se genere otro, sin 500.
77. Límite: los pedidos por `codigo` y por `apodo` suman en el mismo tope de 10 envíos por hora por cuenta (criterio 24).
78. Ningún log, tabla de otra cuenta ni respuesta a un tercero contiene el código; el código escrito no se guarda.
79. Con `codigo_amigo` nulo en una cuenta, esa cuenta **sí** puede ser encontrada por apodo y el código de otra no la encuentra; encontrarla por código exige que ya haya abierto `/amigos` (supuesto a validar: aviso en pantalla "Pedile que abra la sección Amigos para ver su código").

### Rechazo con reintento (D-097, Q3)

80. B rechaza la solicitud de A. Con el reloj 1 hora y 1 segundo después, A envía de nuevo a B: 302 "Solicitud enviada."; la fila pasa a `pendiente` en el mismo sentido (A→B), `respondida_en` nulo, y B la ve en "Recibidas". A no recibió ningún aviso del rechazo antes.
81. Borde: a los 59 minutos y 59 segundos del rechazo el reintento responde igual "Solicitud enviada." pero la fila **sigue** `rechazada`; a exactamente 60 minutos 0 segundos pasa a `pendiente`.
82. B (quien rechazó) envía una solicitud a A en cualquier momento, incluso 1 segundo después del rechazo: 302 "Solicitud enviada."; la fila pasa a `pendiente` con B como solicitante y A como destinatario.
83. El reintento de 80 cuenta en el tope de 20 pendientes (con 20 pendientes responde 409 `tope_solicitudes` y la fila sigue `rechazada`) y en el límite de 10 envíos por hora. Si B rechaza de nuevo, el ciclo se repite desde el nuevo `respondida_en`.

### Bloqueos (D-097, Q3)

84. B tiene una solicitud pendiente recibida de A y la bloquea (R-AI-12): 302 "Usuario bloqueado. No se enterará."; hay una fila en `bloqueos` (B→A) y **ninguna** fila de amistad entre ambos; A no recibe ningún aviso; B ve a A (solo el apodo) en "Bloqueados" con el botón "Desbloquear".
85. A y B son amigos y cualquiera de los dos bloquea al otro (R-AI-13): la amistad se borra y queda el bloqueo en una sola dirección. Si estaban en el mismo equipo inscripto, **siguen** en él (la inscripción y los integrantes no cambian).
86. Al bloquear se borran las filas entre las dos cuentas en cualquier estado y sentido (pendiente, rechazada, aceptada); no queda ninguna.
87. A, bloqueada por B, envía una solicitud a B por apodo y por código: la respuesta es **idéntica** a la de un envío normal (302 a `/amigos`, "Solicitud enviada.", mismo HTML salvo el token y la hora) y no se crea ninguna fila; compararla con la respuesta de A cuando B la había rechazado hace menos de 1 hora: las dos son indistinguibles. A no ve nada en "Enviadas".
88. B (quien bloqueó) envía una solicitud a A: 409 `bloqueaste_a_esa_persona` con el mensaje de 8.1, y no se crea nada.
89. Un capitán C incluye en `integrantes[]` a una persona con la que tiene un bloqueo en cualquier sentido: 409 `no_es_amigo`, con el mismo texto que para un no amigo. Aunque se inserte una amistad `aceptada` directamente en la base junto con el bloqueo, el resultado es el mismo.
90. B desbloquea a A (R-AI-14): 302 "Usuario desbloqueado."; el bloqueo se borra; **no** vuelve la amistad ni ninguna solicitud; A puede volver a enviar y se crea una solicitud normal. Desbloquear dos veces, o un bloqueo de otra persona, responde 404.
91. Permisos: el solicitante intenta bloquear desde R-AI-12 su propia solicitud enviada: 403 `sin_permiso`; una tercera persona en R-AI-12 o R-AI-13: 404 igual que un número inexistente; R-AI-12 sobre una solicitud ya rechazada: 409 `solicitud_no_pendiente`; R-AI-13 sobre una amistad no aceptada: 409 `solicitud_no_pendiente`.
92. Tope: con 100 bloqueados, el 101 responde 409 `tope_bloqueos` y no cambia nada. Con 99 y dos bloqueos simultáneos de personas distintas, termina con **exactamente 100** y un 409.
93. Privacidad: la persona bloqueada no tiene ninguna página, mensaje ni dato que le muestre el bloqueo (ni A ni su HTML contienen "bloque" salvo en su propio formulario de bloqueos, si bloqueó a alguien). La lista de bloqueados de B muestra solo apodos, nunca correo, código ni número. Ningún log contiene a quién se bloqueó.
94. Concurrencia: A→B (envío) y B bloquea a A al mismo tiempo, repetido 20 veces: **nunca** queda una fila de amistad entre ellos al terminar si el bloqueo existe, y ninguna respuesta es 500. Dos bloqueos mutuos simultáneos entre amigos (A→B y B→A, repetido 20 veces): nunca hay un 500 ni queda una fila de amistad entre ellos; queda **al menos una** fila de `bloqueos`; y cada respuesta es 302 "Usuario bloqueado." **con** su fila de `bloqueos` guardada, o 404 (la amistad ya no existía cuando su pedido la leyó, como en 7.2) **sin** fila de `bloqueos`. Si los dos esperaron el bloqueo de filas, pueden quedar las dos filas.

### Salida del equipo (D-097, Q5)

95. En un torneo 3 contra 3 con suplente, el suplente sale con `confirmar=1`: 302 "Saliste del equipo."; se borra solo su fila de `integrantes`; la inscripción sigue `activa`; el cupo no cambia; el nombre sigue ocupado; la ficha pública deja de mostrarlo; el equipo conserva capitán y titulares.
96. En un torneo 3 contra 3 **sin suplente en el equipo**, un titular sale con `confirmar=1`: 302 con el aviso de baja ("Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre."); la inscripción pasa a `baja` y el cupo se libera (cambio del 7/12; ver 112). Con suplente, ver 107.
97. El capitán intenta salir: 403 `sin_permiso`; sin cambios.
98. En un torneo 2 contra 2, cualquier integrante no capitán (titular o suplente) que sale con `confirmar=1` recibe 302 "Saliste del equipo." si hay suplente o, si es un titular sin suplente, el aviso de baja (ver 112 y 113). Solo el capitán no puede salir (403 `sin_permiso`). Sin 409 `salida_no_permitida`. En individual no hay integrantes distintos del capitán (supuesto, sin caso que probar).
99. Con `fecha_inicio` ya alcanzada (reloj controlado): 409 `torneo_comenzado`. Antes de esa hora y después del cierre de inscripción, la salida se permite.
100. Sin `confirmar`: 302 `confirmacion_requerida`. Una tercera persona, una persona que ya salió o una inscripción dada de baja: 404 idéntico al de un número inexistente; repetir la salida da 404.
101. Concurrencia: en un equipo 3 contra 3 con suplente, el suplente sale dos veces a la vez: una sola salida (la otra 404). Con dos titulares que intentan salir a la vez y **un solo suplente**: se aplican en serie; el primero sale y el suplente asciende, y el segundo sale sin suplente, así que la inscripción pasa a `baja` (ver 108). Ninguna respuesta es 409 ni 500. Una salida del suplente contra una baja del capitán simultáneas dejan un estado coherente (nunca un equipo activo con menos titulares) y ninguna respuesta es 500.
102. Quien salió puede inscribirse en otro equipo del mismo torneo si hay cierre abierto y cupo (RN-AI-16); `GET /mis-inscripciones` ya no muestra esa inscripción para esa persona.
103. La salida comparte con las bajas el tope de 20 por hora por cuenta: la acción 21 devuelve 429 con `Retry-After`; un 419 no suma.

### Datos, logs y base (D-097)

104. Logs: los eventos `amistad.bloquear`, `amistad.desbloquear` e `inscripcion.salir` son JSON válido con solo los campos de 12.2; ninguno contiene apodos, códigos, números de otras personas ni quién bloqueó a quién. El envío a quien bloqueó registra `motivo: destino_no_acepta` solo en el log y la respuesta no cambia.
105. Restricciones de `bloqueos`: insertar directo una cuenta bloqueándose a sí misma o dos veces el mismo par en la misma dirección falla; el par en sentido contrario se acepta.
106. Torneos: tras migrar, `duelo-dupla-2v2` existe con `titulares_por_equipo` 2, sin suplente, cupo 1, cierre 2027-06-05 00:00 (hora de Argentina) y un reglamento vigente de 8 a 10 artículos; los otros tres torneos y sus reglamentos no cambian; correr la migración dos veces no cambia nada (criterio 60).

### Salida con ascenso del suplente (D-097, Q11)

107. En un 3 contra 3 con suplente, un titular sale con `confirmar=1`: 302 "Saliste del equipo."; se borra su fila de `integrantes`; la fila del suplente pasa a `titular` en la misma operación; el equipo queda con 3 titulares (capitán y 2 más) y sin suplente; la inscripción sigue `activa` y el cupo no cambia.
108. Dos titulares salen a la vez con un solo suplente (3 contra 3): se aplican en serie. El primero sale, el suplente asciende y el equipo queda con 3 titulares (302 "Saliste del equipo."). El segundo sale sin suplente: 302 con el aviso de baja; la inscripción queda en `baja` y el cupo se libera. Ninguna respuesta es 409 ni 500, y nunca hay un equipo `activa` con menos de 3 titulares.
109. Si falla algo a mitad (la prueba fuerza un error entre el borrado y el ascenso), no queda ningún cambio: ni borrado ni ascenso (todo o nada).
110. Después del ascenso no se puede sumar otro suplente (el equipo no se edita) y `GET /mis-inscripciones` y la ficha pública muestran al ascendido con rol `titular`.
111. El capitán sigue sin poder salir (403 `sin_permiso`) aunque haya suplente. Un titular que sale de un equipo con suplente en un torneo 2 contra 2 (armado en la prueba) recibe 302 "Saliste del equipo." y el suplente pasa a titular; no hay 409 `salida_no_permitida` (cambio del 7/12, ver 113).
112. (Cambio del 7/12, red-team.) 2 contra 2 **sin suplente**: un titular sale con `confirmar=1`: 302 con el aviso de baja ("Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre."). La inscripción queda `baja` con `baja_en`, se borran todas las filas de `integrantes` del equipo y el cupo se libera: otro equipo del mismo torneo puede inscribirse (si hay cierre abierto). Verificar: el capitán ve su equipo en `GET /mis-inscripciones` con estado `baja`; la persona que salió y el titular que quedó sin fila en `integrantes` **no** lo ven en su lista y pueden inscribirse en otro equipo del mismo torneo.
113. (Cambio del 7/12, red-team.) 2 contra 2 **con suplente** (armado en la prueba; el torneo `duelo-dupla-2v2` real no tiene suplente, criterio 106): sale el suplente con `confirmar=1`: 302 "Saliste del equipo."; se borra su fila; la inscripción sigue `activa` y el cupo no cambia.
114. (Cambio del 7/12, red-team.) Quien salió de un equipo puede inscribirse en otro equipo del mismo torneo si hay cierre abierto y cupo (RN-AI-16); `GET /mis-inscripciones` muestra la nueva inscripción y no el equipo que dejó (su fila de `integrantes` se borró).

### Tope de pendientes recibidas (RN-AI-31; agregado el 7/12 por hallazgo del red-team; aprobado por la persona responsable)

115. Con B con 50 solicitudes pendientes recibidas, el siguiente envío de A a B (por apodo o por código) responde 409 `tope_recibidas_otra_persona` con el mensaje de 8.1, y no se crea fila ni cambia ninguna otra.
116. Con B en 50 pendientes recibidas, B acepta o rechaza una de ellas: 302 de éxito; después, el envío de C a B responde 302 "Solicitud enviada." y crea la pendiente.
117. Con B en 50 pendientes recibidas y B bloqueó a A (RN-AI-26): A envía a B y recibe 302 "Solicitud enviada.", igual que en un envío normal; no se crea fila. Con B en 50 pendientes recibidas y sin bloqueo entre ambas, el envío de A responde 409 `tope_recibidas_otra_persona` (criterio 115). Si A es la que bloqueó a B, responde 409 `bloqueaste_a_esa_persona` y no el tope.
118. Concurrencia del tope: con B en 49 pendientes recibidas y dos envíos simultáneos de personas distintas (C y D), termina con **exactamente 50** pendientes recibidas y una de las dos respuestas es 409 `tope_recibidas_otra_persona`. El log `amistad.enviar` del fallido tiene `resultado: rechazado` y `motivo: tope_recibidas_otra_persona`, y no contiene el número de B.

### Cupo completo en la ficha y en la inscripción (cambio del 8/12)

119. Torneo de prueba con `cupo_equipos` = 2, plazo abierto y dos inscripciones activas: `GET /torneos/{slug}` sin sesión muestra "Cupo completo", no muestra "Inscripciones abiertas hasta" y la línea de cupo dice "2 de 2 equipos inscriptos" (en individual, "participantes").
120. Mismo torneo, con sesión: una cuenta no inscripta no ve "Inscribirme" ni "Ver mi inscripción"; una de las dos inscriptas ve "Ver mi inscripción" y no ve "Inscribirme". Sin sesión, la ficha no muestra ningún botón de inscripción ni el enlace a `/ingreso`.
121. Mismo torneo: se da de baja una inscripción (302 "Inscripción dada de baja. El lugar quedó libre."). La ficha vuelve a mostrar "Inscripciones abiertas hasta dd/mm/aaaa HH:mm (hora de Argentina)" y una cuenta no inscripta vuelve a ver "Inscribirme".
122. Mismo torneo con cupo lleno: `GET /torneos/{slug}/inscripcion` de una cuenta no inscripta responde 200 con el subtítulo "Cupo completo" (h2) y el título principal "Inscripción: <nombre del torneo>" (h1), `data-estado="cupo_completo"` y sin formulario. Con un lugar libre, el mismo GET muestra el subtítulo "Inscripciones abiertas" y el formulario (`data-estado="abierta"`).
123. Mismo torneo con cupo lleno: una cuenta inscripta ve `data-estado="inscripto"` y no el subtítulo "Cupo completo" (el orden de prioridad de 8.2 no cambia).
124. Con cupo lleno, un POST válido de una cuenta no inscripta responde 409 `cupo_completo` con el mensaje de 8.2 y no cambia nada (sin cambio respecto de antes).
125. Plazo cerrado con cupo lleno: la ficha muestra "Inscripciones cerradas", no "Cupo completo". Torneo sin `cupo_equipos` con más de 256 inscripciones de prueba: la ficha nunca muestra "Cupo completo".

### Mejoras de interfaz del 8/12 (sección 18)

Íconos con explicación (mejora 1)

126. Con JavaScript, `/ingreso` muestra junto a la contraseña un botón con ícono y nombre accesible "Mostrar contraseña"; al pulsarlo el campo pasa a texto y el nombre a "Ocultar contraseña". `/registro` tiene dos botones: "Mostrar contraseña" y "Mostrar la repetición de la contraseña". Al enviar el formulario o volver con "atrás", los campos quedan ocultos.
127. Sin JavaScript, `/registro` e `/ingreso` no muestran el botón, los campos son contraseñas comunes y el envío funciona como antes.
128. En `/amigos` con al menos un amigo (abriendo el desplegable), cada fila tiene dos controles con ícono y nombres "Eliminar a <apodo> de tus amigos" y "Bloquear a <apodo>". No hay en esa lista botones de solo texto "Eliminar amistad" ni "Bloquear".
129. Al pasar el ratón por cada uno de los tres tipos de ícono (contraseña, eliminar, bloquear) se ve el texto de RI-08. Llegando con Tab, **sin usar el ratón**, se ve el mismo texto. En el teléfono (o con emulación táctil), tocar el ícono lo muestra.
130. El texto desaparece al salir puntero y foco; con Escape se oculta sin perder el foco; en 320 px de ancho no se corta ni tapa el control.
131. Cada ícono se alcanza con Tab en orden lógico y se activa con Enter y con Espacio. El área táctil mide al menos 44 × 44 px (D8-8).
132. Revisión del HTML y prueba con un lector de pantalla: los SVG llevan `aria-hidden="true"`; el nombre es texto real (no solo `title`); el lector anuncia el nombre una sola vez (el tooltip no se repite).
133. Sin dependencias nuevas: no cambian `composer.json` ni `package.json`, no hay fuentes ni imágenes de íconos externas y el navegador no hace pedidos a otro dominio al cargar esas páginas.

Confirmación (mejora 2)

134. Con un amigo ficticio "Jugador Ficticio", pulsar su ícono de eliminar muestra el cartel "¿Eliminar a Jugador Ficticio?" con los botones "Sí" y "No" (RI-14), sin texto explicativo. El cartel entra desde la derecha y tapa solo su fila. **No se envía ningún pedido** y la amistad sigue en la base.
135. En ese cartel, el botón con nombre accesible "Sí, eliminar a Jugador Ficticio" hace el POST y responde 302 a `/amigos` con "Amistad eliminada.". Igual con bloquear: cartel "¿Bloquear a Jugador Ficticio?" (RI-15), y "Sí, bloquear a Jugador Ficticio" responde "Usuario bloqueado. No se enterará."; el apodo aparece en "Personas bloqueadas".
136. Cancelar (el botón "No" con nombre accesible "Cancelar", Escape, o volver a pulsar el ícono) cierra el panel, no hace ningún pedido y deja la amistad intacta. Vale con y sin JavaScript.
137. **Sin JavaScript:** el cartel se abre, se confirma y la acción se ejecuta; la acción **nunca** se ejecuta sin pulsar la confirmación. El HTML no contiene `onclick`, `confirm(` ni formularios de eliminar o bloquear fuera de un cartel.
138. Escapado: con un usuario cuyo apodo es `<script>alert(1)</script>` (criterio 29) y otro con `"`, `'` y `&`, el título, el texto, el nombre accesible y el botón del cartel muestran el apodo escapado: no se ejecuta nada y ningún atributo se rompe.
139. Con dos amigos A y B, el cartel de A nombra solo a A y su formulario apunta a la amistad de A (idem B). Confirmar en A no cambia la amistad con B.
140. Doble clic en "Sí, eliminar" no duplica la operación y no da 500 (7.2). Un POST de un tercero sigue dando 404 (criterio 20) y sin `_token`, 419.
141. Las respuestas del servidor y los logs de eliminar y bloquear son idénticos a los de antes (criterios 9 a 20 y 85 no cambian).

Lista desplegable (mejora 3)

142. `GET /amigos` con sesión: el formulario de envío (campos `apodo` y `codigo`) está visible sin abrir nada, y "Mis amigos (N)" es un `details` **cerrado**, con N igual a la cantidad de amigos.
143. Se abre al hacer clic o tocar el ícono o el título, y con Enter o Espacio; se cierra igual; sin JavaScript funciona igual. Abierto, muestra las filas con sus controles.
144. Las filas de amigos están en el HTML de la respuesta (sin pedidos posteriores): los criterios 3, 9, 19 y 29 pasan leyendo ese HTML.
145. Con 0 amigos, el desplegable "Mis amigos (0)" existe y, abierto, dice "Todavía no tenés amigos agregados.".
146. "Solicitudes recibidas", "Solicitudes enviadas" y "Personas bloqueadas" están visibles sin abrir ningún desplegable, con sus contadores. Los botones no cambian, salvo "Bloquear" en recibidas (ver 158).
147. Tras enviar una solicitud, eliminar o bloquear (302) y tras un 409, la página carga con el desplegable **cerrado** y el mensaje de éxito o error visible arriba, fuera del desplegable. **Excepción (RI-20):** con JavaScript, tras un 302 de "Sí" en una fila de "Mis amigos", la página vuelve a la misma altura y "Mis amigos" queda abierto; con un 409 o sin JavaScript, queda cerrado como arriba.
148. El `summary` tiene nombre accesible "Mis amigos (N)", el ícono es decorativo, el área táctil mide al menos 44 px de alto y en 320 px no hay desplazamiento horizontal.

Sesión visible (mejora 4)

149. Con sesión, en `/`, `/torneos`, `/torneos/{slug}`, `/amigos`, `/mis-inscripciones`, `/asistente/consentimiento` y las páginas de inscripción, la cabecera muestra arriba a la derecha el apodo de la persona y "Cerrar sesión".
150. Sin sesión, en `/`, `/torneos`, `/torneos/{slug}`, `/registro` e `/ingreso`, muestra "Ingresar" (enlace a `/ingreso`) y no muestra apodo ni "Cerrar sesión".
151. "Cerrar sesión" hace `POST /salida` con `_token`: 302 a `/` con "Cerraste la sesión."; después la cabecera muestra "Ingresar" y la cookie anterior no da acceso (criterio 13 de `sesion.md`). Sin `_token`, 419.
152. Un usuario con apodo `<script>alert(1)</script>` aparece escapado en la cabecera de todas las páginas con sesión.
153. El HTML de la cabecera de A no contiene su correo, su código de amigo ni su número de usuario (ni en texto, ni en `data-`, ni en `value`, ni en `aria-*`). Con dos sesiones distintas, cada una ve solo su apodo.
154. En teléfono (320 y 375 px de ancho): sin desplazamiento horizontal; un apodo de 30 caracteres se recorta con puntos suspensivos y no rompe la cabecera; el bloque sigue arriba a la derecha; "Cerrar sesión" e "Ingresar" miden al menos 44 px de alto y se pueden tocar; los enlaces del menú siguen usables.
155. Con Tab, el bloque de sesión es alcanzable en un orden lógico y "Cerrar sesión" se activa con Enter y Espacio. El apodo se lee como "Sesión iniciada como <apodo>".
156. (Resuelto por la persona responsable, D8-1) En `/estado`, `/reglas-de-uso` y las páginas de error 403, 404, 419, 429, 500 y 503, no aparece el bloque de sesión, la respuesta conserva su código y sus cabeceras, y siguen sin `Set-Cookie` ni consulta a la base.
157. Los enlaces "Amigos" y "Mis inscripciones" siguen apareciendo solo con sesión, y "Administración" solo para el rol `administrador`.

Ampliación del 8/12 (respuestas de la persona responsable a D8-3 y D8-4)

158. En "Solicitudes recibidas", "Bloquear" es un ícono con nombre accesible "Bloquear a <apodo>" y explicación visible al pasar el ratón y al recibir el foco. Al abrirlo aparece el panel "¿Bloquear a <apodo>?" (RI-31) sin enviar nada; "Sí, bloquear a <apodo>" hace `POST /amigos/solicitudes/{id}/bloquear` y responde 302 "Usuario bloqueado. No se enterará."; cerrar con "No" no cambia nada. Con JavaScript desactivado funciona igual. Aceptar y Rechazar no cambian.
159. En el formulario "Enviar una solicitud", el botón es un ícono con nombre accesible "Enviar solicitud" y explicación al pasar el ratón y al recibir el foco; sigue enviando el formulario con Enter en un campo y con clic (criterios 3 y 70 a 79 no cambian), sin panel de confirmación.
160. Cada panel (eliminar y bloquear, en amigos y en recibidas) entra desde la derecha en 0,4 s, tapa solo su fila sin mover la lista, y tiene un botón "No" con nombre accesible "Cancelar" (sin X). Al cerrar con "No" o Escape, sale hacia la derecha en 0,3 s. Con `prefers-reduced-motion: reduce` (emulado en el navegador) no hay animación, ni al abrir ni al cerrar.
161. Al abrir el panel, el foco está en "No". Tab recorre "No" y "Sí"; "No" no es un `submit` (inspección del HTML: es `button type="button"`, enlace o el `summary`). Escape o "No" cierran el panel y el foco vuelve al ícono. Sin JavaScript, "No" cierra igual y la acción no se ejecuta. En 320 px el panel no se sale de la pantalla ni tapa los mensajes.
162. En `/estado`, `/reglas-de-uso` y las páginas de error no aparece el bloque de sesión (criterio 156, resuelto por la persona responsable). Todo botón que antes decía "Salir" y hace `POST /salida` dice ahora "Cerrar sesión" (revisar `/`).

## 15. Ejemplos ficticios

Solicitud correcta (campos del formulario de `POST /amigos/solicitudes`):

```text
apodo=Jugador Ficticio
_token=<TOKEN_CSRF_DE_LA_PAGINA>
```

Respuesta: `302 Location: /amigos`, aviso "Solicitud enviada.".

Inscripción correcta en un torneo 2 contra 2 sin cupo ocupado (campos del formulario de `POST /torneos/duelo-dupla-2v2/inscripcion`):

```text
nombre_equipo=Dupla Ficticia
integrantes[]=42
reglamento_version=1
acepta_reglamento=1
clave_envio=<UUID_V4_GENERADO_POR_EL_SERVIDOR_EN_EL_FORMULARIO>
_token=<TOKEN_CSRF_DE_LA_PAGINA>
```

Respuesta: `302 Location: /torneos/duelo-dupla-2v2/inscripcion`, aviso "Inscripción confirmada. Tu equipo ya tiene lugar en el torneo.". (El `42` es el número de usuario de un amigo ficticio.)

| Pedido | Resultado |
|---|---|
| Enviar `apodo=Ab` (2 caracteres) | 302 a `/amigos`, `data-error="apodo_invalido"`: "Escribí el apodo completo de la persona: de 3 a 30 caracteres." |
| Enviar `codigo=K7M2-XQ9R` (código ficticio de otra cuenta) | 302 a `/amigos`, aviso "Solicitud enviada." |
| Enviar `codigo=ABCDEFG` (7 caracteres) | 302 a `/amigos`, `data-error="codigo_invalido"`: "Escribí el código de amigo: 8 letras y números." |
| Enviar `apodo=Nadie Existe` | 302 a `/amigos`, `data-error="apodo_inexistente"`: "No encontramos a nadie con ese apodo." |
| Aceptar una solicitud ajena (`/amigos/solicitudes/7/aceptar` por una tercera persona) | 404, "La página que buscás no existe." |
| Inscribir con el cupo lleno | 409, `data-error="cupo_completo"`: "El cupo de este torneo se completó." |
| Inscribir con `integrantes[]=999999` (no amigo o inexistente) | 409, `data-error="no_es_amigo"` |
| Repetir el mismo envío con la misma `clave_envio` | 302 a la inscripción: "Tu inscripción ya estaba registrada." |
| Baja de un equipo por quien es titular | 403, `data-error="sin_permiso"`: "Solo el capitán puede dar de baja al equipo." |
| `POST` sin `_token` | 419 |
| Pedido 11 de envío de solicitud en la hora | 429 con `Retry-After` |
| Bloquear a quien me envió una solicitud pendiente (`/amigos/solicitudes/7/bloquear` por el destinatario) | 302 a `/amigos`, aviso "Usuario bloqueado. No se enterará." |
| La persona bloqueada envía una solicitud (`apodo=Jugadora Ficticia`) | 302 a `/amigos`, aviso "Solicitud enviada." (igual que un envío normal; no se crea nada) |
| Salir del equipo siendo suplente en un 3 contra 3 (`/inscripciones/12/salir`, `confirmar=1`) | 302 a `/mis-inscripciones`, aviso "Saliste del equipo." |
| Salir siendo titular en un equipo sin suplente (cambio del 7/12) | 302 a `/mis-inscripciones`, aviso "Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre."; la inscripción pasa a `baja` |
| Salir siendo titular en un equipo con suplente | 302 a `/mis-inscripciones`, aviso "Saliste del equipo."; el suplente pasa a titular |

## 16. Qué hay que revisar si el contrato cambia

| Si cambia | Revisar |
|---|---|
| Q1 (identificación; D-095 y D-096) | Si se quita otra vez el código: RN-AI-02, 5.1, 8.1, 9, 12.1 y criterios 2, 19, 61, 62 y 70 a 79; `sesion.md` (tabla de usuarios) |
| Q9 y Q10 (espacios y tildes del apodo; resueltas) | RN-AI-01, 8.1, criterios 4 y 68; `sesion.md` sección 4 y criterios 32, 33 y 33a |
| Q2 (valores y cuarto torneo) | Sección 11, 14 (criterios 60 y 65), migración de datos y `reglamentos-y-asistente.md` 2.2 |
| Q3 (rechazo, reintento y bloqueos; D-097) | 4.1 (RN-AI-05 y 07), 4.3 (RN-AI-24 a 26, 29 y 30), 5.2, 5.6, 6.2, 7.2, 8.1, 9, 10, 12 y criterios 11, 12, 13, 16 y 80 a 94 y 104 a 105 |
| Q4 (baja conserva o borra) | 5.3, 5.5, 8.2 y criterios 53, 54, 58 |
| Q5 y Q11 (salida del integrante; D-097) y cambio del 7/12 (red-team) | 1.2, 4.3 (RN-AI-27 y 28), 6.1, 7.4, 8.2 (R-AI-15), 10 y criterios 95 a 114 |
| Q6 (apodos públicos) | 8.3, 12.1 y criterio 59 |
| Q7 y topes | 4.1 (RN-AI-08), 8.1, 10 y criterios 17, 24, 25, 46 |
| Q8 (cierre y baja) | 4.2 (RN-AI-18, 22), 11 y criterios 41, 56 |
| Mejoras de interfaz del 8/12 (sección 18) | Vistas y estilos de `/amigos`, `/registro`, `/ingreso` y la cabecera común; `mostrar-contrasena.js`; criterios 126 a 162; nota en `sesion.md` sección 1 |

## 17. Cambios respecto de la versión anterior (D-097, 7 de diciembre de 2026)

| Tema | Antes | Ahora |
|---|---|---|
| Torneos de ejemplo (Q2) | Cuarto torneo "opcional, a decidir" | Aceptado: `duelo-dupla-2v2` con su reglamento nuevo (criterio 106) |
| Rechazo (Q3) | El solicitante no podía insistir nunca | Puede reintentar tras 1 hora (RN-AI-05 y 07; criterios 12 y 80 a 83); quien rechazó puede enviar en cualquier momento |
| Bloqueo (Q3, nuevo) | No entraba | Tabla `bloqueos` (5.6), rutas R-AI-12 a 14, RN-AI-24 a 26, 29 y 30, errores `bloqueaste_a_esa_persona` y `tope_bloqueos`, criterios 84 a 94 y 104 a 105 |
| Baja (Q4) | Propuesta | Aceptada, sin cambios de texto |
| Salida del equipo (Q5 y Q11; cambio del 7/12 por red-team) | Nadie salía | Cualquier integrante no capitán puede salir siempre antes del inicio. Si sale el suplente, solo se borra su fila. Si sale un titular con suplente, el suplente asciende. Si sale un titular sin suplente, la inscripción pasa a `baja` y se libera el cupo: R-AI-15, RN-AI-27 y 28, criterios 95 a 114 |
| Visibilidad, topes, cierre (Q6 a Q8) | Propuestas | Aceptadas, sin cambios de reglas |
| Límites | 60 acciones y 20 bajas por hora | 60 incluye bloquear y desbloquear; 20 incluye bajas y salidas |
| Envío (6.2) | Bloquea solo la fila de quien envía | Bloquea las dos filas en orden ascendente |
| Bloqueos mutuos simultáneos (6.2 y criterio 94) | Decía que quedaban las dos filas de `bloqueos`, lo que chocaba con el 404 de 7.2 | Decisión de la persona responsable (D-097): el primero guarda su fila y borra la amistad; el segundo recibe 404 sin fila si ya no ve la amistad; si ambos esperaron el bloqueo de filas, pueden quedar las dos. Criterio 94: nunca 500 ni amistad restante, al menos una fila, y cada respuesta es 302 con su fila o 404 sin fila |
| Q11, tope de 100 bloqueados y límite de "Enviadas" | | Resueltos por la persona responsable el 7/12 (D-097); el límite conocido está en la sección 10 |

## 18. Mejoras de interfaz del 8 de diciembre de 2026

Pedidas por la persona responsable el 8/12 como aprobadas; este contrato sigue como propuesta. Son cambios de pantalla: **no cambian rutas, métodos, permisos, campos, respuestas, mensajes del servidor ni logs** (R-AI-06, R-AI-13 y `POST /salida` quedan como están). Los criterios 126 a 162 están en la sección 14 (final). Las dudas y sus respuestas, en 18.6.

### 18.1 Reglas comunes

| ID | Regla |
|---|---|
| RI-01 | Los íconos son **SVG dentro de la página** (en el parcial de íconos existente o en línea). Sin bibliotecas, fuentes de íconos, imágenes externas ni pedidos a otro dominio. No se agregan dependencias. |
| RI-02 | Todo ícono es decorativo para los lectores de pantalla (`aria-hidden="true"`, no enfocable). El **nombre** del control es texto real, no solo `title` ni texto generado por CSS. |
| RI-03 | Todo control con ícono se alcanza con Tab y se activa con Enter y Espacio. Área táctil de al menos 44 × 44 px (supuesto propuesto; la pauta AA exige 24). |
| RI-04 | Todo texto que viene de otra persona (el apodo) sale **escapado** en texto y en atributos (`aria-label`, texto oculto, etc.). Nunca se arma con `{!! !!}`, con `onclick`, con `window.confirm()` ni con un texto concatenado en JavaScript. |
| RI-05 | Sin JavaScript, 2 y 3 funcionan completos; 1 funciona igual que hoy (el botón de contraseña lo crea JavaScript, y sin él el campo es una contraseña común). |

### 18.2 Mejora 1: íconos con explicación

| ID | Regla |
|---|---|
| RI-06 | (Actualizado por D8-3, la persona responsable, 8/12) Aplica a: "mostrar contraseña" (`/registro`, dos campos, y `/ingreso`, un campo), "eliminar amigo" y "bloquear amigo" (filas de "Mis amigos"), **"bloquear" de las solicitudes recibidas** (R-AI-12) y **"enviar solicitud"** (botón del formulario, R-AI-02). Los demás botones (Aceptar, Rechazar, Cancelar de solicitudes enviadas, Desbloquear) **no cambian**. |
| RI-07 | Nombres accesibles. Contraseña: "Mostrar contraseña" y, ya visible, "Ocultar contraseña"; en el registro el segundo campo dice "Mostrar la repetición de la contraseña" / "Ocultar la repetición de la contraseña". Amigos: "Eliminar a <apodo> de tus amigos" y "Bloquear a <apodo>" (con el apodo para distinguir filas); en solicitudes recibidas, "Bloquear a <apodo>". Formulario: "Enviar solicitud" (sigue siendo el botón `submit` del formulario). |
| RI-08 | **Explicación visible** (tooltip) con texto corto: "Mostrar contraseña" / "Ocultar contraseña", "Eliminar amigo", "Bloquear amigo" (en solicitudes recibidas, "Bloquear"), "Enviar solicitud". Aparece **al pasar el ratón y al recibir el foco por teclado**; en el teléfono, al tocar (el toque da foco). No depende de `title`. |
| RI-09 | El tooltip: se oculta al salir el puntero y el foco; sigue visible mientras el puntero está sobre él; se puede cerrar con Escape sin perder el foco (esto puede usar un script mínimo; sin él, igual se oculta al salir); no tapa el propio control ni se corta con la pantalla de 320 px; contraste de texto de al menos 4,5:1. |
| RI-10 | El tooltip es `aria-hidden` para que el lector no repita el nombre (que ya dice lo mismo). |
| RI-11 | El estado de la contraseña se informa **solo** con el cambio de nombre ("Mostrar" a "Ocultar"). No se usa además `aria-pressed` (hoy el script usa los dos; ver D8-5). Al enviar el formulario o volver con "atrás", el campo vuelve a quedar oculto (sin cambio). |

### 18.3 Mejora 2: confirmación antes de eliminar o bloquear

| ID | Regla |
|---|---|
| RI-12 | (Actualizado por D8-4, la persona responsable, 8/12; ajustado por la persona responsable, 10/12) **Mecanismo:** cada ícono de eliminar y de bloquear (de amigos y de solicitudes recibidas) es el `summary` de su propio `details`; al abrirlo aparece un **panel que entra desde la derecha en 0,4 s** (animación solo en CSS). El panel **tapa solo su fila** (la del amigo o la de la solicitud) y **no mueve la lista**. No es una ventana modal ni usa `window.confirm`. Con `prefers-reduced-motion: reduce` no hay animación. Al abrir, el foco va al botón "No" (RI-16). Al cerrar con "No" o Escape sale hacia la derecha en 0,3 s (inmediato con movimiento reducido). El `<form>` POST con `_token` está **solo dentro del panel**, en el botón "Sí". |
| RI-13 | **Sin JavaScript, la acción funciona igual** (se abre el cartel y se confirma). Justificación: la acción nunca se envía sin confirmación y no hay camino en que falle sin avisar; es el mismo patrón de "Salir del equipo" (8.2). |
| RI-14 | Cartel de eliminar (ajustado por la persona responsable, 10/12). Título: "¿Eliminar a <apodo>?". **Sin texto explicativo** (se quitaron los textos largos; la regla de RN-AI-09 sigue vigente en el servidor). Botones visibles: "Sí" y "No". Nombre accesible del botón de confirmar: "Sí, eliminar a <apodo>". |
| RI-15 | Cartel de bloquear (ajustado por la persona responsable, 10/12). Título: "¿Bloquear a <apodo>?". **Sin texto explicativo** (se quitaron los textos largos; RN-AI-24 y criterio 85 siguen vigentes en el servidor). Excepción (aprobada por la persona responsable el 11/12/2026): si las dos cuentas integran el mismo equipo inscripto en un torneo no cancelado que todavía no empezó, debajo del título se lee "Sigue en tu equipo de <torneo>"; con varios, "Sigue en tus equipos de <torneo A> y <torneo B>". Botones visibles: "Sí" y "No". Nombre accesible del botón de confirmar: "Sí, bloquear a <apodo>". |
| RI-16 | (Actualizado por D8-4; ajustado por la persona responsable, 10/12) **Cancelar:** el panel tiene un botón **"No"** visible, con nombre accesible **"Cancelar"**. **Ya no hay X.** Escape o "No" cierran el panel con la animación inversa (hacia la derecha, 0,3 s; inmediata con movimiento reducido, RI-12); el foco vuelve al ícono. Cerrar por cualquier medio deja los datos como estaban, sin pedido al servidor. "No" nunca es un `submit` (sin JavaScript cierra el `details`, p. ej. con un enlace o el propio `summary`). Escape requiere JavaScript; sin él, "No" cierra igual. |
| RI-31 | (D8-3; ajustado por la persona responsable, 10/12) Panel de bloquear una solicitud recibida (R-AI-12). Título: "¿Bloquear a <apodo>?". **Sin texto explicativo.** Excepción (aprobada por la persona responsable el 11/12/2026): si las dos cuentas integran el mismo equipo inscripto en un torneo no cancelado que todavía no empezó, debajo del título se lee "Sigue en tu equipo de <torneo>"; con varios, "Sigue en tus equipos de <torneo A> y <torneo B>". Botones visibles: "Sí" y "No"; nombre accesible del de confirmar: "Sí, bloquear a <apodo>"; "No" tiene nombre accesible "Cancelar" (RI-16). Respuesta del servidor sin cambios ("Usuario bloqueado. No se enterará."). |
| RI-32 | (D8-3) "Enviar solicitud" es un ícono con nombre y explicación y **sin confirmación**; el servidor no cambia (8.1). |
| RI-17 | El cartel de una fila nombra **solo** el apodo de esa fila, y su formulario apunta a la amistad de esa fila. |
| RI-18 | El servidor no cambia: mismas respuestas de 8.1 (302 "Amistad eliminada." y "Usuario bloqueado. No se enterará."), mismos 404, 429 y 419, y la misma idempotencia (7.2) ante doble clic en confirmar. |

### 18.4 Mejora 3: lista de amigos desplegable

| ID | Regla |
|---|---|
| RI-19 | Orden de `/amigos`: mensajes de éxito y error (arriba, siempre visibles), "Tu código de amigo", formulario "Enviar una solicitud" (visible, sin abrir nada), "Solicitudes recibidas", "Solicitudes enviadas", **desplegable "Mis amigos (N)"**, "Personas bloqueadas". Solo cambia la sección de amigos. |
| RI-20 | El desplegable es un `details`/`summary` nativo: **cerrado por defecto** en toda carga (también tras un 302 o un 409), se abre al hacer clic o tocar el ícono o el título, y con Enter o Espacio. Funciona sin JavaScript. **Excepción con JavaScript (ajuste de la persona responsable, 10/12):** tras confirmar "Sí" con éxito (302), la página vuelve a la misma altura de desplazamiento y "Mis amigos" queda **abierto** si la fila confirmada era de esa lista. Si la fila era de "Solicitudes recibidas" o "Solicitudes enviadas", no aplica (esas listas siempre están visibles, RI-23). Con error (409 u otro) o sin JavaScript, queda cerrado como antes. El HTML del servidor no cambia: la reapertura y el desplazamiento son solo del script. |
| RI-21 | El `summary` tiene un ícono SVG (decorativo, con un indicador de abierto/cerrado), el texto visible "Mis amigos (N)" y ese texto como nombre accesible. Con 0 amigos el desplegable existe y, al abrirlo, dice "Todavía no tenés amigos agregados." |
| RI-22 | La lista **viaja en el HTML de la respuesta** (no se pide después). Por eso los criterios 3, 9, 19 y 29 se siguen probando sobre ese HTML aunque el desplegable esté cerrado. |
| RI-23 | "Solicitudes recibidas" y "Solicitudes enviadas" **siguen visibles** fuera del desplegable, con sus contadores. En recibidas, Aceptar y Rechazar no cambian y "Bloquear" pasa a ícono con confirmación (RI-06, RI-31); en enviadas, "Cancelar" no cambia. "Personas bloqueadas" también sigue visible. |
| RI-24 | Los mensajes de éxito y error (los de 8.1, por ejemplo "Amistad eliminada.") se muestran **fuera** del desplegable, para verse con la lista cerrada. Los errores 409 siguen mostrando la misma página con su mensaje. |

### 18.5 Mejora 4: sesión visible

| ID | Regla |
|---|---|
| RI-25 | En la cabecera común, al extremo derecho, de todas las páginas **excepto `/estado`, `/reglas-de-uso` y las páginas de error** (D8-1: ahí no se muestra el bloque, ni siquiera "Ingresar"). El texto del botón es "Cerrar sesión" (D8-2); todo botón "Salir" que haga `POST /salida` (por ejemplo en `/`) pasa a decir "Cerrar sesión". Con sesión: el **apodo** y el botón "Cerrar sesión" (formulario `POST /salida` con `_token`, no un enlace GET). Sin sesión: enlace "Ingresar" a `/ingreso`. |
| RI-26 | El apodo es texto escapado, sin enlace. El bloque **no muestra ni envía** el correo, el código de amigo ni el número de usuario (ni siquiera en atributos `data-` o `value`). Para lectores: texto oculto "Sesión iniciada como" antes del apodo. |
| RI-27 | "Cerrar sesión" conserva el comportamiento de la sección 5 de `sesion.md`: exige CSRF, invalida la sesión y responde 302 a `/` con "Cerraste la sesión." |
| RI-28 | Teléfono: desde 320 px de ancho no hay desplazamiento horizontal; un apodo de 30 caracteres se recorta con puntos suspensivos (el texto completo queda para los lectores); el bloque se mantiene arriba a la derecha aunque el menú pase a otra línea; "Cerrar sesión" e "Ingresar" tienen al menos 44 px de alto. |
| RI-29 | No se agrega ninguna lectura de sesión ni de base en las páginas que hoy no la tienen (`estado-y-logs.md`, sección 1). |
| RI-30 | Los enlaces "Amigos" y "Mis inscripciones" del menú siguen como hoy (solo con sesión). |

### 18.6 Dudas: respuestas del 8/12 y pendientes

| ID | Duda | Respuesta |
|---|---|---|
| D8-1 | `/estado`, `/reglas-de-uso` y las páginas de error no tienen sesión (`estado-y-logs.md`, sección 1). | **La persona responsable:** el bloque no se muestra ahí; en las demás páginas sí (RI-25, RI-29, criterio 156). |
| D8-2 | "Cerrar sesión" frente a "Salir" (`sesion.md`, `/`). | **Conversación principal**, según el pedido de la persona responsable ("Cerrar sesión"): el texto es "Cerrar sesión" y los "Salir" equivalentes se unifican (RI-25). El texto de `sesion.md` sección 1 queda por actualizar si la persona responsable aprueba. |
| D8-3 | Alcance de los íconos. | **La persona responsable:** "Bloquear" de solicitudes recibidas con el mismo ícono y confirmación (RI-06, RI-31); y el botón de enviar solicitud también pasa a ícono (RI-06, RI-32). |
| D8-4 | Forma del "cartel". | **La persona responsable:** panel deslizable superpuesto a la fila, con animación de entrada, texto, botón de confirmar ("Sí") y botón "No" con nombre accesible "Cancelar" (sin X; ajustado el 10/12, RI-14 a RI-16); sin animación con `prefers-reduced-motion` (RI-12, RI-16). Sin JavaScript sigue funcionando y nunca envía sin confirmar (RI-13). |
| D8-5 | `aria-pressed` y cambio de nombre en el botón de contraseña. | **Conversación principal:** queda solo el cambio de nombre (RI-11). Revisar pruebas existentes. |
| D8-6 | Pruebas que busquen "Eliminar amistad" o "Bloquear" en `/amigos`. | **Pendiente**: `qa` debe revisar las pruebas ya escritas. |
| D8-7 | Escape en el tooltip pide un script mínimo. | **Conversación principal:** se acepta como mejora opcional (RI-09). |
| D8-8 | Área táctil de 44 px. | **Conversación principal:** se mantiene (RI-03, RI-28). |
