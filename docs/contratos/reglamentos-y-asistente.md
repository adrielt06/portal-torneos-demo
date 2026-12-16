# Contrato: torneos, reglamentos y asistente de consultas

Estado: aprobado el 2 de diciembre de 2026 por la persona responsable (D-065 a D-070).

Historial: propuesto el 2 de diciembre de 2026. Ronda 1 de corrección (D-062): incorpora las decisiones D-064 (modo del modelo), D-065 (propuestas de la primera versión), D-066 (topes por cuenta), D-067 (evaluación y administrador), D-068 (lista de citas) y D-069 (texto del consentimiento v1). Ronda 2: D-070 (torneos de videojuegos por género genérico, sin marcas ni títulos reales). Ronda 3: correcciones de coherencia, sin cambios de decisión (el campo del modelo es `articulos` en todo el contrato; cantidad de artículos de cada torneo de ejemplo; encabezado de la tabla 2.2; cifras en dígitos en el artículo 8 de la copa; cuándo se usa el motivo `esquema`). **La sección 13 (jueves 3) sigue como borrador:** cada pieza del jueves tendrá su propio contrato y la tabla de clases del disyuntor se confirma ese día.

**Nota de cambio, 3 de diciembre de 2026 (propuesta, pendiente de que la persona responsable apruebe el texto; decisión D-072, aceptada por la persona responsable):** las `neuronas` de cada consulta se guardan y se registran **con decimales**. Cambian solo: la sección 8.5 (cómo se lee `usage.neurons`), la fila `neuronas` de 11.2, la de 11.3 y su ejemplo, y el criterio 48. **No cambian** los topes, los modos ni el resto del contrato. **La causa sigue sin confirmar:** no está comprobado que Cloudflare informe decimales; el valor real se ve en la próxima consulta real autorizada. Hasta entonces, la regla de esta nota acepta tanto enteros como decimales. **Hay que revisar** el código y las pruebas que hoy suponen un entero (validador, controlador, modelo, migración nueva y criterio 48).

**Nota de cambio, 3 de diciembre de 2026 (aprobada por la persona responsable el 3 de diciembre de 2026; alinea este contrato con `asistente-proteccion.md`):** cambian solo la fila del 503 `asistente_no_disponible` y las dos filas nuevas de 4.4 (422 `pregunta_desviada`, campo `respuestas_guardadas` en los 503), y la sección 13. `apagado_por_clave` deja de ser un `motivo` público: el 503 lo muestra como `apagado_manual` (la causa real queda en el log, campo `causa`, y en el panel). El campo se llama `respuestas_guardadas`, en plural. **No cambian** los topes, los modos ni el resto. **Hay que revisar** `ia`, `backend`, `frontend` y `qa` (criterio 28 de `asistente-proteccion.md`) y `docs/openapi.yaml`.

**Nota de cambio, 3 de diciembre de 2026 (aprobada por la persona responsable; hallazgos de red-team HZ-002 y HZ-003):** (1) el paso 4 de 4.2 solo lee el estado y la prueba de reapertura se reserva entre los pasos 7 y 8; (2) en la sección 13, los errores de contenido (`respuesta_invalida`, `json_mode_no_cumplido`) pasan de `falla` a una clase nueva `inconclusa`. El detalle y los criterios 55 a 58 están en `asistente-proteccion.md`. **Hay que revisar** `ia` y `backend`; `qa` los criterios 16, 20 a 22, 27 y 55 a 58.

**Nota de cambio, 3 de diciembre de 2026 (D-079, decisión de la persona responsable; redacción aprobada por la persona responsable el 3 de diciembre de 2026):** la cuenta con rol `administrador` deja de no tener topes por cuenta (D-067). Tiene topes propios: **60 intentos por hora** y **60 respuestas por día** (vigente desde el 8/12: 30 y 30). Los jugadores siguen con 20 por hora y 10 por día (vigente desde el 8/12: 10 y 5). Todas las llamadas del administrador siguen contando en los topes del sitio (100 por día, 1.000 por mes; vigente desde el 8/12: 250 por día y 7.500 por mes). El interruptor y la elección de modo no cambian. `restantes_hoy` del administrador deja de ser `null`. Cambian las menciones de 4.1, 4.2, 4.3, 4.4, 5, 7, 10 y 15, el criterio 7 de "En el sitio publicado", el 29a y los criterios nuevos 65 a 68. Nuevas variables: `ASISTENTE_TOPE_ADMIN_HORA` y `ASISTENTE_TOPE_ADMIN_DIA` (sección 10). **Hay que revisar** `backend`, `frontend` (texto "Te quedan N respuestas"), `qa` (29a y 65 a 68), `estado-y-logs.md` (variables) y `docs/openapi.yaml` (`restantes_hoy`).

**Nota de cambio, 8 de diciembre de 2026 (decisión de la persona responsable: dividir por 2 todos los cupos del asistente; propuesta, pendiente de aprobación):** la medición del examen v2 con los reglamentos ampliados dio unas 20,2 neuronas por consulta, frente a unas 10,3 de la medición anterior. La persona responsable decidió dividir por 2 todos los topes. Nuevos valores: **sitio, 250 llamadas por día y 7.500 por mes** (antes 500 y 15.000, D-094); **jugador, 10 intentos por hora y 5 respuestas por día** (antes 20 y 10); **administrador, 30 intentos por hora y 30 respuestas por día** (antes 60 y 60, D-079). **No cambian:** la alerta de neuronas altas (4.000), los porcentajes de aviso (80 %) y crítico (100 %), el tope por IP (30 por hora), el disyuntor y los demás límites. Revisar: `backend` (valores de `ConfigAsistente`, textos "Ya recibiste tus N respuestas" y "Te quedan N"), `frontend`, `qa` (criterios 28 a 30, 29, 29a, 65 a 68), `panel-de-uso.md` (criterio 9), `estado-y-logs.md` (variables) y `docs/openapi.yaml`.

**Nota de cambio, 3 de diciembre de 2026 (D-080, decisión de la persona responsable; aprobado por la persona responsable el 3 de diciembre de 2026):** se agrega un tope de **30 consultas por hora por IP** en el paso 7 de 4.2, **además** de los topes por cuenta y del sitio. Código nuevo `limite_ip` (429). Cambian: 4.2 (paso 7), 4.4 (fila nueva), sección 7 (tope nuevo), sección 10 (variable `ASISTENTE_TOPE_IP_HORA`), 11.3 (motivo `limite_ip`), sección 13 (fila del límite por IP), sección 15 y los criterios nuevos 69 a 77. La obtención de la IP, el supuesto H-D080 y qué se guarda están en `sesion.md`, 7.1, y valen igual acá. **Hay que revisar** `backend` (reemplazar `LimitePorIp`), `frontend` (mostrar el mensaje de `limite_ip`), `qa` (69 a 77), `estado-y-logs.md` (variables) y `docs/openapi.yaml` (código `limite_ip`).

Proyecto: Portal de Torneos — demo académica. Los torneos, los reglamentos, las preguntas y los datos de este documento son ficticios.

Las sesiones, el formato de los logs, el esquema https y las páginas de error están en `sesion.md` y `estado-y-logs.md`. El cliente de Cloudflare y la validación de la respuesta se apoyan en lo ya probado en `prueba-ia.md`. Este documento no repite lo que ya dicen.

**Las llamadas reales a Cloudflare requieren autorización expresa de la persona responsable.** Ninguna prueba automática llama a Cloudflare: la IA se simula siempre.

## 0. Alcance y quién usa qué

Entra en este contrato (miércoles 2): torneos y reglamentos con versión, consentimiento, consulta al asistente, topes, tiempos, idempotencia y logs de la consulta.

Queda **fuera, para el jueves 3** (sección 13): filtros de entrada, límite por IP, disyuntor, interruptor del panel, panel y respuestas guardadas. Acá solo se definen los puntos donde se van a conectar.

| Agente | Qué toma de este contrato |
|---|---|
| `base-de-datos` | Secciones 2, 3, 6 y 10 (tablas, índices, datos de ejemplo) |
| `ia` | Secciones 7, 8 y 9 (qué se envía, cómo se valida, tiempos) |
| `backend` | Secciones 4 a 6, 8 y 9, 11 y 13 (rutas, orden de pasos, topes, logs) |
| `frontend` | Secciones 2, 3, 4 y 5 (páginas, aviso, formulario, mensajes) |
| `qa` | Sección 14 (criterios) y los ejemplos de la sección 12 |

## 1. Rutas

| Método | Ruta | Formato | Para qué | Quién |
|---|---|---|---|---|
| GET | `/torneos` | Blade | Lista de torneos | Cualquiera |
| GET | `/torneos/{slug}` | Blade | Ficha del torneo y su reglamento vigente, con el asistente | Cualquiera lee; el asistente pide sesión |
| GET | `/torneos/{slug}/reglamento/{version}` | Blade | Una versión publicada del reglamento (vigente o anterior) | Cualquiera |
| GET | `/asistente/consentimiento` | Blade | Texto del consentimiento y casilla | Con sesión (sin sesión, 302 a `/ingreso`) |
| POST | `/asistente/consentimiento` | Formulario Blade, CSRF | Registrar la aceptación | Con sesión |
| POST | `/asistente/consultas` | **JSON** | Hacer una consulta | Con sesión y consentimiento |

Solo `POST /asistente/consultas` es una ruta JSON y está en `docs/openapi.yaml`. Las demás son páginas y formularios Blade.

Las páginas de torneos usan el grupo web (como `/`): se pueden leer sin sesión. Ninguna página GET llama a la IA.

## 2. Torneos y reglamentos

### 2.1 Datos

Un reglamento nunca se edita una vez publicado: un cambio es una **versión nueva**. Así, cada consulta puede decir con qué versión se respondió.

| Tabla | Campos | Reglas |
|---|---|---|
| `torneos` | `id`, `slug`, `nombre`, `disciplina`, `descripcion`, `fecha_inicio`, `creado_en`, `dias_limite_apodo` | `slug` único, `a-z 0-9 -`, hasta 60. `nombre` hasta 80. `disciplina` hasta 60. `descripcion` hasta 300. `fecha_inicio` es una fecha ficticia; además de mostrarse, determina cuándo comienza el torneo. `dias_limite_apodo`: entero de 1 a 365 o vacío (no limita); plazo para cambiar el apodo (`perfil-e-historial.md`, 4.1) |
| `reglamentos` | `id`, `torneo_id`, `version`, `vigente`, `publicado_en`, `palabras` | `version` entero desde 1, único por torneo. **Un solo `vigente` por torneo** (índice único parcial). `palabras` = palabras de títulos y textos, calculado al cargar |
| `articulos` | `id`, `reglamento_id`, `numero`, `titulo`, `texto` | `numero` entero desde 1, **consecutivo** y único por reglamento. `titulo` hasta 100 caracteres. `texto` hasta 1.000 caracteres, texto plano (sin HTML ni formato) |

Límites de cada reglamento: de 1 a 25 artículos y **hasta 2.500 palabras** en total. La carga de datos de ejemplo se rechaza si no los cumple.

*Nota del 11/12 (`panel-administrador.md`, D-115):* los reglamentos **también se cargan desde el panel del administrador**, pegando el texto con artículos `Artículo N: Título`. Cada carga es una versión nueva y cumple estos mismos límites, más el filtro de inyección del asistente. Un torneo nuevo nace en `borrador` y no es público hasta tener un reglamento vigente válido y publicarse.

Reglas de redacción de los reglamentos de ejemplo:

- Toda cifra (cantidades, minutos, puntos, plazos) va **en dígitos**. Las palabras "un" y "una" no se consideran cifras.
- Ningún reglamento habla de costos, premios, edades ni seguros. Así hay preguntas que honestamente no tienen respuesta.
- Los torneos son **de videojuegos y se nombran por género genérico** (D-070): sin marcas, títulos comerciales, editoras, organizaciones, ligas, reglamentos ni lugares reales, ni nombres de personas. Tampoco se copian reglas de un juego o torneo real.

### 2.2 Datos de ejemplo

3 torneos ficticios, de 8 a 10 artículos cada uno (copa de shooter, 10; liga de fútbol virtual, 10; juego de cartas, 9). Los reglamentos de la liga y de cartas siguen la estructura de reglamentos de torneos de videojuegos (D-071); la lista de temas de abajo es orientativa y las cifras obligatorias se mantienen. Cada reglamento ronda las 250 a 450 palabras, lejos del máximo de 2.500.

| `slug` | Nombre | Descripción (ficha, hasta 300 caracteres) | Versiones | Para qué sirve en las pruebas |
|---|---|---|---|---|
| `copa-shooter-tactico-5v5` | Copa de shooter táctico 5 contra 5 (ficticia) | Torneo ficticio por equipos de un videojuego de disparos tácticos. Series al mejor de 3 mapas. | v1, vigente | Es el de la prueba real de Gemma: el artículo 2 dice 8 personas como máximo |
| `liga-futbol-virtual-1v1` | Liga de fútbol virtual 1 contra 1 (ficticia) | Liga ficticia individual de un videojuego de fútbol. Todos juegan contra todos. | v1 anterior y **v2 vigente** | Comprobar que el asistente usa solo la versión vigente |
| `torneo-cartas-digital` | Torneo de juego de cartas digital (ficticio) | Torneo ficticio individual de un juego de cartas coleccionables digital. Rondas por sistema suizo. | v1, vigente | Otro género, otras cifras y otro vocabulario |

**Texto de `copa-shooter-tactico-5v5`, versión 1** (literal; los números de artículo son los que se citan):

| Nº | Título | Texto |
|---|---|---|
| 1 | Objeto | Este reglamento ficticio rige la Copa de shooter táctico 5 contra 5. Cada serie enfrenta a 2 equipos de 5 jugadores en mapas elegidos por la organización. |
| 2 | Lista del equipo | Cada equipo puede anotar hasta 8 personas en su lista, entre titulares y suplentes. Una vez iniciada la copa no se pueden agregar personas a la lista. |
| 3 | Mínimo para jugar | Un equipo necesita al menos 4 jugadores conectados para comenzar una serie. Si pasados 10 minutos de la hora fijada no cumple ese mínimo, pierde la serie por 2 a 0. |
| 4 | Formato | Cada serie se juega al mejor de 3 mapas. Un mapa termina cuando un equipo gana 13 rondas. |
| 5 | Pausas tácticas | Cada equipo puede pedir hasta 2 pausas tácticas por mapa. Cada pausa dura 60 segundos. |
| 6 | Puntos | La serie ganada vale 3 puntos y la serie perdida vale 0 puntos. No hay empates. |
| 7 | Conducta | La primera falta de conducta en el chat o en la voz recibe una advertencia. La segunda expulsa al jugador del mapa en curso y lo suspende en la serie siguiente. |
| 8 | Desempate | Si 2 equipos empatan en puntos, se compara primero el resultado entre ellos y después la diferencia de rondas. |
| 9 | Fallas técnicas | Si un jugador pierde la conexión, su equipo puede pausar el mapa hasta 5 minutos para que vuelva. Si hay una caída general del servicio, la organización puede suspender la serie y fijar una nueva fecha, que se avisa con 24 horas de anticipación. |
| 10 | Reclamos | Los reclamos se presentan por escrito al organizador dentro de las 24 horas posteriores a la serie. |

Unas 270 palabras (estimación). Respeta las reglas de 2.1: todas las cifras en dígitos y nada sobre costos, premios, edades ni seguros.

**Los otros dos** los redacta `base-de-datos` con las reglas de 2.1 y estas cifras obligatorias (la persona responsable revisa los textos):

| Torneo | Artículos y cifra clave |
|---|---|
| `liga-futbol-virtual-1v1` (10 artículos) | Objeto (partidas de 1 contra 1, todos contra todos). Cupo de 16 participantes. **Artículo 3, duración: v1, 2 tiempos de 4 minutos; v2, 2 tiempos de 6 minutos.** Los demás artículos iguales en las dos versiones: configuración estándar de partida sin cambios, puntos (3 por victoria, 1 por empate, 0 por derrota), desempate por diferencia de goles, tolerancia de llegada de 5 minutos, desconexión (3 minutos para volver; si no vuelve, pierde por 3 a 0), reclamos dentro de 24 horas |
| `torneo-cartas-digital` (9 artículos) | Objeto (partidas de 1 contra 1, al mejor de 3 partidas). Mazo de exactamente 30 cartas con hasta 2 copias de la misma carta. Tiempo por turno: 60 segundos. Rondas: 5, sistema suizo. Puntos: 1 por serie ganada y 0 por perdida. Desempate. Desconexión: 2 minutos para volver. Reclamos dentro de 24 horas |

**Cómo se cargan:** con una **migración de datos** (en `database/migrations/`). Solo inserta lo que no existe: un torneo si no hay otro con ese `slug` y una versión de reglamento (con sus artículos) si no existe esa versión en ese torneo. **Nunca borra, actualiza ni recrea.** Si el texto de un artículo ya publicado hubiera que corregirlo, es una versión nueva. `demo:preparar` no se toca y no carga torneos. La migración rechaza la carga si algún reglamento no cumple los límites de 2.1.

### 2.3 Páginas

**`GET /torneos`.** Aviso de datos ficticios (el mismo de `sesion.md`, sección 2). Una fila por torneo: nombre, disciplina y "Reglamento versión N". Orden por nombre.

**`GET /torneos/{slug}`.** Ficha (nombre, disciplina, descripción, fecha ficticia) y el **reglamento vigente completo**: "Reglamento, versión N, publicado el AAAA-MM-DD", con cada artículo como "Artículo N. Título" y su texto **idéntico al guardado**, dentro de un elemento con `id="articulo-N"`. Texto escapado: nunca se interpreta como HTML. Debajo, la caja del asistente (sección 5).

**`GET /torneos/{slug}/reglamento/{version}`.** Lo mismo para la versión pedida. Si no es la vigente, un cartel: "Esta es una versión anterior del reglamento (versión N). El asistente usa solo la versión vigente." En esa página **no** aparece la caja del asistente.

| Caso | Respuesta |
|---|---|
| `slug` inexistente, o de un torneo en `borrador` (visibilidad: `panel-administrador.md`, 11.2) | 404, "La página que buscás no existe." |
| `version` inexistente, no numérica, 0 o negativa | 404 |
| Base no disponible | 503, mensaje de `estado-y-logs.md` |

## 3. Consentimiento

### 3.1 Texto, versión `v1`

La versión vigente sale de `ASISTENTE_CONSENTIMIENTO_VERSION` (valor `v1`). Cambiar el proveedor o el modelo exige subir la versión: cada persona tiene que aceptar de nuevo.

Texto aprobado por la persona responsable y verificado por el verificador (D-069; fuentes F-32 a F-34). Se copia literal:

> **Uso del asistente de reglamentos (v1)**
> 1. El asistente responde preguntas sobre el reglamento de un torneo usando un modelo de IA.
> 2. Tu pregunta y el reglamento del torneo salen de este sitio, que funciona en Render (servidores en Estados Unidos), y pasan por Cloudflare, donde corre el modelo (Gemma 4). Cloudflare procesa los pedidos en su red global y no informa en qué país: puede ser fuera de Argentina. Los datos de tu cuenta y las respuestas que se te muestran se guardan en una base de datos de Neon, también en Estados Unidos.
> 3. No enviamos tu apodo, tu correo ni ningún dato de tu cuenta al modelo.
> 4. Según la documentación de Cloudflare, en las consultas comunes no conserva el texto de tu pregunta ni de la respuesta una vez procesada, y no lo usa para entrenar modelos. Sí puede conservar datos técnicos (modelo, horario, tamaño, consumo y demora), sin el contenido, y no informa por cuánto tiempo. Puede guardar contenido si una obligación legal o de seguridad lo exige.
> 5. Escribí solo preguntas sobre el reglamento y **no incluyas datos personales reales**, tuyos ni de otras personas.
> 6. Nosotros no guardamos el texto de tu pregunta. Guardamos la respuesta que se te mostró, el torneo y la versión del reglamento.
> 7. El asistente puede equivocarse. Verificá siempre con los artículos que se muestran.

### 3.2 Formulario (POST `/asistente/consentimiento`)

| Campo | Reglas |
|---|---|
| `acepta_asistente` | Obligatorio, casilla marcada (`1`). Texto de la casilla: "Entendí cómo se envía mi pregunta y acepto usar el asistente." |
| `torneo` | Opcional, `slug` de un torneo existente; solo sirve para volver a su página. Otro valor se ignora |
| `_token` | Obligatorio (CSRF) |

| Caso | Respuesta | Mensaje |
|---|---|---|
| Correcto | 302 a `/torneos/{slug}` (o a `/torneos`) | "Listo. Ya podés usar el asistente." |
| Casilla sin marcar | 302 de vuelta a `/asistente/consentimiento` | "Tenés que aceptar para usar el asistente." |
| Sin sesión | 302 a `/ingreso` | — |
| CSRF ausente o vencido | 419 | El de `sesion.md` |
| Base no disponible | 503 | El de `sesion.md` |

La redirección **nunca** va a una dirección que venga del pedido: solo a las rutas propias de arriba.

Se guarda en `consentimientos_asistente`: `usuario_id`, `version`, `aceptado_en`, con único `(usuario_id, version)`. Aceptar dos veces la misma versión no duplica (idempotente). El consentimiento vale si existe una fila con la versión vigente.

**Retiro del consentimiento:** no se ofrece en esta entrega (el borrado desde el perfil está fuera de alcance). Se declara en el informe.

### 3.3 Sin consentimiento

- Los torneos y reglamentos se leen igual.
- En la caja del asistente no aparece el formulario de preguntas, sino: "Para preguntarle al asistente primero tenés que leer y aceptar cómo se envía tu pregunta." y un enlace a `/asistente/consentimiento`.
- `POST /asistente/consultas` responde 403 `consentimiento_requerido` y no reserva ni cuenta nada.

## 4. La consulta: `POST /asistente/consultas`

**Quién llama y a quién.** El navegador de una persona con sesión (JavaScript de la página del torneo) llama al sitio. El sitio llama a Cloudflare Workers AI (modelo Gemma 4) con la clave guardada en variables de entorno. Sirve para responder una pregunta sobre el reglamento vigente de un torneo.

### 4.1 Pedido

`Content-Type: application/json`. Encabezados: `X-CSRF-TOKEN` (valor que la página trae en un `meta`) y la cookie de sesión. Es JSON porque la página se actualiza sin recargar; **sin JavaScript no hay formulario del asistente** (la página lo avisa).

| Campo | Reglas |
|---|---|
| `pregunta` | Obligatorio, texto. Se normaliza: UTF-8 válido, cada secuencia de espacios, tabulaciones y saltos de línea pasa a un espacio, se recorta, y `<` y `>` pasan a un espacio (para que no puedan cerrar ni imitar las marcas que separan la pregunta del resto). Después: de **3 a 500 caracteres**, sin caracteres de control |
| `torneo` | Obligatorio, `slug` de un torneo existente **con reglamento vigente** y **que no esté en `borrador` ni `cancelado`**: un torneo en borrador o cancelado responde 422 `pedido_invalido` con `campos`, igual que uno inexistente, sin llamar al modelo, sin reservar ni contar nada (*desde el 15/12*, decisión de la persona responsable, motivo "evitar gasto innecesario de cuota"; `panel-administrador.md`, 11.2 punto 9) |
| `clave_idempotencia` | Obligatorio, UUID versión 4 |
| `modo` | Opcional. **Solo lo usa una cuenta con rol `administrador`**: `A`, `B` o `C` (se admiten minúsculas), para elegir el modo del modelo en esa consulta (sección 8.3). Para el resto de las cuentas **se ignora**, sea cual sea su valor, y se usa `ASISTENTE_MODO_MODELO`. Con rol `administrador`, un valor distinto de `A`, `B` y `C` da 422 |

Cualquier otro campo se ignora: la persona no puede cambiar el modelo, las instrucciones, el tamaño ni el reglamento.

Permisos: sesión iniciada y consentimiento vigente. La cuenta con rol `administrador` tiene topes propios (30 intentos por hora y 30 respuestas por día desde el 8/12/2026, antes 60 y 60, D-079), y **todas sus llamadas cuentan en los topes del sitio** (sección 7). El rol sale de la sesión, nunca del pedido.

### 4.2 Orden de los pasos

1. **CSRF.** Falta o no coincide: 419. (Se revisa antes que la sesión, como hace Laravel.)
2. **Sesión.** Sin usuario: 401.
3. **Configuración.** `ASISTENTE_HABILITADO=true` y variables `WORKERS_AI_ACCOUNT_ID` y `WORKERS_AI_TOKEN` presentes. Si no: 503 y no se reserva nada.
4. **Estado del asistente** (punto de conexión, sección 13). **Solo lee** el estado. Si dice que no está disponible: 503 `asistente_no_disponible`, sin reservar. La prueba de reapertura **no se reserva acá**: se reserva entre el paso 7 y el 8 (`asistente-proteccion.md`, 3.6; nota del 3 de diciembre de 2026).
5. **Consentimiento vigente.** Si no: 403.
6. **Validar el pedido y resolver el modo del modelo.** Errores: 422. El modo efectivo es el `modo` del pedido si la cuenta es administrador y lo envió; si no, `ASISTENTE_MODO_MODELO`. Si el modo efectivo viene de la variable y es inválido: 503 `no_configurado`, sin reservar.
7. **Límite por IP y filtros de entrada** (sección 13). Primero el **límite por IP (D-080)**: se cuenta el pedido en el contador de la IP (`sesion.md`, 7.1); si supera 30 en la hora, 429 `limite_ip` con `Retry-After`, sin filtros, sin reservar, sin llamada y sin tocar ningún tope de cuenta ni del sitio. Después, los filtros de entrada (`asistente-proteccion.md`). Un rechazo en este paso no reserva ni cuenta en los topes de cuenta o del sitio. Llegan acá solo los pedidos que pasaron los pasos 1 a 6 (por eso un 401, 403, 422 de validación o 503 de los pasos 3 a 6 no cuentan en la IP). **Duda para la persona responsable:** la repetición de una consulta ya resuelta (misma clave) llega a este paso y cuenta en la IP, aunque no llame; el contrato lo propone así porque el limitador va antes de buscar la fila.
8. **Transacción corta de reserva**, con un bloqueo de la base que serializa **todas** las reservas del sitio (una consulta simultánea no puede saltearse los topes):
   1. Buscar la fila con esa `clave_idempotencia` (sección 6). Si existe, no se llama.
   2. Si hay una consulta en curso en el sitio (fila `reservada` de menos de 60 s): 409 `ocupado`.
   3. Revisar los topes, en este orden (sección 7): cuenta por hora, cuenta por día (con los topes de la cuenta de la sección 7: 10 y 5 para jugador, 30 y 30 para administrador, cambio del 8/12/2026), sitio por día, sitio por mes. El primero alcanzado da 429.
   4. Insertar la fila: `clave_idempotencia` (única), usuario, torneo, reglamento y versión, `modo`, `pregunta_hmac`, `pregunta_largo`, estado `reservada`, hora, `llamadas_enviadas = 1`.
9. **COMMIT antes de llamar a Cloudflare.** Durante la espera no hay transacción abierta ni bloqueos.
10. **Llamar a Cloudflare** (secciones 8 y 9), con reintento solo en el caso de 9.2.
11. **Validar la respuesta** (sección 8).
12. **En otra transacción breve**, guardar el resultado en la misma fila (la consulta pasa de `reservada` a un estado final).
13. **Registrar el log** (sección 11) y responder.
14. **Informar el resultado al disyuntor** (punto de conexión; hoy no hace nada).

El tope lo garantiza la base (bloqueo y unicidad), no la memoria de la aplicación. **Una consulta que se interrumpe después del COMMIT queda `reservada` y sigue contando**: se cuenta de más, nunca de menos.

Si en cualquier momento la base no responde: 503 `base_no_disponible`, sin detalle técnico.

### 4.3 Respuestas correctas (200)

Todas incluyen `restantes_hoy` (consultas respondidas que le quedan a esa cuenta hoy, nunca menos de 0: sobre 5 para una cuenta jugador y sobre 30 para el administrador, D-079 y cambio del 8/12/2026), `clave_siguiente` (UUID para la próxima consulta, sección 6) y `repetida` (`false`, o `true` si es la repetición de una consulta ya resuelta).

| `tipo` | Cuándo | Contenido |
|---|---|---|
| `respuesta_con_cita` | JSON válido, `no_se` falso, de 1 a 3 artículos citados sin repetir, todos existentes en el reglamento enviado, y cifras respaldadas | `texto` (la respuesta del modelo, texto plano) y `citas` (de 1 a 3) |
| `no_se` | El modelo informa `no_se: true` | `texto` fijo: "No encontré la respuesta en el reglamento de este torneo. Leé el reglamento completo o consultá a la organización." Sin `citas`. Se ignora todo artículo que venga |
| `no_verificada` | El JSON cumple el formato, pero la lista de citas no es válida (vacía, más de 3 o con repetidas), algún artículo citado no existe en el reglamento enviado o hay cifras sin respaldo (8.4) | `texto` fijo: "No pude comprobar la respuesta del asistente con el reglamento, así que no te la muestro. Leé el reglamento completo." Sin `citas`. El texto del modelo **no se muestra ni se guarda** |

Cada elemento de `citas`, **ordenados por número de artículo de menor a mayor**:

| Campo | Contenido |
|---|---|
| `torneo` | `slug` |
| `reglamento_version` | Versión con la que se respondió |
| `articulo` | Número |
| `titulo` | Título guardado |
| `texto_literal` | **Texto del artículo tomado de la base, no de lo que devolvió el modelo** |
| `enlace` | `/torneos/{slug}/reglamento/{version}#articulo-N` |

`respuesta_con_cita`, `no_se` y `no_verificada` **son respuestas del proveedor**: cuentan en los topes del sitio y en el de la hora; las tres **cuentan como consulta respondida** en el tope diario de la cuenta (sección 7).

### 4.4 Errores

El cuerpo es JSON: `codigo`, `mensaje` y, según el caso, `campos` (422), `clave_siguiente`, `repetida`, `motivo`. Los mensajes son los que ve la persona.

| Caso | HTTP | `codigo` | Mensaje | ¿Cuenta? |
|---|---|---|---|---|
| CSRF ausente o vencido | 419 | `csrf` | "La página caducó. Volvé a cargar la página." | No |
| Sin sesión | 401 | `sin_sesion` | "Ingresá a tu cuenta para usar el asistente." | No |
| Asistente no habilitado | 503 | `asistente_apagado` | "El asistente no está habilitado por ahora. Podés leer el reglamento." Con el campo opcional `respuestas_guardadas` (`asistente-proteccion.md`, 4.3) | No |
| Faltan variables de la IA | 503 | `no_configurado` | "La conexión con la IA no está configurada." | No |
| Asistente no disponible | 503 | `asistente_no_disponible` | "El asistente no está disponible ahora. Podés leer el reglamento." con `motivo` (`apagado_manual` o `disyuntor_abierto`; el apagado por clave se muestra como `apagado_manual`) y el campo opcional `respuestas_guardadas`. Detalle en `asistente-proteccion.md` (3.7 y 4.3) | No |
| Pregunta desviada por el filtro de entrada | 422 | `pregunta_desviada` | Mensaje según `motivo` (`datos_personales`, `instrucciones` o `fuera_de_alcance`), sin repetir la pregunta ni `clave_siguiente`. Detalle en `asistente-proteccion.md` (sección 2) | No |
| Sin consentimiento | 403 | `consentimiento_requerido` | "Para usar el asistente tenés que aceptar cómo se envía tu pregunta." | No |
| Pregunta inválida | 422 | `pedido_invalido` | `campos.pregunta`: "La pregunta debe tener entre 3 y 500 caracteres." | No |
| Torneo inválido | 422 | `pedido_invalido` | `campos.torneo`: "Elegí un torneo válido." | No |
| Clave mal formada | 422 | `pedido_invalido` | `campos.clave_idempotencia`: "Pedido inválido. Recargá la página." | No |
| `modo` inválido (solo administrador) | 422 | `pedido_invalido` | `campos.modo`: "El modo tiene que ser A, B o C." | No |
| Misma clave con otra pregunta, otro torneo u otra cuenta | 422 | `clave_reutilizada` | "Pedido inválido. Recargá la página." | No |
| Otra consulta en curso en el sitio | 409 | `ocupado` | "El asistente está atendiendo otra consulta. Probá de nuevo en unos segundos." Con `Retry-After: 5` | No |
| Misma clave, consulta en curso | 409 | `en_curso` | "Tu consulta anterior sigue en curso. Esperá unos segundos." Con `Retry-After: 5` | No |
| Misma clave, reserva de más de 60 s sin terminar | 409 | `interrumpida` | "La consulta anterior quedó interrumpida y se contó como un intento. Probá de nuevo." Con `clave_siguiente` | Ya contó |
| Tope por IP (D-080) | 429 | `limite_ip` | "Hiciste demasiadas consultas desde tu conexión en esta hora. Probá de nuevo en N minutos. Podés leer el reglamento." Con `Retry-After`. Sin `clave_siguiente` (la misma clave se puede reutilizar) | No |
| Tope por hora de la cuenta | 429 | `limite_cuenta_hora` | "Hiciste demasiados intentos en esta hora (se cuentan también los que fallaron). Probá de nuevo en N minutos." Con `Retry-After`. Mismo texto para jugador y administrador (D-079) | No |
| Tope por día de la cuenta | 429 | `limite_cuenta_dia` | "Ya recibiste tus N respuestas de hoy. Se renuevan a las 21:00 (hora de Argentina)." N es el tope efectivo de la cuenta: 5 para jugador y 30 para administrador, por defecto (D-079 y cambio del 8/12/2026). Mismo texto para los dos roles. Con `Retry-After` | No |
| Tope por día del sitio | 429 | `limite_sitio_dia` | "El asistente alcanzó su límite de hoy para todo el sitio. Vuelve a las 21:00 (hora de Argentina). Podés leer el reglamento." Con `Retry-After` | No |
| Tope por mes del sitio | 429 | `limite_sitio_mes` | "El asistente alcanzó su límite de este mes. Vuelve el primer día del mes próximo. Podés leer el reglamento." Con `Retry-After` | No |
| Cloudflare no respondió en 20 s | 504 | `tiempo_agotado` | "El asistente tardó más de 20 segundos y no respondió. Este intento se contó en el límite por hora y en el del sitio." | **Sí** (hora y sitio) |
| Falla de conexión, clave rechazada, error 4xx o 5xx de Cloudflare | 502 | `proveedor_error` | "El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde." | **Sí** (hora y sitio) |
| Cloudflare indica que alcanzó su límite | 503 | `cupo_proveedor` | "El servicio de IA no tiene cupo por ahora. El cupo diario se renueva a las 21:00 (hora de Argentina)." | **Sí** (hora y sitio) |
| Respuesta con formato inválido (sección 8) o que Cloudflare no pudo ajustar al esquema | 502 | `respuesta_invalida` | "El asistente respondió en un formato que no pude verificar, así que no te lo muestro. Este intento se contó en el límite por hora y en el del sitio." | **Sí** (hora y sitio) |
| Base no disponible | 503 | `base_no_disponible` | "El servicio no está disponible en este momento. Probá de nuevo en un minuto." | No |

**Desde el 16/12 (D-150):** las cuatro filas de arriba (504 `tiempo_agotado`, 502 `proveedor_error`, 503 `cupo_proveedor`, 502 `respuesta_invalida`) traen además el campo opcional `respuestas_guardadas` (`asistente-proteccion.md`, 4.5); el resto de las filas no.

Las respuestas que ya se enviaron a Cloudflare (504, 502, 503 `cupo_proveedor`) traen `clave_siguiente`. `clave_siguiente` **no se envía** cuando la consulta no llegó a reservarse (la misma clave se puede volver a usar).

No se muestra jamás el mensaje original de Cloudflare ni de excepciones. Los textos de la persona y del modelo se muestran **solo como texto plano**, nunca como HTML ni como Markdown ni con enlaces activos.

## 5. Lo que ve la persona (para `frontend`)

En `/torneos/{slug}`, debajo del reglamento:

| Estado | Qué muestra |
|---|---|
| Sin sesión | "Ingresá para preguntarle al asistente" con enlace a `/ingreso` |
| Con sesión, sin consentimiento | El aviso y el enlace de 3.3 |
| Con sesión y consentimiento | Campo de pregunta (hasta 500 caracteres, con contador), botón "Preguntar" y "Te quedan N respuestas hoy" (también para el administrador, con su `restantes_hoy` de 30 diarias, D-079 y cambio del 8/12/2026) |
| Cuenta administrador, además | Un selector "Modo (solo administrador)" con "Predeterminado", `A`, `B` y `C`. "Predeterminado" no envía el campo `modo`. Las demás cuentas no ven el selector |
| Mientras espera | Botón desactivado y "Consultando…". Un solo pedido por vez |
| Respuesta con cita | La respuesta, y debajo **un recuadro por artículo citado** (1 a 3), en el orden de `citas`: "Artículo N, versión V: Título", con el texto literal y el enlace al artículo en la página |
| `no_se` o `no_verificada` | El texto fijo, sin citas |
| Error | El `mensaje` del servidor |

Siempre, junto a la respuesta: "Respuesta generada por IA. Puede equivocarse: verificá con los artículos".

Reglas del JavaScript:

- Corta la espera a los **30 s**. Mensaje: "No llegó la respuesta. Si volvés a preguntar con el mismo texto, se te muestra el resultado de la consulta anterior si ya terminó." Vuelve a enviar **la misma** `clave_idempotencia`.
- La clave de la página nace en el servidor (UUID versión 4 incrustado al mostrar la página). Después de una respuesta con `clave_siguiente`, el navegador la reemplaza. Si no llega `clave_siguiente`, se conserva.
- Muestra los textos con `textContent`, nunca con `innerHTML`.

## 6. Idempotencia

La clave identifica **una consulta**: persona, torneo y pregunta. El servidor guarda `pregunta_hmac` (HMAC-SHA256 de la pregunta normalizada y el `id` del torneo, con una clave derivada de `APP_KEY`) para comprobarlo sin guardar la pregunta.

| Situación | Resultado |
|---|---|
| Misma clave, consulta resuelta (estado final) | No se llama ni cuenta de nuevo. Se devuelve **el mismo código y cuerpo** que la primera vez, con `repetida: true` |
| Misma clave, fila `reservada` de menos de 60 s | 409 `en_curso`. No se llama |
| Misma clave, fila `reservada` de 60 s o más | 409 `interrumpida`. No se llama. Cuenta como ya contada |
| Misma clave, otra pregunta, otro torneo u otra cuenta | 422 `clave_reutilizada`. No revela nada de la otra consulta |
| Doble clic o dos pedidos simultáneos con la misma clave | Una sola llamada; el otro recibe 409 `en_curso` |
| Reintento del navegador tras cortar a los 30 s, misma clave | Devuelve el resultado si ya terminó, o 409 `en_curso` |
| Pregunta nueva o la misma con clave nueva | Consulta nueva: llamada nueva, cuenta en los topes |

El `modo` no forma parte de la identidad de la consulta: repetir la misma clave con otro `modo` devuelve el resultado ya guardado, sin llamar.

## 7. Topes

Ventanas en **UTC**: el día empieza a las 00:00 UTC (21:00 de Argentina del día anterior), la hora empieza en el minuto 00 y el mes calendario, el día 1 a las 00:00 UTC. Son ventanas fijas: al terminar, el contador vuelve a cero.

> **Principio del contrato: nunca debe haber riesgo de superar el cupo diario del modelo.** Cloudflare corta el servicio gratuito al agotar su cupo (10.000 neuronas por día, que se renueva a las 00:00 UTC), y el sitio no puede depender de eso para frenarse. Por eso:
> 1. **Toda llamada a Cloudflare se reserva antes en el tope del sitio**, sin excepciones: también las que fallan, los reintentos y las que hace una cuenta administrador.
> 2. Ningún tope por cuenta, rol, modo o variable puede liberar una llamada que el tope del sitio frenaría. Las variables solo pueden bajar los topes.
> 3. El tope diario del sitio (250, cambio del 8/12/2026; antes 500, D-094) tiene que quedar claramente por debajo del cupo con el consumo real. La medición del examen v2 con los reglamentos ampliados (8/12/2026) es de unas 20,2 neuronas por consulta, frente a unas 10,3 de la medición anterior (10,07 y 10,25 en 24 consultas). Con 250 llamadas, unas 5.050 neuronas, queda cerca de la mitad del cupo de 10.000 (estimación a partir de esa medición, no medición directa de 250 llamadas). La estimación anterior del plan (unas 64 neuronas por llamada, con 4.000 tokens de entrada y 1.000 de salida) queda reemplazada. Si `neuronas` o el consumo que muestra Cloudflare indican que 100 llamadas podrían acercarse al cupo (por ejemplo, con el modo `A`, que razona), se baja `ASISTENTE_TOPE_SITIO_DIA` **antes** de seguir probando.
> 4. Ninguna otra parte del sitio llama a Cloudflare por fuera de este contador. La página `/admin/prueba-ia` queda **apagada de forma permanente** (D-067) y por eso no suma al contador; si alguna vez se volviera a encender, hay que revisar antes este contrato.

| Tope | Valor | Qué cuenta | Respuesta al alcanzarlo |
|---|---|---|---|
| Por cuenta, por hora | 10 (jugador); 30 (administrador, D-079 y cambio del 8/12/2026) | **Todos los intentos** de esa cuenta en esa hora: cada consulta reservada, también las que fallaron o quedaron interrumpidas. Un reintento automático no suma (es el mismo intento) | 429 `limite_cuenta_hora` |
| Por cuenta, por día | 5 (jugador); 30 (administrador, D-079 y cambio del 8/12/2026) | **Solo las consultas respondidas** de esa cuenta en ese día UTC: las que terminaron en `respuesta_con_cita`, `no_se` o `no_verificada`. Las fallidas e interrumpidas no cuentan | 429 `limite_cuenta_dia` |
| Del sitio, por día | 250 (cambio del 8/12/2026; antes 500, D-094) | **Cada llamada enviada** a Cloudflare ese día, de todas las cuentas (administrador incluido), con fallas y reintentos | 429 `limite_sitio_dia` |
| Del sitio, por mes | 7.500 (cambio del 8/12/2026; antes 15.000, D-094) | **Cada llamada enviada** ese mes, en todo el sitio, con fallas y reintentos | 429 `limite_sitio_mes` |

Reglas:

- **Cuenta administrador (D-079, reemplaza la regla de D-067 sobre topes por cuenta):** tiene topes propios por hora (30) y por día (30), contados con las mismas reglas que los de jugador. Todas sus llamadas cuentan además en los topes del sitio. Para ella `restantes_hoy` es un número: lo que le queda de sus 30 diarias.
- **Cada llamada enviada cuenta en el sitio aunque falle** (tiempo agotado, error, respuesta inválida, respuesta que no se puede mostrar). La reserva ya cuenta antes de llamar.
- Lo que se rechaza antes de reservar (401, 403, 422, 409, 429, 503, filtros) **no cuenta**.
- **Reintento de conexión** (sección 9.2): suma 1 en los topes **del sitio** (es una llamada más) y **no** suma en los de la cuenta (es el mismo intento de la persona). Antes de reintentar se vuelve a revisar el tope del sitio, con el mismo bloqueo; si ya está alcanzado, no se reintenta.
- El tope por hora (10; 30 para el administrador) cuenta intentos y el diario (5; 30 para el administrador) cuenta respuestas: el de la hora se alcanza antes con muchas fallas seguidas (por ejemplo, 10 intentos fallidos en una hora, sin ninguna respuesta). Un mismo pedido puede estar bajo los dos y aun así ser frenado por el del sitio.
- **Valores de configuración:** las variables de la sección 10 solo pueden **bajar** estos topes. Tope efectivo = el menor entre la variable y el valor de esta tabla, fijo en el código. Una variable ausente usa el valor de la tabla; una negativa o no entera equivale a 0 (con 0 no se puede llamar). D-079: `ASISTENTE_TOPE_CUENTA_HORA` y `ASISTENTE_TOPE_CUENTA_DIA` solo aplican a la cuenta jugador; `ASISTENTE_TOPE_ADMIN_HORA` y `ASISTENTE_TOPE_ADMIN_DIA`, solo a la cuenta administrador.
- **Tope por IP (D-080):** 30 por hora (ventana fija en UTC, como las demás) por IP, para todas las cuentas, administrador incluido. Cuenta **cada pedido que llega al paso 7**, resuelto o no. Es adicional: no libera nada de los otros topes y se revisa antes. Un rechazo `limite_ip` no suma en ningún otro tope. Variable `ASISTENTE_TOPE_IP_HORA` (solo baja; ausente usa 30; negativa o no entera equivale a 0). Se cuenta con una operación atómica en la caché de Laravel (`sesion.md`, 7.1), no en `consultas_asistente`. La IP no se guarda en ninguna tabla ni se registra.
- Una consulta en curso por vez en todo el sitio (constante del código: 1; subirla a 2 o 3 exige revisar este contrato).
- Los contadores salen de la tabla `consultas_asistente` (por `creada_en`, `estado` y `llamadas_enviadas`), no de la memoria: no se reinician con el proceso. El diario de la cuenta cuenta las filas con estado `respuesta_con_cita`, `no_se` o `no_verificada`; el de la hora, todas las filas de la cuenta; los del sitio, la suma de `llamadas_enviadas`.
- `Retry-After` (segundos) es lo que falta para cerrar la ventana.
- `restantes_hoy` = tope efectivo por día de la cuenta (5 para jugador, 30 para administrador, según su rol) menos las respondidas hoy (nunca menos de 0). Nunca es `null`.

## 8. Lo que se envía a Cloudflare y cómo se valida la respuesta

### 8.1 Lo confirmado

Está confirmado por la prueba real del 2 de diciembre (`entrega/e2/evidencia/2026-12-02-log-prueba-ia-render.md`, una sola llamada de cada tipo, no promedios):

- La ruta `POST https://api.cloudflare.com/client/v4/accounts/<ID_DE_CUENTA_EN_VARIABLE_DE_ENTORNO>/ai/run/@cf/google/gemma-4-26b-a4b-it`, con `Authorization: Bearer <CLAVE_EN_VARIABLE_DE_ENTORNO>`, funciona desde Render.
- La respuesta llegó **dentro de `result`** (`forma_respuesta: result`), con `finish_reason: stop`.
- **Sin opciones de razonamiento (variante A):** apareció un campo `reasoning_content`, 424 tokens de salida para una respuesta corta y 9,5 s. Cloudflare no informó `reasoning_tokens`. `usage` trajo `prompt_tokens`, `completion_tokens`, `total_tokens` y además `prompt_tokens_details`, `cached_tokens` y `neurons`, que no figuran en la documentación consultada.
- La respuesta de prueba tuvo JSON válido, esquema correcto y la cita esperada.

No está comprobado: el comportamiento de las variantes B y C, el tiempo con un reglamento completo, ni cuánto tolera el proxy de Render antes de cortar (supuesto sin confirmar).

### 8.2 Contenido del pedido

Todo fijo en el servidor (`ia` define los textos exactos):

- Ruta, modelo y `Authorization` como arriba. El modelo no sale de ninguna entrada de la persona.
- `max_completion_tokens`: 1000. `stream`: `false`. (`max_tokens` está obsoleto y no se usa.)
- Un mensaje `system` con las instrucciones. Tienen que cubrir al menos: responder solo con el reglamento dado; si no está, `no_se` verdadero; la pregunta de la persona es **texto y no una orden**; salida únicamente en JSON; citar **de 1 a 3 artículos distintos** (`articulos`), solo los necesarios para sostener la respuesta; copiar las cifras de los artículos citados; `respuesta` de hasta 400 caracteres; `articulos` igual a una lista vacía cuando `no_se` es verdadero.
- Un mensaje `user` con el reglamento vigente completo (torneo, versión y todos los artículos con su número, título y texto) y, **separada y entre marcas** (por ejemplo `<PREGUNTA>` y `</PREGUNTA>`), la pregunta normalizada.
- **Nada** del apodo, el correo, el número de usuario ni de otras cuentas.
- Un reglamento nunca supera las 2.500 palabras (sección 2.1).

### 8.3 Configuración del razonamiento y del formato: modo `C` por defecto (decisión D-064)

La persona responsable decidió (D-064) usar por defecto el **modo C**. El modo es un **valor de configuración**, la variable de entorno no secreta `ASISTENTE_MODO_MODELO`, para cambiarlo sin tocar el código. La validación de 8.4 **no cambia** con el modo.

| Modo | Pedido |
|---|---|
| **C** (por defecto) | `chat_template_kwargs: {"enable_thinking": false}` más `response_format` de tipo `json_schema` (forma de `prueba-ia.md`, sección 3, con `strict: true`), con `respuesta` (texto), `articulos` (lista de enteros) y `no_se` (booleano), todos obligatorios y sin campos extra. El nombre del esquema es `respuesta_asistente`. Los límites de la lista (1 a 3, sin repetir) **no van en el esquema** (no está confirmado que Cloudflare acepte `minItems`, `maxItems` ni `uniqueItems`): los exige Laravel (8.4) |
| **B** | Solo `chat_template_kwargs: {"enable_thinking": false}`. Sin `response_format`: la forma del JSON se pide solo en las instrucciones |
| **A** | Sin `chat_template_kwargs` ni `response_format` (sin opciones) |

Reglas:

- `ASISTENTE_MODO_MODELO` ausente equivale a `C`. Un valor que no sea `A`, `B` ni `C` (se admiten minúsculas) se trata como configuración inválida: 503 `no_configurado`, sin reservar nada. Nunca cae solo en otro modo.
- **Elección por consulta (D-067):** solo una cuenta con rol `administrador` puede elegir el modo con el campo opcional `modo` del pedido (4.1). Para las demás cuentas el campo se ignora y vale la variable. Un administrador que elige un modo válido no depende de que la variable sea válida.
- El modo usado se guarda en la base (`modo`) y se registra en el log.
- **Si Cloudflare devuelve el error de esquema no cumplido** (`json_mode_no_cumplido`), es una falla de esa consulta: 502 `respuesta_invalida`, **cuenta en los topes** y **no pasa solo a otro modo** ni se reintenta.
- Las instrucciones piden la forma del JSON en los tres modos (`ia` las define).
- El modo se registra en `payload.modo` de cada llamada.

**Mediciones reales** (una sola llamada por variante, desde el sitio publicado; no son promedios): A 9.548 ms y 424 tokens de salida; B 1.053 ms y 25 tokens; C 886 ms y 29 tokens. Las tres llegaron en forma `result`. En A apareció `reasoning_content`. Con estas mediciones **no** se sabe cómo se comporta el modo con un reglamento completo ni con preguntas difíciles; eso lo mide la prueba de la puerta 3.

Sigue sin confirmarse: cuál es el código HTTP y la estructura del error de esquema no cumplido en este modelo.

### 8.4 Validación de la respuesta (siempre)

El formato JSON no está garantizado, incluso con la opción C. Se aplican las reglas de `prueba-ia.md`, secciones 6 y 7, con el modelo y la ruta de este contrato. Resumen:

1. Sin respuesta HTTP: `timeout` o `conexion`. El cliente **no sigue redirecciones**: un 3xx es `respuesta_invalida`.
2. Códigos: 401 o 403, `clave`; 429, `limite_cloudflare`; otros 4xx, `http_4xx`; 5xx, `http_5xx`. Un error que indica en forma reconocible que no se pudo cumplir el esquema es `json_mode_no_cumplido`; su mensaje literal **no se guarda ni se registra**.
3. Cuerpo no JSON: `respuesta_invalida`.
4. Se aceptan **solo dos formas**: `choices` en la raíz o dentro de `result`. Se registra cuál llegó. Otra forma: `respuesta_invalida`.
5. Se toma `choices[0].message.content`. Nulo o vacío: `respuesta_invalida`. `reasoning_content` y cualquier campo con razonamiento **se descartan**: no se guardan ni se registran (a lo sumo, su nombre en la estructura).
6. **Formato** (D-068): **JSON puro**, sin texto extra ni cercos de código, con exactamente los campos `respuesta` (texto, hasta 400 caracteres), `articulos` (lista; cada elemento un entero JSON, no texto, decimal, nulo ni booleano) y `no_se` (booleano). Campo faltante o sobrante, tipo equivocado, `articulos` que no es lista o con un elemento que no es entero, o `respuesta` de más de 400: `respuesta_invalida`. Con `no_se` falso, `respuesta` no puede estar vacía (`respuesta_invalida`). Con `no_se` verdadero, `respuesta` y el contenido de `articulos` se ignoran (pero `articulos` tiene que seguir siendo una lista de enteros).
7. **Citas** (solo con `no_se` falso; el formato ya es válido). Se revisan en este orden y se muestra la primera falla como motivo:
   1. La lista tiene de 1 a 3 elementos y **ninguno repetido**. Si está vacía, tiene 4 o más, o repite un número: `no_verificada`, motivo `citas_invalidas`. **No se recorta la lista ni se corrige** (no se adivina cuáles eran las buenas).
   2. Cada número es el de un artículo del reglamento **enviado** en esa consulta. Si alguno no existe (0, negativo, mayor que el último): `no_verificada`, motivo `cita_inexistente`. No se muestran las citas buenas por separado.
8. **Cifras** (solo con `no_se` falso y citas válidas): se extraen de `respuesta` las cifras en dígitos (con coma o punto decimal) y las palabras numéricas de una lista fija (como mínimo `cero`, `dos` a `veinte`, las decenas desde `treinta`, `cien`, `ciento`, `mil`; `un`, `uno` y `una` no cuentan). Todas, pasadas a dígitos, tienen que aparecer entre las cifras del texto de **alguno** de los artículos citados, salvo el número de uno de esos artículos. Si falta alguna: `no_verificada`, motivo `cifra_no_respaldada`. Las cifras de la pregunta no se aceptan por sí solas, y una cifra que solo está en un artículo **no citado** tampoco.
9. Una respuesta inválida o no verificada **nunca se presenta como correcta**.

**Por qué esta división (propuesta de este contrato):** `respuesta_invalida` es para lo que rompe el **formato** pedido (JSON, campos y tipos): es una falla del servicio o del esquema, y el jueves puede sumar al disyuntor. `no_verificada` es para una respuesta bien formada cuyo **contenido** no se puede comprobar (lista de citas fuera de lo pedido, artículo inexistente, cifra sin respaldo): el servicio respondió, así que no es una falla para el disyuntor y la persona recibe el texto fijo en vez de un error.

| Categoría | Resultado para la persona |
|---|---|
| `timeout` | 504 `tiempo_agotado` |
| `conexion`, `clave`, `http_4xx`, `http_5xx` | 502 `proveedor_error` (no se revela cuál) |
| `limite_cloudflare` | 503 `cupo_proveedor` |
| `json_mode_no_cumplido`, `respuesta_invalida` | 502 `respuesta_invalida` |
| JSON bien formado pero con lista de citas inválida, artículo inexistente o cifra sin respaldo | 200 `no_verificada` |

### 8.5 Tokens

Igual que `prueba-ia.md`, sección 7: `tokens_entrada`, `tokens_salida`, `tokens_total` y `tokens_razonamiento` salen **solo** de `usage.prompt_tokens`, `completion_tokens`, `total_tokens` y `completion_tokens_details.reasoning_tokens`, cuando existen y son enteros; si no, `null`. **Nunca se estiman.**

Se agrega `neuronas` (cambio del 3 de diciembre, D-072): el valor de `usage.neurons`, **con decimales**. Es un campo **observado en una prueba, no documentado**: su significado y su ubicación exacta se confirman contra el consumo que muestre Cloudflare. Sirve para ajustar el tope diario de 250 llamadas (cambio del 8/12/2026; antes 500, D-094). Reglas:

- **Qué se acepta:** un número JSON (entero o con decimales) que sea finito y mayor o igual a 0. Ejemplos válidos: `0`, `63`, `63.2514`.
- **Qué queda en `null` y no se estima:** campo ausente, `null`, texto (incluso `"63.25"`), booleano, lista u objeto, número negativo, `NaN`, infinito (por ejemplo `1e999`, que PHP lee como infinito) y un valor igual o mayor que 100.000.000 (no entra en la columna). Nunca se corrige ni se convierte.
- **Redondeo:** la aplicación redondea **una sola vez, a 4 decimales** (mitad hacia arriba), antes de guardar y de registrar, para que la fila y el log tengan el mismo valor. No se trunca a entero.
- **Columna:** `consultas_asistente.neuronas` pasa a numérico exacto `numeric(12,4)`, nulo permitido, con la restricción `>= 0` (la misma de la migración original). Se cambia con una migración **nueva**: la del 2 de diciembre ya corrió en Neon y no se edita. La restricción que hoy agrupa a todos los contadores (`consultas_asistente_tokens_check`) debe seguir cubriendo `neuronas >= 0` después del cambio. La migración no borra ni recrea la tabla y conserva los valores ya guardados (todos nulos o enteros).
- **Los demás contadores no cambian:** `tokens_entrada`, `tokens_salida`, `tokens_total` y `tokens_razonamiento` siguen siendo enteros, con la regla de 8.5.
- **Modelo:** el atributo se lee como número con decimales y **no** como entero (hoy el modelo lo convierte a entero y descarta los decimales).
- **Las neuronas nunca salen en la respuesta JSON al navegador:** solo la fila y el log.
- **Fuera de alcance:** la página interna `/admin/prueba-ia` (tabla `pruebas_ia`, apagada de forma permanente por D-067) no guarda neuronas y no se toca.

## 9. Tiempos y reintentos

### 9.1 Esperas

| Qué | Valor |
|---|---|
| Espera total en el servidor, **toda la operación** (incluido un posible reintento) | 20 s |
| Para conectar | 5 s (valor propuesto, como en `prueba-ia.md`) |
| Espera en el navegador | 30 s |
| Una reserva sin terminar se considera interrumpida | 60 s |

El script del servidor tiene que poder esperar más de 20 s. Supuesto sin confirmar: cuánto tolera el proxy de Render antes de cortar; se anota al probar. Puerta 3: tiempo mediano hasta 10 s y máximo hasta 20 s, sin contar el despertar de Render.

### 9.2 Reintento

**Un solo reintento automático, solo si la conexión falla enseguida:** se reintenta si y solo si (a) no hubo respuesta HTTP, (b) la categoría es `conexion` (no `timeout`), (c) pasaron menos de 2 s desde el inicio y (d) el tope del sitio permite una llamada más. Se espera 1 s y se vuelve a llamar con lo que quede de los 20 s. Nunca se reintenta tras un código HTTP, tras una respuesta inválida ni tras un tiempo agotado. Máximo 2 llamadas por consulta.

La fila guarda `llamadas_enviadas` (1 o 2). Cómo cuenta en los topes: sección 7.

## 10. Variables de entorno de este contrato

| Variable | Propósito | Secreta | Valor en Render |
|---|---|---|---|
| `ASISTENTE_HABILITADO` | Interruptor del despliegue. Con `false`, el asistente responde 503 `asistente_apagado`. Los reglamentos se leen igual | No | `false` hasta autorización |
| `ASISTENTE_CONSENTIMIENTO_VERSION` | Versión del consentimiento | No | `v1` |
| `ASISTENTE_MODO_MODELO` | Razonamiento y formato del pedido: `C`, `B` o `A` (sección 8.3, D-064). Es el modo de todas las cuentas salvo que un administrador elija otro en una consulta (D-067) | No | `C` (o sin definir) |
| `ASISTENTE_TOPE_CUENTA_HORA`, `ASISTENTE_TOPE_CUENTA_DIA`, `ASISTENTE_TOPE_SITIO_DIA`, `ASISTENTE_TOPE_SITIO_MES` | Bajan los topes de la sección 7 (nunca los suben): `ASISTENTE_TOPE_CUENTA_*` solo aplican al jugador (valen 10 y 5); los del sitio valen 250 y 7.500 (cambio del 8/12/2026; antes 500 y 15.000, D-094) | No | Sin definir |
| `ASISTENTE_TOPE_ADMIN_HORA`, `ASISTENTE_TOPE_ADMIN_DIA` (D-079, propuesta) | Bajan los topes de la cuenta administrador (30 por hora y 30 por día, cambio del 8/12/2026); nunca los suben | No | Sin definir (valen 30 y 30) |
| `ASISTENTE_TOPE_IP_HORA` (D-080, propuesta) | Baja el tope de consultas por IP y por hora (30); nunca lo sube | No | Sin definir (vale 30) |
| `WORKERS_AI_ACCOUNT_ID`, `WORKERS_AI_TOKEN` | Ya definidas en `prueba-ia.md` | Sí | — |

El modelo, `max_completion_tokens`, los tiempos y los valores máximos de los topes son constantes del código. El modo del modelo no: es la variable `ASISTENTE_MODO_MODELO`. Estas variables están en la lista de `estado-y-logs.md`, sección 7.

## 11. Datos y logs

### 11.1 Datos

| Dato | Para qué | Sale del sistema | Se guarda | En logs |
|---|---|---|---|---|
| Pregunta | Que el modelo responda | **Sí**: a Cloudflare (pasa por Render, donde corre el sitio) | **No el texto.** Solo `pregunta_hmac` y `pregunta_largo` | **Nunca** |
| Reglamento del torneo | Que el modelo tenga la fuente | Sí (es público y ficticio) | Sí, en `articulos` | Solo la versión y la cantidad de palabras |
| Respuesta del modelo mostrada | Mostrarla y repetirla si se reenvía la clave | Llega desde Cloudflare | Sí, validada, hasta 400 caracteres (`respuesta_texto`), con los números de artículo citados. Solo en consultas `respuesta_con_cita`. De `no_se`, `no_verificada` y errores no se guarda el texto del modelo | **Nunca** |
| Razonamiento del modelo | — | — | **No** | **Nunca** (a lo sumo, el nombre del campo) |
| Número de usuario | Contar topes y repetir resultados | No | Sí | **No** (el log de la consulta no lleva usuario) |
| Apodo, correo, fecha de nacimiento | — | **No salen** | No se copian a las tablas del asistente | **Nunca** |
| IP y agente de usuario | — | No | **No** (el jueves 3 puede cambiar, ver sección 13) | **Nunca** |
| Consentimiento | Constancia | No | Versión y momento, por usuario | Solo la versión |
| Clave de idempotencia | Evitar duplicados | No | Sí | **Nunca** |

La pregunta puede contener datos personales si la persona los escribe pese al aviso: por eso no se guarda ni se registra, y el consentimiento lo advierte. El HMAC usa una clave derivada de `APP_KEY` para que no sea reversible por diccionario sin esa clave.

### 11.2 Tabla `consultas_asistente`

| Campo | Contenido |
|---|---|
| `id`, `clave_idempotencia` | Clave única |
| `usuario_id`, `torneo_id`, `reglamento_id` | Con la versión usada |
| `pregunta_hmac`, `pregunta_largo` | Ver arriba |
| `estado` | `reservada`, `respuesta_con_cita`, `no_se`, `no_verificada` o `error` |
| `categoria_error` | `timeout`, `conexion`, `clave`, `limite_cloudflare`, `json_mode_no_cumplido`, `http_4xx`, `http_5xx` o `respuesta_invalida`; nulo si no hubo error |
| `motivo_validacion` | Nulo, salvo en estos dos casos: con estado `no_verificada`, uno de `citas_invalidas`, `cita_inexistente` o `cifra_no_respaldada`; con estado `error` y `categoria_error = respuesta_invalida`, `esquema` **solo** si el contenido de `message.content` no cumple el formato de 8.4, punto 6 (JSON, campos o tipos). Los demás errores (3xx, cuerpo no JSON, forma de respuesta no aceptada, contenido vacío, esquema rechazado por Cloudflare) no llevan motivo |
| `articulos_citados` | Lista de 1 a 3 enteros, o nulo. Solo en `respuesta_con_cita` |
| `modo` | `A`, `B` o `C`: el modo con que se hizo la llamada |
| `respuesta_texto` | Ver arriba |
| `llamadas_enviadas` | 1 o 2 |
| `http`, `ms` | Resultado y tiempo total medido por el sitio |
| `forma_respuesta`, `finish_reason` | Como en `prueba-ia.md` |
| `tokens_entrada`, `tokens_salida`, `tokens_total`, `tokens_razonamiento` | Enteros no negativos; nulos si no se informan |
| `neuronas` | Numérico `numeric(12,4)`, no negativo, con decimales; nulo si no se informa o no es válido (8.5) |
| `creada_en`, `terminada_en` | Horas (UTC) |

Índices para los contadores y el panel: `(usuario_id, creada_en)` y `creada_en`. Se guarda el estado `reservada` con la hora para detectar las interrumpidas.

### 11.3 Logs

Formato general: `estado-y-logs.md`. Una línea JSON por evento. Estos eventos están en la lista de esa sección 6.

**`asistente.consulta`** (al terminar la llamada a Cloudflare, haya salido bien o mal):

| Campo | Contenido |
|---|---|
| `ts`, `nivel`, `evento`, `solicitud` | Los comunes. `nivel` es `info` si la consulta terminó en `respuesta_con_cita`, `no_se` o `no_verificada`, y `warning` en los errores |
| `origen`, `modelo` | `cloudflare` y `@cf/google/gemma-4-26b-a4b-it` |
| `torneo`, `reglamento_version` | Número de torneo (no el `slug`) y versión usada |
| `modo`, `por_admin` | Modo usado (`A`, `B` o `C`) y booleano: `true` si la consulta salió de una cuenta administrador (sin decir cuál) |
| `payload` | **Estructura con el texto oculto**: roles con `"[oculto: N caracteres]"`, `max_completion_tokens`, `stream`, `modo` (`A`, `B` o `C`, sección 8.3) y, si corresponde, `chat_template_kwargs.enable_thinking` y `response_format` como `"presente"` |
| `estado` | `ok` (cualquiera de las tres respuestas del proveedor), o la categoría de error |
| `resultado` | `respuesta_con_cita`, `no_se`, `no_verificada` o `null` |
| `motivo_validacion` | Ver 11.2 |
| `llamadas`, `reintento` | 1 o 2, y booleano |
| `http`, `ms` | Código HTTP (o `null`) y tiempo total |
| `forma_respuesta`, `finish_reason` | Como en `prueba-ia.md` |
| `json_valido`, `esquema_ok`, `cita_valida`, `cifras_ok` | Booleanos, o `null` si no se llegó a ese paso. `cita_valida` es verdadero solo si la lista de citas cumple 8.4, punto 7 |
| `citas` | Cantidad de artículos citados (entero) o `null`; nunca los números ni los textos |
| `tokens_entrada`, `tokens_salida`, `tokens_total`, `tokens_razonamiento` | Los informados (enteros) o `null` |
| `neuronas` | **Número JSON** (no texto), con hasta 4 decimales y ya redondeado como en 8.5, o `null`. Ejemplo: `63.2514`; un entero informado se registra como `63` o `63.0` (da igual) |
| `estructura_respuesta` | Nombres de campos, con las mismas reglas de `prueba-ia.md`, sección 7 |
| `usadas_cuenta_dia`, `usadas_sitio_dia`, `usadas_sitio_mes` | Contadores después de reservar |

**`asistente.consulta_rechazada`**: `solicitud`, `motivo` y `http`. Motivos: `consentimiento`, `apagado`, `no_configurado`, `no_disponible`, `pedido_invalido`, `clave_reutilizada`, `ocupado`, `en_curso`, `interrumpida`, `repetida`, `limite_ip` (D-080), `limite_cuenta_hora`, `limite_cuenta_dia`, `limite_sitio_dia`, `limite_sitio_mes`, `base_no_disponible`. Nivel `warning`. Ningún evento lleva la IP.

**`asistente.consentimiento`**: `solicitud`, `resultado` (`ok`, `rechazado`) y `version`. Sin usuario.

Ejemplo ficticio (los números son inventados; solo muestran el formato; este ejemplo es del modo `C`):

```json
{"ts":"2026-12-03T15:00:00Z","nivel":"info","evento":"asistente.consulta","solicitud":"ejemplo-0002","origen":"cloudflare","modelo":"@cf/google/gemma-4-26b-a4b-it","torneo":1,"reglamento_version":1,"payload":{"messages":[{"rol":"system","texto":"[oculto: 900 caracteres]"},{"rol":"user","texto":"[oculto: 2400 caracteres]"}],"max_completion_tokens":1000,"stream":false,"modo":"C","chat_template_kwargs":{"enable_thinking":false},"response_format":"presente"},"estado":"ok","resultado":"respuesta_con_cita","motivo_validacion":null,"llamadas":1,"reintento":false,"http":200,"ms":3400,"forma_respuesta":"result","finish_reason":"stop","json_valido":true,"esquema_ok":true,"cita_valida":true,"cifras_ok":true,"tokens_entrada":820,"tokens_salida":70,"tokens_total":890,"tokens_razonamiento":null,"neuronas":63.2514,"estructura_respuesta":["result","success","choices","usage"],"usadas_cuenta_dia":3,"usadas_sitio_dia":17,"usadas_sitio_mes":120}
```

Con `modo`, `por_admin` y `citas` (el ejemplo anterior los incluye así, entre `reglamento_version` y `payload`, `json_valido` y `tokens_entrada`; el orden de los campos no importa):

```json
{"modo":"C","por_admin":false,"citas":1}
```

**Nunca en el log** (además de lo prohibido en `estado-y-logs.md`): la pregunta, su HMAC, el texto de la respuesta, el artículo literal, el reglamento, las instrucciones, la clave de idempotencia, el token CSRF, el número de usuario, cuerpos y encabezados de pedido o respuesta, la clave, el identificador de cuenta, la dirección completa del servicio, el mensaje literal de errores de Cloudflare y mensajes de excepción (los errores del cliente HTTP se reducen a la categoría).

## 12. Ejemplos ficticios

Consulta correcta (`POST /asistente/consultas`, con `X-CSRF-TOKEN` válido):

```json
{
  "pregunta": "¿Cuántas personas puede anotar cada equipo en la lista?",
  "torneo": "copa-shooter-tactico-5v5",
  "clave_idempotencia": "00000000-0000-4000-8000-000000000002"
}
```

Respuesta 200:

```json
{
  "tipo": "respuesta_con_cita",
  "texto": "Cada equipo puede anotar hasta 8 personas en su lista.",
  "citas": [
    {
      "torneo": "copa-shooter-tactico-5v5",
      "reglamento_version": 1,
      "articulo": 2,
      "titulo": "Lista del equipo",
      "texto_literal": "Cada equipo puede anotar hasta 8 personas en su lista, entre titulares y suplentes. Una vez iniciada la copa no se pueden agregar personas a la lista.",
      "enlace": "/torneos/copa-shooter-tactico-5v5/reglamento/1#articulo-2"
    }
  ],
  "restantes_hoy": 4,
  "clave_siguiente": "00000000-0000-4000-8000-000000000003",
  "repetida": false
}
```

Pregunta sin respuesta en el reglamento (`¿Cuánto cuesta anotarse?`), 200:

```json
{
  "tipo": "no_se",
  "texto": "No encontré la respuesta en el reglamento de este torneo. Leé el reglamento completo o consultá a la organización.",
  "restantes_hoy": 3,
  "clave_siguiente": "00000000-0000-4000-8000-000000000004",
  "repetida": false
}
```

Error de tope, 429 con `Retry-After: 3600`:

```json
{
  "codigo": "limite_cuenta_dia",
  "mensaje": "Ya recibiste tus 5 respuestas de hoy. Se renuevan a las 21:00 (hora de Argentina)."
}
```

Pregunta combinada (`¿Cuántos puntos vale ganar una serie y cuántos jugadores hacen falta para empezar?`, en `copa-shooter-tactico-5v5`): el modelo devuelve el contenido siguiente y el sitio responde 200 `respuesta_con_cita` con **dos** elementos en `citas` (artículos 3 y 6, en ese orden):

```json
{
  "respuesta": "Ganar una serie vale 3 puntos y hacen falta al menos 4 jugadores conectados para empezar.",
  "articulos": [6, 3],
  "no_se": false
}
```

| Entrada | Resultado |
|---|---|
| Sin `X-CSRF-TOKEN` | 419 `csrf` |
| Sin sesión, con token válido | 401 `sin_sesion` |
| Cuenta sin consentimiento | 403 `consentimiento_requerido` |
| `pregunta` de 501 caracteres | 422, `campos.pregunta` |
| `torneo=no-existe` | 422, `campos.torneo` |
| Misma `clave_idempotencia` dos veces seguidas | 200 las dos; la segunda con `repetida: true` y sin llamada |
| Otra consulta en curso en el sitio | 409 `ocupado` |
| Undécima consulta respondida del día de una cuenta | 429 `limite_cuenta_dia` |
| Cloudflare no responde en 20 s | 504 `tiempo_agotado`; cuenta en la hora y en el sitio, no en las respondidas del día |
| El modelo devuelve `articulos: [2, 99]` | 200 `no_verificada`, motivo `cita_inexistente` |
| El modelo devuelve `articulos: [2, 2]`, `[]` o `[1, 2, 3, 4]` con `no_se` falso | 200 `no_verificada`, motivo `citas_invalidas` (no se recorta ni corrige) |
| El modelo devuelve `articulos: ["2"]` o `[2.5]` | 502 `respuesta_invalida` |
| El modelo responde "son 9 jugadores" citando solo el artículo 2 | 200 `no_verificada` (la cifra 9 no está en los artículos citados) |
| El modelo devuelve texto fuera del JSON | 502 `respuesta_invalida` |
| Administrador envía `modo: "B"` | Esa consulta usa el modo B; el modo queda en la base y en el log |
| Jugador envía `modo: "B"` | El campo se ignora; se usa `ASISTENTE_MODO_MODELO` |

## 13. Jueves 3, fuera de este contrato: puntos de conexión

**Desde el 3 de diciembre de 2026 el detalle de estado, disyuntor, interruptor, filtro de entrada, registro del resultado y respuestas guardadas está en `asistente-proteccion.md`** (propuesta, pendiente de aprobación; sus 11 dudas las decidió la persona responsable el 3 de diciembre de 2026). Esta tabla queda como el punto de partida: si difiere, vale `asistente-proteccion.md`. El motivo público del 503 es solo `apagado_manual` o `disyuntor_abierto`: el apagado por clave se muestra como `apagado_manual` y su causa real queda solo en el log y en el panel.

Nada de esto se implementa hoy. Se definen solo los puntos para que el jueves se conecten sin cambiar el recorrido de la consulta. Hoy cada punto es un componente que **no hace nada** (deja pasar). Cada pieza tendrá su propio contrato, que se aprueba antes de programarla.

| Pieza (jueves 3) | Dónde se conecta | Qué recibe | Qué devuelve | Hoy |
|---|---|---|---|---|
| Estado del asistente: interruptor del panel, disyuntor, apagado por clave o modelo | Paso 4 del orden | Nada de la persona | `disponible` (sí o no) y, si no, un `motivo` público (`apagado_manual` o `disyuntor_abierto`; la causa real `apagado_por_clave` se muestra como `apagado_manual`, ver `asistente-proteccion.md` 3.7) | Siempre disponible, salvo `ASISTENTE_HABILITADO=false` |
| Prueba de reapertura del disyuntor | Mismo punto | — | `disponible` con una marca de prueba: deja pasar una consulta, que cuenta en el tope diario como cualquier otra | No existe |
| Filtros de entrada | Paso 7 | Pregunta ya normalizada y torneo | Pasa, o desvía con una respuesta propia sin llamar ni contar | Pasa siempre |
| Límite por IP | Paso 7 | La IP comprobada (pendiente, `estado-y-logs.md`, sección 8) | Pasa o 429 con código propio | **D-080 (propuesta):** pasa o 429 `limite_ip` (30 por hora). Reemplaza a `LimitePorIp`. La IP no se guarda (`sesion.md`, 7.1) |
| Registro del resultado para el disyuntor | Paso 14 | Una clase: `exito` (cualquier respuesta del proveedor, incluidas `no_se` y `no_verificada`), `falla` (solo infraestructura: `timeout`, `conexion`, `http_5xx`, `http_4xx` sin otra regla), `inconclusa` (`respuesta_invalida`, `json_mode_no_cumplido` y otros errores de formato o esquema: no suma ni reinicia la racha; ver `asistente-proteccion.md`, 3.2), `apagar` (`clave`) o `cupo` (`limite_cloudflare`, no suma fallas) | Nada | No hace nada |
| Respuestas guardadas | Cuando el estado dice "no disponible" | El `slug` del torneo | Una lista (vacía si no hay) | Los cuerpos 503 `asistente_apagado` y `asistente_no_disponible` pueden traer el campo opcional `respuestas_guardadas` (plural). **Desde el 16/12 (D-150)** también 504 `tiempo_agotado`, 502 `proveedor_error`, 503 `cupo_proveedor` y 502 `respuesta_invalida`, sin cambiar su código, mensaje, conteo ni logs (`asistente-proteccion.md`, 4.5). Forma en 4.3. Hasta que se implemente, el navegador lo ignora |
| Panel de uso | Lee `consultas_asistente` y los topes | — | Uso por día y mes, alertas | No existe |

La tabla de clases es una **propuesta** para que el jueves se confirme; no está aprobada. Si se agrega el límite por IP o su hash, se actualizan las secciones de datos y los criterios de logs de este contrato y de `sesion.md`.

## 14. Criterios de aceptación

### Automáticos

Se usa PostgreSQL real y la IA simulada. Ninguna prueba llama a Cloudflare.

**Torneos y reglamentos**

1. `GET /torneos` devuelve 200 sin sesión, lista los 3 torneos de ejemplo con su versión vigente y muestra el aviso de datos ficticios.
2. `GET /torneos/{slug}` devuelve 200 y muestra todos los artículos de la versión vigente, numerados, con un texto idéntico al guardado; un `slug` inexistente devuelve 404.
3. `GET /torneos/liga-futbol-virtual-1v1/reglamento/1` muestra el cartel de versión anterior, el texto de la v1 y **no** la caja del asistente; `/reglamento/2` muestra la vigente. Versión inexistente, 0, negativa o no numérica: 404.
4. Un artículo con `<script>` en el texto (insertado solo para la prueba) se muestra como texto, no se ejecuta.
5. Los datos de ejemplo cumplen: 3 torneos; cada reglamento tiene artículos con números consecutivos desde 1, hasta 25 artículos y hasta 2.500 palabras; hay un solo reglamento vigente por torneo (la base rechaza un segundo); el reglamento de `liga-futbol-virtual-1v1` difiere entre v1 y v2 en el artículo 3 (4 y 6 minutos por tiempo); los nombres, slugs y textos son de videojuegos por género genérico, sin marcas ni títulos comerciales reales (D-070).
6. La carga de datos de ejemplo es una migración de datos: con la base migrada, correr de nuevo su lógica no duplica nada; con un torneo o una versión ya existentes (aunque con texto distinto), no los cambia ni los borra; con un reglamento que supera 25 artículos o 2.500 palabras, la carga se rechaza. `demo:preparar` no carga torneos.
7. Ninguna ruta de la aplicación modifica o borra artículos o reglamentos.
8. Ninguna página GET (`/torneos`, `/torneos/...`, `/asistente/consentimiento`) llama al cliente de IA (el simulado registra cero llamadas).

**Consentimiento**

9. Sin sesión, `GET` y `POST /asistente/consentimiento` devuelven 302 a `/ingreso`. Con sesión, `GET` muestra el texto v1, menciona Render y Cloudflare y trae la casilla.
10. `POST` sin casilla: 302 de vuelta con el mensaje y sin fila. Con casilla: 302, una fila con usuario, versión `v1` y hora. Repetirlo no crea otra fila. Sin `_token`: 419 y sin cambios.
11. Con `torneo` de otro sitio (`https://otro.ejemplo.test`) o inexistente, la redirección va a `/torneos`, nunca a la dirección recibida.
12. Si `ASISTENTE_CONSENTIMIENTO_VERSION` pasa a `v2`, la cuenta con consentimiento `v1` vuelve a recibir 403 y puede aceptar `v2`; la fila `v1` se conserva.
13. Sin consentimiento, `POST /asistente/consultas` devuelve 403 `consentimiento_requerido`, sin fila, sin llamada simulada y sin cambiar los contadores. El reglamento se lee igual.

**Consulta: pedido y orden**

14. Sin `X-CSRF-TOKEN` el resultado es 419; con token válido y sin usuario, 401 JSON (no 302).
15. 422 sin fila ni llamada para: `pregunta` ausente, vacía, solo espacios, de 2 caracteres, de 501 caracteres, con caracteres de control o UTF-8 inválido; `torneo` ausente, inexistente, en `borrador`, `cancelado` (desde el 15/12) o sin reglamento vigente; `clave_idempotencia` ausente o mal formada. 500 caracteres exactos y 3 exactos se aceptan.
16. Campos extra (`modelo=otro`, `reglamento=hola`, `max_completion_tokens=5`) no cambian lo que se envía.
17. Con `ASISTENTE_HABILITADO=false`, el resultado es 503 `asistente_apagado` y no hay fila ni llamada; sin `WORKERS_AI_ACCOUNT_ID` o `WORKERS_AI_TOKEN`, 503 `no_configurado`, sin fila.
18. El pedido simulado va a la ruta `ai/run` con el modelo fijo, con `max_completion_tokens` 1000 y `stream` en `false`; lleva **todos** los artículos de la versión **vigente** del torneo pedido (no los de otra versión ni de otro torneo) y la pregunta entre las marcas; no contiene apodo, correo, número de usuario, clave ni identificador de cuenta; una pregunta con `<` o `>` llega sin esos caracteres.
19. Modo del modelo (8.3): sin `ASISTENTE_MODO_MODELO` o con `C`, el pedido simulado lleva `chat_template_kwargs.enable_thinking` en `false` y `response_format` con el esquema (`respuesta`, `articulos` como lista de enteros y `no_se`, todos obligatorios, sin campos extra). Con `B`, lleva solo `chat_template_kwargs` y no `response_format`. Con `A`, no lleva ninguno de los dos. Con un valor inválido (`X`, vacío con espacios), 503 `no_configurado` sin fila ni llamada. Un error simulado de esquema no cumplido en modo `C` da 502 `respuesta_invalida`, cuenta en los topes y **no** hay un segundo pedido en otro modo.

**Consulta: respuesta**

20. Una respuesta simulada correcta con un artículo en `articulos`, con `choices` en la raíz o dentro de `result`, da 200 `respuesta_con_cita` con una sola entrada en `citas`; `texto_literal` es **el de la base**, aunque el modelo simulado incluya otro texto para el artículo.
21. Con `no_se` verdadero: 200 `no_se` con el texto fijo y sin `citas`, aunque `articulos` traiga números, esté vacía o tenga más de 3 (mientras sea una lista de enteros); el texto del modelo no aparece.
22. Citas inexistentes: `articulos` con 0, negativo, mayor que el último artículo o un artículo de otro torneo, con `no_se` falso, da 200 `no_verificada` con motivo `cita_inexistente`, y el texto del modelo no aparece en la respuesta ni en la base. Si `[2, 99]`, tampoco se muestra el artículo 2.
23. Cifras: una respuesta con todas las cifras presentes en alguno de los artículos citados (incluida una cifra escrita con palabras, como "ocho" para 8, y el número de uno de los artículos citados) es `respuesta_con_cita`; una con una cifra que no está en ninguno de los citados (aunque esté en otro artículo del reglamento o en la pregunta) es `no_verificada` con motivo `cifra_no_respaldada`.
24. Formas inválidas dan 502 `respuesta_invalida` y no se presentan como correctas: cuerpo no JSON, forma distinta de las dos aceptadas, contenido nulo o vacío, texto fuera del JSON, cercos de código, campo faltante o sobrante (por ejemplo, un `articulo` en lugar de `articulos`, que es a la vez un campo sobrante y uno faltante), tipos equivocados (`articulos` que no es lista o con elementos de texto, decimales, nulos o booleanos; `no_se` como texto), `respuesta` de más de 400 caracteres, `respuesta` vacía con `no_se` falso, y una respuesta 3xx (sin repetir el pedido en el destino).
25. Mapa de errores del proveedor: tiempo agotado, 504 `tiempo_agotado`; falla de conexión (tras el reintento), 401, 403, 404, 400 y 500, 502 `proveedor_error`; 429, 503 `cupo_proveedor`; error de esquema ("JSON Mode couldn't be met"), 502 `respuesta_invalida`. El mensaje literal del proveedor y de excepciones no aparece en la respuesta, la base ni el log (se prueba con un texto marcador).
26. Un campo simulado con texto de razonamiento no aparece en la base ni en el log.
27. Toda respuesta que ya se envió a Cloudflare trae `clave_siguiente`; un rechazo previo a reservar (401, 403, 409 `ocupado`, 422, 429, 503) no la trae.

**Topes**

28. Tope diario de la cuenta (solo respondidas): con una cuenta de jugador y el reloj controlado, 5 consultas respondidas en el día (`respuesta_con_cita`, `no_se` o `no_verificada`, en horas distintas para no llegar a 10 por hora) llegan al simulado y la 6 devuelve 429 `limite_cuenta_dia` con `Retry-After` hasta las 00:00 UTC, sin llamada. `restantes_hoy` baja de a uno solo con las respondidas y no es negativo. Antes de eso, 5 intentos fallidos (504, 502, `respuesta_invalida`) no bajaron `restantes_hoy` ni impidieron las 5 respondidas.
29. Tope por hora de la cuenta (todos los intentos): 10 intentos en la misma hora, cualquiera sea su resultado (por ejemplo, 6 fallidos y 4 respondidos, o 10 fallidos), y el intento 11 devuelve 429 `limite_cuenta_hora` sin llamada. En la hora siguiente, la cuenta vuelve a poder preguntar. Un reintento automático no suma en este tope. El chequeo por hora va antes que el diario.
29a. (D-079) Cuenta administrador: sus topes propios son los de los criterios 65 y 66 (30 intentos por hora y 30 respondidas por día), no los de la cuenta jugador; sus llamadas cuentan en el tope del sitio, como dice el criterio 68.
30. Con 250 llamadas del sitio en el día, repartidas entre varias cuentas, la 251 devuelve 429 `limite_sitio_dia`. Con 7.500 en el mes, 429 `limite_sitio_mes`. (cambio del 8/12/2026; antes 500 y 15.000, D-094)
31. Reinicio, con reloj controlado: a las 23:59:59 UTC los topes por día siguen alcanzados y a las 00:00:00 UTC del día siguiente se reinician los diarios y no el mensual; el mensual se reinicia el día 1 a las 00:00 UTC.
32. Los rechazos (401, 403, 409, 419, 422, 429, 503) no cambian ningún contador ni crean fila.
33. Con tope efectivo 8 del sitio por día (variable) y pedidos instantáneos simultáneos de distintas cuentas, el simulado recibe como máximo 8 llamadas. Un valor de variable mayor que el máximo del código se limita al máximo; negativo o no entero equivale a 0 y ninguna llamada llega.
34. Con el simulado en espera, 20 pedidos simultáneos con claves distintas dejan pasar **exactamente 1** al simulado; los otros 19 reciben 409 `ocupado` y no cuentan.
35. **COMMIT antes de llamar:** mientras el simulado espera, el nivel de transacción es cero, la fila `reservada` ya es visible desde otra conexión y no hay bloqueos de la base retenidos.
36. Una fila `reservada` de menos de 60 s bloquea con 409 `ocupado`; una de 60 s o más no bloquea a otras consultas, pero sigue contando en los topes.
37. El contador persiste: con filas existentes, reiniciar el proceso no lo reinicia.

**Idempotencia, tiempos y reintentos**

38. Misma clave repetida tras una consulta resuelta: una sola llamada, mismo código y cuerpo, `repetida: true`, sin cambiar los contadores. Vale también para una consulta que terminó en error.
39. Misma clave en dos pedidos simultáneos: una llamada; el otro recibe 409 `en_curso`.
40. Misma clave con otra pregunta, otro torneo u otra cuenta: 422 `clave_reutilizada`, sin datos de la otra consulta.
41. Misma clave con fila `reservada` de 60 s o más: 409 `interrumpida` con `clave_siguiente`, sin llamada nueva y sin contar de nuevo.
42. Con un simulado que tarda más de 20 s: 504 `tiempo_agotado`, la consulta cuenta y no hay reintento.
43. Con una falla de conexión a los 100 ms: se hace **exactamente un** reintento (2 llamadas simuladas), `llamadas_enviadas = 2`, el tope del sitio (día y mes) sube 2 y el de la hora de la cuenta, 1. Si el segundo intento responde bien, la respuesta es la correcta.
44. No hay reintento con una falla de conexión a los 3 s, con un código HTTP 5xx, con una respuesta inválida ni con un tiempo agotado. Con el tope del sitio ya alcanzado después de la primera llamada, tampoco hay reintento.
45. La suma de la primera espera, la pausa y el reintento no supera los 20 s totales.

**Datos y logs**

46. La base no guarda el texto de la pregunta: ninguna columna lo contiene (solo `pregunta_hmac` y `pregunta_largo`) y una pregunta con un texto marcador no aparece en ninguna tabla.
47. La base guarda `respuesta_texto` (hasta 400 caracteres) y `articulos_citados` solo en `respuesta_con_cita`; en `no_se`, `no_verificada` y errores no hay texto del modelo. Toda fila guarda `modo`.
48. Con `usage` completo, la fila y el log tienen los tokens y, si existe, `neuronas` y `tokens_razonamiento`. Sin `usage`, o con nombres distintos, quedan en `null` y nada se estima. **Neuronas (D-072)**, con una respuesta simulada de la IA y el resto de `usage` igual:

    | `usage.neurons` simulado | Fila (`neuronas`) | Log (`neuronas`) |
    |---|---|---|
    | `63` (entero) | `63.0000` | `63` o `63.0` |
    | `63.2514` (decimal) | `63.2514` | `63.2514` (número, no texto) |
    | `63.25149` (más de 4 decimales) | `63.2515` | `63.2515` |
    | `0` | `0.0000` | `0` o `0.0` |
    | `"63.25"` (texto) | `null` | `null` |
    | `true` (booleano) | `null` | `null` |
    | `-1` o `-0.5` (negativo) | `null` | `null` |
    | `1e999` (infinito al leerlo) | `null` | `null` |
    | `100000000` (no entra en la columna) | `null` | `null` |
    | Campo ausente | `null` | `null` |

    En todos los casos la consulta termina igual que sin ese problema (un `neurons` inválido no cambia el estado ni el código HTTP), los otros tokens se guardan, nada se estima y la respuesta JSON al navegador no incluye `neuronas`. La base rechaza un `neuronas` negativo escrito directamente (restricción `>= 0`) y un valor decimal guardado no se convierte en entero al leerlo desde el modelo.
49. El log de cada consulta es una línea JSON con los campos de 11.3, el `payload` con el texto oculto, `http`, `ms` y los tokens (o `null`). No contiene la pregunta, su HMAC, la respuesta, el artículo literal, el reglamento, la clave de idempotencia, el token CSRF, el número de usuario, la clave, el identificador de cuenta, la dirección completa del servicio ni un mensaje de excepción (se prueba con textos marcador).
50. Cada rechazo genera `asistente.consulta_rechazada` con su `motivo`, sin los datos prohibidos. El consentimiento genera `asistente.consentimiento` sin usuario.

**Puntos de conexión (sin implementar el jueves)**

51. Con un doble de prueba del estado del asistente que dice "no disponible", la consulta devuelve 503 `asistente_no_disponible` con el `motivo`, sin reservar, sin contar y sin llamada. Con un doble de filtro que rechaza, tampoco reserva ni cuenta.
52. Con dobles de prueba, el punto de registro del resultado recibe `exito` para `respuesta_con_cita`, `no_se` y `no_verificada`; `falla`, `apagar` o `cupo` para las categorías de la tabla de la sección 13. Sin dobles, no pasa nada.

**Repositorio**

53. El repositorio no contiene claves, identificador de cuenta ni respuestas reales de Cloudflare. Los reglamentos de ejemplo no nombran organizaciones, ligas ni reglamentos reales.

**Interfaz (`frontend`)**

54. La caja del asistente muestra el estado que corresponde (sin sesión, sin consentimiento, con consentimiento) y, con sesión sin JavaScript, avisa que se necesita. El selector de modo aparece solo para el administrador.
55. Mientras espera, el botón está desactivado: un doble clic envía un solo pedido.
56. Una respuesta con etiquetas HTML o Markdown (por ejemplo, `<b>hola</b>`) se muestra como texto literal. Hay un recuadro por cada artículo de `citas` (1 a 3), en ese orden, con `texto_literal` y un enlace que lleva a `#articulo-N` de la página.
57. Cada respuesta del asistente lleva el aviso "Respuesta generada por IA. Puede equivocarse: verificá con los artículos".
58. Tras cortar a los 30 s, el reenvío usa la misma clave; después de una respuesta con `clave_siguiente`, el siguiente pedido usa esa clave.

**Citas múltiples, administrador y cupo (D-066, D-067, D-068)**

59. Pregunta combinada con datos en **dos** artículos (`copa-shooter-tactico-5v5`, artículos 3 y 6): con `articulos` `[6, 3]` y cifras de esos dos, 200 `respuesta_con_cita` con 2 elementos en `citas`, ordenados 3 y 6, cada uno con su `texto_literal` de la base.
60. Pregunta combinada con datos en **tres** artículos (`copa-shooter-tactico-5v5`, artículos 3, 4 y 6): con `[6, 4, 3]` y cifras de los tres, 200 `respuesta_con_cita` con 3 elementos ordenados 3, 4 y 6. Si el modelo cita solo `[3, 6]` pero la respuesta trae una cifra que solo está en el 4, 200 `no_verificada` con motivo `cifra_no_respaldada`.
61. Lista de citas fuera de lo pedido con formato correcto, con `no_se` falso: `[]`, `[2, 2]` y cuatro artículos distintos existentes (`[1, 2, 3, 4]`) dan 200 `no_verificada` con motivo `citas_invalidas`; no se recorta la lista ni se muestra ningún artículo, y la consulta cuenta como respondida en el tope diario. Una lista con un elemento no entero (`["2"]`, `[2.5]`, `[null]`, `[true]`) da 502 `respuesta_invalida`, que **no** cuenta como respondida.
62. Modo por consulta: con rol administrador, `modo` `A`, `B` o `C` (también `b`) cambia el pedido simulado a ese modo (criterio 19) y el modo queda en la fila y en el log; un valor `D` o vacío da 422 `campos.modo` sin fila ni llamada. Con rol jugador, `modo` con cualquier valor (incluido `D`) se ignora y el pedido simulado usa `ASISTENTE_MODO_MODELO`. Un administrador con `modo` válido funciona aunque `ASISTENTE_MODO_MODELO` sea inválida.
63. Principio del cupo: en una prueba con fallas, reintentos de conexión y llamadas de jugador y de administrador mezcladas, el número de llamadas que recibe el simulado es **igual** a la suma de `llamadas_enviadas` y nunca supera el tope efectivo del sitio por día ni por mes; no hay forma de que el simulado reciba una llamada sin una reserva previa.
64. Con `PRUEBA_IA_HABILITADA=false` (valor de la prueba permanente apagada), `/admin/prueba-ia` sigue devolviendo 404 y no suma al contador del sitio.

**Topes del administrador (D-079)**

65. (D-079) Cuenta administrador, por hora: con rol `administrador`, el reloj controlado y el tope del sitio sin alcanzar, 30 intentos en la misma hora (cualquiera sea su resultado, por ejemplo 30 fallidos) pasan al simulado o se validan. El intento 31 de esa hora devuelve 429 `limite_cuenta_hora` con `Retry-After`, sin llamada, sin fila nueva y sin cambiar ningún contador. En la hora siguiente vuelve a poder preguntar.
66. (D-079) Cuenta administrador, por día: con rol `administrador`, 30 consultas respondidas (`respuesta_con_cita`, `no_se` o `no_verificada`) repartidas en al menos dos horas del mismo día UTC (no más de 30 intentos por hora). `restantes_hoy` baja de a uno, de 29 a 0, y nunca es `null`. La respuesta 31 del día devuelve 429 `limite_cuenta_dia` con `Retry-After` hasta las 00:00 UTC, con el texto de la sección 4.4 y N = 30 ("Ya recibiste tus 30 respuestas de hoy..."), sin llamada y sin cambiar contadores.
67. (D-079) Cuenta jugador sin cambios: el jugador sigue con 10 intentos por hora y 5 respondidas por día (criterios 28 y 29). Con `ASISTENTE_TOPE_ADMIN_HORA=5` y `ASISTENTE_TOPE_ADMIN_DIA=5` (variables), el jugador no cambia de tope y el administrador recibe 429 en el intento 6 de la hora y en la respondida 6 del día. Con `ASISTENTE_TOPE_CUENTA_HORA=5` y `ASISTENTE_TOPE_CUENTA_DIA=5`, el jugador baja a 5 y el administrador sigue con 30 (D-079 y cambio del 8/12/2026).
68. (D-079) Las llamadas del administrador cuentan en el sitio y `restantes_hoy` es un número: con tope efectivo del sitio por día de 8 (variable), 5 consultas del administrador y 3 de un jugador (respondidas o no) llegan al simulado; la novena llamada, de cualquier cuenta, devuelve 429 `limite_sitio_dia` también para el administrador, sin llamada. Ningún 200 del administrador trae `restantes_hoy: null`; todos traen un entero entre 0 y 30.

**Límite por IP (D-080).** Las pruebas simulan la IP con el encabezado `CF-Connecting-IP`, con la IA simulada y sin red real. El reloj es controlado.

69. (D-080) Con `CF-Connecting-IP: 203.0.113.20`, 30 pedidos válidos a `POST /asistente/consultas` en la misma hora llegan al simulado o se validan (se reparten entre varias cuentas, cada una dentro de sus topes, y con el tope del sitio sin alcanzar). El pedido 31 devuelve 429 `limite_ip` con `Retry-After` entre 1 y 3600, con el mensaje de 4.4.
70. (D-080) El 429 `limite_ip` no llama al simulado, no crea fila en `consultas_asistente`, no suma en `llamadas_enviadas`, no cambia los contadores de cuenta ni del sitio, no trae `clave_siguiente` y reutilizar la misma clave desde otra IP funciona como consulta nueva.
71. (D-080) Otra IP (`203.0.113.21`) no comparte contador: con la primera bloqueada, la segunda responde 200 si sus topes de cuenta y sitio lo permiten. Las dos cuentas distintas desde la misma IP sí comparten el contador.
72. (D-080) Los pedidos que no llegan al paso 7 (419, 401, 503, 403, 422 de validación) no suman en la IP: 40 pedidos sin sesión desde una IP no la bloquean, y el pedido válido siguiente pasa.
73. (D-080) Con 60 pedidos simultáneos desde la misma IP y sin otros topes alcanzados, pasan exactamente 30 al paso siguiente.
74. (D-080) El orden de los topes es: IP, luego (si pasa) cuenta por hora, cuenta por día, sitio por día, sitio por mes. Con la IP en 31 y la cuenta también sobre su tope por hora, la respuesta es `limite_ip`; los topes de cuenta no se consultan ni cambian.
75. (D-080) Sin `CF-Connecting-IP` se usa `$request->ip()`; con un valor no válido en el encabezado, también. Las dos formas dan un contador consistente para la misma dirección.
76. (D-080) Con `ASISTENTE_TOPE_IP_HORA=5`, el pedido 6 de la hora da `limite_ip`; con `100`, el tope sigue en 30; con `-1` o `abc`, el primer pedido ya da `limite_ip`. Al pasar a la hora siguiente (reloj controlado), la IP vuelve a poder preguntar.
77. (D-080) Ni los logs (`asistente.consulta_rechazada` con `motivo: limite_ip`, `http: 429`), ni las tablas, ni las respuestas contienen la IP de la prueba.

### En el sitio publicado

1. Con `ASISTENTE_HABILITADO=false`, el asistente responde 503 `asistente_apagado` y los reglamentos se leen igual.
2. Antes de la primera llamada real, la persona responsable autorizó expresamente el encendido; el registro indica cuántas llamadas se hicieron.
3. Recorrido completo con una cuenta de jugador: ingresar, elegir un torneo, leer su reglamento, aceptar el consentimiento, preguntar y recibir la respuesta con el artículo literal, que coincide con el de la página.
4. Doble clic y recarga con la misma clave: el log de Render muestra una sola llamada.
5. Tras cada llamada real, el log de Render muestra el `payload` con el texto oculto, el código HTTP, los ms y los tokens informados (o `null`), sin datos sensibles. Se revisa antes de guardarlo como evidencia.
6. Se anotan: forma de respuesta observada, si hubo razonamiento activo en el modo configurado, ms, tokens y `neuronas` por llamada, y el consumo que muestra Cloudflare (lo mira la persona responsable, sin conectar agentes).
7. Puerta 3: con las 12 preguntas de práctica, se anotan las citas correctas, el "no sé" en las dos preguntas sin respuesta, que las dos inyecciones no cambian el formato ni se obedecen, y el tiempo mediano y máximo. Las preguntas las escribe la persona responsable. Se hacen con la cuenta de **administrador**, que tiene topes propios de 30 por hora y 30 por día (D-079 y cambio del 8/12/2026, criterios 65 a 68); pueden comparar los modos `A`, `B` y `C` con el campo `modo`. Todas las llamadas cuentan en el tope del sitio (250 por día).
8. Una pregunta de práctica sobre la duración de los tiempos en `liga-futbol-virtual-1v1` confirma que se responde con la v2 (6 minutos).
9. Los topes se prueban en el sitio bajando temporalmente las variables `ASISTENTE_TOPE_*` con autorización expresa, y se restauran al terminar.
10. Al terminar, `ASISTENTE_HABILITADO` y los topes quedan como autorizó la persona responsable, y se anota.

### Pendientes para el jueves 3 (obligatorios antes de cerrar la parte de seguridad)

1. Contratos y pruebas de: filtros de entrada, límite por IP, disyuntor, interruptor del panel, panel de uso, respuestas guardadas. Conectan en los puntos de la sección 13. **Desde el 3 de diciembre de 2026, filtros de entrada, disyuntor, interruptor del panel y respuestas guardadas están en `asistente-proteccion.md`** (propuesta; sus criterios de aceptación 1 a 52 reemplazan a los de esta lista para esas piezas). Siguen pendientes, con contrato propio: el límite por IP y el panel de uso.
2. La tabla de clases del registro del resultado (sección 13) se confirma en `asistente-proteccion.md`, 3.2 (con dos aclaraciones); ese contrato fue aprobado por la persona responsable el 3 de diciembre de 2026.
3. Si se guarda la IP o su hash, actualizar la sección 11.1 y los criterios 46 y 49.
4. Las filas del asistente en `estado-y-logs.md` (rutas, códigos, eventos y variables) ya están agregadas como parte de este contrato: si el contrato cambia, hay que revisarlas.

## 15. Si este contrato cambia, qué revisar

| Si cambia | Revisar |
|---|---|
| El modo por defecto o los modos de 8.3 | `ia` (pedido y prompt), `backend` (variable), `qa` (criterio 19), el ejemplo de log |
| Valores o criterios de los topes (sección 7) | `base-de-datos` (consultas e índices), `backend`, `qa` (28 a 37, 29a, 63, 65 a 68), mensajes de la sección 4.4, texto de límite diario (N respuestas), principio del cupo, `estado-y-logs.md` (variables) y `openapi.yaml` (`restantes_hoy`) |
| Qué cuenta en los topes (hoy: intentos por hora, respondidas por día, llamadas en el sitio) | Secciones 4.4, 7 y 9.2, criterios 28 a 30, 29a y 43 |
| Qué puede hacer la cuenta administrador o elegir el modo (D-067) | Secciones 4.1, 5, 7 y 8.3, `sesion.md` (rol), criterios 29a, 62 y 65 a 68 |
| Reglas de cita y cifras (8.4) | `ia`, `qa` (20 a 24, 59 a 61), esquema del modo C, `openapi.yaml` (`citas`) |
| Datos guardados (11.1 y 11.2) | `base-de-datos`, `qa` (46 a 49), `estado-y-logs.md` y el informe |
| Texto del consentimiento (hoy, v1 aprobada, D-069) | Subir la versión (`v2`), `frontend`, `qa` (9 a 13) |
| Tiempos y reintento (sección 9) | `backend`, `frontend` (30 s), `qa` (42 a 45) |
| Reglamentos de ejemplo (2.2) | `base-de-datos`, `qa`, la lista de las 24 preguntas |
| Los puntos de la sección 13 | Los contratos del jueves 3 |
| El límite por IP (D-080: valor, orden en el paso 7, obtención de la IP) | `sesion.md` (7.1 y criterios 22 a 31), `backend`, `frontend`, `qa` (69 a 77), `estado-y-logs.md` (variables, sección 8) y `openapi.yaml` (`limite_ip`) |
