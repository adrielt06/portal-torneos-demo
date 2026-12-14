# Contrato: perfil e historial

Estado: **aprobado por la persona responsable** el 10 de diciembre de 2026 ("Sí, apruebo"), sobre un resumen del contrato. Antes había respondido las preguntas de la sección 11: historial sin resultados, cambio de apodo bloqueado según el plazo del reglamento, solo el apodo editable y 7 días de espera entre un cambio de apodo y el siguiente.

Proyecto: Portal de Torneos — demo académica. Todos los datos de este documento son ficticios.

Origen del alcance: segunda de las funciones sumadas en `D-090`. El diseño de la Entrega 1 (`RF-07`, `RF-08`, `CU-03`) es solo referencia; la comparación está en la sección 2. Los IDs `RN-PH-nn` son **locales de este contrato**.

La sesión, la tabla `users` y las reglas del apodo están en `sesion.md`. Las inscripciones y `/mis-inscripciones`, en `amistades-e-inscripcion.md`. Los logs y las páginas de error, en `estado-y-logs.md`. Este documento no los repite.

## 1. Qué ve la persona

Una página nueva, **Mi perfil** (`/perfil`), con:

1. **Mis datos:** apodo, correo, fecha de alta de la cuenta y versión de las reglas de uso aceptada, con su fecha.
2. **Cambiar apodo:** un formulario con un solo campo. El primer cambio es libre; después hay que esperar 7 días. Si está en esa espera, o un torneo en el que está inscripta está por comenzar y ya venció su plazo, ve el motivo en lugar del formulario.
3. **Mi historial de torneos:** los torneos en los que está o estuvo inscripta, con equipo, rol, compañeros y situación. Solo lectura.

### No entra

| No entra | Qué pasa en su lugar |
|---|---|
| Cambiar correo o contraseña | Solo se edita el apodo. El correo se muestra; la contraseña, no |
| Resultados, puestos o puntajes | La demo no los guarda y no se agregan |
| Ver el perfil o el historial de otra persona | No existe ninguna ruta para eso |
| Borrar la cuenta | Función aparte |
| Foto, biografía u otros campos nuevos | No se piden |
| Botones de baja o de salida en el historial | Siguen en `/mis-inscripciones`, que no cambia |

## 2. Comparación con el diseño original

| Regla del diseño | Qué pide | Estado | Detalle y motivo |
|---|---|---|---|
| `RF-07` | Ver y editar el propio perfil | **Se cumple en parte** | Se ve el perfil y se edita el apodo. Nombre, apellido y teléfono no se piden en la demo; la fecha de nacimiento no se guarda (`sesion.md`, sección 9). Correo y contraseña no se editan |
| `RF-07` y `RN-05` | El apodo no puede repetir uno existente | **Se cumple** | Mismo índice único sin distinguir mayúsculas del registro |
| `RF-08` | Ver el historial propio de participaciones | **Se cumple** | Sección 5 |
| `RF-08`, criterio | Cada torneo jugado, "con su equipo y resultado" | **Equipo: se cumple. Resultado: se recorta** | La demo no guarda resultados ni sabe si un torneo se jugó: solo su fecha de inicio |
| `RF-04` | La cuenta muestra qué versión de reglamento aceptó al crearse | **Se cumple con adaptación** | En la demo se aceptan las reglas de uso, no un reglamento general de liga. Se muestran su versión y la fecha |
| `RN-14` y `RNF-03` | Cada jugador ve todos sus datos y solo los suyos | **Solo los suyos: se cumple. Todos: en parte** | El código de amigo y los bloqueos siguen en `/amigos`; el contador del asistente y su consentimiento no se muestran en `/perfil`, para no ampliar el alcance |
| `RF-14` y `RN-11` | Cambiar el apodo de una inscripción hasta dos horas antes del torneo | **Se cumple con adaptación** | No hay apodo por inscripción: se cambia el de la cuenta y se ve en todas. El plazo no es de dos horas sino el del reglamento de cada torneo (3 o 7 días; sección 4.1) |
| `RF-02` | Vincular Google o Facebook desde el perfil | **Se recorta** | Fuera de esta entrega |
| `RN-20`, `RN-26` | Borrado de la cuenta desde el perfil y liberación del apodo | **Se recorta** | El borrado de cuenta no entra. Al **cambiar** el apodo, el anterior queda libre (RN-PH-04) |
| `RF-42` | Historial de cambios de estado de una inscripción | **Se recorta** | Es otro historial; la demo guarda solo el estado actual y la fecha de baja |
| `CU-03` | Editar el perfil y ver el historial (jugador) | **Se cumple** con los recortes de arriba | El diseño no tiene un flujo detallado para este caso |

## 3. Rutas y permisos

Quién llama: el navegador de una persona con sesión. A quién: la aplicación, que solo usa PostgreSQL. **No llama a la IA ni a servicios externos.**

Son **una página y un formulario Blade, no una API JSON**: no van en `docs/openapi.yaml`.

| Método | Ruta | Para qué | Quién puede |
|---|---|---|---|
| GET | `/perfil` | Mis datos, formulario de apodo e historial | Cuenta con sesión; ve **solo lo propio** |
| POST | `/perfil/apodo` | Cambiar mi apodo | Cuenta con sesión; cambia **solo el propio** |

- Ninguna ruta recibe un número, apodo ni otro identificador de persona: la cuenta sale **siempre de la sesión**. Un parámetro como `?usuario=2` se ignora; `/perfil/2` responde 404.
- El POST ignora cualquier campo que no sea `apodo` y `_token` (por ejemplo `id`, `correo`, `rol`).
- El rol `administrador` no suma permisos: ve y edita solo su perfil.
- Sin sesión: `GET` responde 302 a `/ingreso`; `POST` pasa primero por CSRF (419 si falta) y después responde 302 a `/ingreso`.
- Enlace "Mi perfil" en el menú, solo con sesión, junto a "Amigos" y "Mis inscripciones". El apodo de la cabecera sigue sin enlace (`amistades-e-inscripcion.md`, RI-26).

## 4. Cambiar el apodo (`POST /perfil/apodo`)

### Pedido

Formulario (`application/x-www-form-urlencoded`).

| Campo | Obligatorio | Reglas |
|---|---|---|
| `_token` | sí | CSRF |
| `apodo` | sí | **Las mismas reglas del registro** (`sesion.md`, sección 4): se recorta y los espacios internos repetidos se reducen a uno antes de validar y guardar; 3 a 30 caracteres: letras, números, espacios y los símbolos `.`, `_`, `-`, `!`, `?`, `*`, `+`, `$`, `&`, `~`, `^`; único sin distinguir mayúsculas; las tildes cuentan |

### Reglas

| ID | Regla |
|---|---|
| RN-PH-01 | La unicidad la garantiza el índice sobre `lower(apodo)`. Un choque (`23505`), también entre dos pedidos simultáneos, se traduce a `apodo_tomado`; **nunca** 500 |
| RN-PH-02 | Cambiar solo mayúsculas del propio apodo ("lucia" a "Lucia") está permitido |
| RN-PH-03 | Si el apodo normalizado es idéntico al actual, no se modifica nada y se informa |
| RN-PH-04 | El apodo anterior queda libre de inmediato y otra cuenta puede tomarlo (quien lo dejó no puede recuperarlo antes de 7 días). No se guarda un historial de apodos |
| RN-PH-05 | Amistades, bloqueos, código de amigo e inscripciones están ligados a la cuenta y no cambian. El apodo nuevo se ve en todos esos lugares, incluida la lista pública de inscriptos |
| RN-PH-06 | No se puede cambiar el apodo mientras **al menos un** torneo con inscripción activa esté en su período de bloqueo: desde que vence su plazo hasta que comienza (4.1). Un torneo **cancelado** no bloquea, y una inscripción **descalificada** tampoco (solo cuentan las inscripciones activas). Vale también para cambios de solo mayúsculas |
| RN-PH-07 | Entre un cambio de apodo y el siguiente pasan al menos 7 días (4.2). El primer cambio es libre. Se aplica **además** de RN-PH-06: para cambiar hay que cumplir las dos |
| RN-PH-08 | *(propuesta, 14/12/2026)* Filtro básico de palabras ofensivas: regla completa en `sesion.md`, sección 14. Va después del paso 5 y antes del paso 6; da 302 a `/perfil` con `data-error="apodo_prohibido"` y "Ese apodo no está permitido. Elegí otro."; no guarda ni mueve la fecha del cambio. Motivo de log nuevo `apodo_prohibido` en `perfil.apodo` (sección 6) |

**Orden:** (1) CSRF; (2) sesión; (3) contar el pedido en el límite; (4) normalizar y validar; (5) si es igual al actual, responder sin escribir; (6) abrir una transacción y bloquear la fila de la cuenta de la sesión; (7) comprobar el plazo del reglamento (4.1); (8) comprobar la espera de 7 días (4.2); (9) guardar el apodo y la fecha del cambio en la misma sentencia y cerrar la transacción; (10) recién después, log y respuesta. Si algo falla, no se guarda ninguno de los dos datos.

### 4.1 Plazo para cambiar el apodo

**De dónde sale.** De una columna nueva, `torneos.dias_limite_apodo`: entero de 1 a 365, o vacío = ese torneo no limita. La aplicación **no interpreta el texto del reglamento**. Los valores copian lo que dicen hoy los reglamentos vigentes:

| Torneo (reglamento vigente) | Qué dice | `dias_limite_apodo` | `fecha_inicio` | Bloqueado desde (00:00, hora de Argentina) |
|---|---|---|---|---|
| `liga-futbol-virtual-1v1` (v3) | Artículo "Cuentas": hasta 3 días antes del inicio | 3 | 12/04/2027 | 09/04/2027 |
| `torneo-cartas-digital` (v2) | Artículo "Cuentas y cambios de jugadores": hasta 7 días antes del inicio | 7 | 10/05/2027 | 03/05/2027 |
| `copa-shooter-tactico-5v5` (v2) | No fija plazo | vacío | 01/03/2027 | No bloquea |
| `duelo-dupla-2v2` (v2) | No fija plazo | vacío | 06/06/2027 | No bloquea |

Hace falta **una migración nueva** que agregue la columna (nula, con su restricción) y complete 3 y 7 en esos dos torneos, solo donde esté vacía. No modifica reglamentos ni borra filas. Si una versión nueva de un reglamento cambia el plazo, la columna se actualiza junto con ella: nada lo hace automáticamente.

**Cuándo bloquea.** Inicio = `fecha_inicio` a las 00:00 de Argentina. Momento límite = inicio menos `dias_limite_apodo` días. Con el reloj del servidor, bloquea **desde el momento límite (incluido) hasta el inicio (excluido)**. Antes del momento límite, y desde el inicio en adelante, se puede cambiar.

| Situación de la cuenta en un torneo con plazo | ¿Bloquea? |
|---|---|
| Inscripción activa (capitán, titular o suplente), plazo no vencido | No |
| Inscripción activa, plazo vencido, torneo sin comenzar | **Sí** |
| Inscripción activa, torneo ya comenzado | No |
| Inscripción dada de baja, o la persona salió del equipo | No |
| Se inscribe cuando el plazo ya venció y el torneo no comenzó | **Sí**, desde que se inscribe y hasta el inicio |

**Varios torneos.** Alcanza con uno en período de bloqueo. El mensaje nombra, entre los que están en ese período, el que **venció primero** (momento límite más antiguo); a igual momento, el torneo de número menor.

**En la página.** Si está bloqueada, `GET /perfil` no muestra el formulario y muestra, con `data-estado="apodo_bloqueado"`, el mismo mensaje del error. Es informativo: el POST vuelve a comprobarlo.

**Cómo se destraba.** Solo, cuando comienza el torneo. Antes, dando de baja la inscripción (o saliendo del equipo), según `amistades-e-inscripcion.md`. También se destraba si el torneo se cancela o la inscripción se descalifica (decisión de la persona responsable, 14/12/2026).

### 4.2 Espera de 7 días entre cambios

**Dato nuevo.** `users.apodo_cambiado_en`: momento (`timestamptz`) del último cambio de apodo, vacío si nunca se cambió. Hace falta **una migración nueva** que agregue la columna, nula y sin valor por defecto. Las cuentas existentes y las nuevas quedan vacías, así que su primer cambio es libre. El registro no la completa.

**Cuándo bloquea.** Con la columna vacía, no bloquea. Si no, se puede volver a cambiar cuando el reloj del servidor llega a `apodo_cambiado_en` + 7 días (168 horas exactas); antes de ese instante, no.

**Qué actualiza la fecha.** Solo un cambio guardado, incluido uno de solo mayúsculas (S5). No la actualizan el apodo idéntico al actual ni ningún pedido rechazado (formato, apodo en uso, plazo, espera o límite).

**Pedidos simultáneos.** El bloqueo de la fila de la cuenta (paso 6) hace que, de dos cambios a la vez a apodos distintos, se guarde uno solo; el otro recibe `apodo_espera`.

**Si se cumplen los dos bloqueos**, se informa el del reglamento (`apodo_bloqueado`). La espera de 7 días no cambia cuando comienza un torneo.

**En la página.** En espera, `GET /perfil` no muestra el formulario y muestra, con `data-estado="apodo_espera"`, el mismo mensaje del error. Antes de cambiar, junto al formulario dice: "Después de cambiarlo vas a tener que esperar 7 días para volver a hacerlo."

### Respuestas

| Caso | HTTP | `data-error` | Mensaje |
|---|---|---|---|
| Correcto | 302 a `/perfil` | (aviso) | "Apodo actualizado." |
| Igual al actual | 302 a `/perfil` | (aviso) | "Ese ya es tu apodo. No hubo cambios." |
| Vacío o formato inválido | 302 a `/perfil`, conserva lo escrito | `apodo_invalido` | "El apodo debe tener entre 3 y 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ & ~ ^" |
| Palabra no permitida (`sesion.md`, sección 14) | 302 a `/perfil`, conserva lo escrito | `apodo_prohibido` | "Ese apodo no está permitido. Elegí otro." |
| Lo usa otra cuenta | 302 a `/perfil`, conserva lo escrito | `apodo_tomado` | "Ese apodo ya está en uso. Elegí otro." |
| Plazo vencido (4.1) | 409, mostrando `/perfil`; no cambia nada | `apodo_bloqueado` | "No podés cambiar tu apodo: estás inscripto en {torneo} y su reglamento permitía cambiarlo hasta {N} días antes del inicio. El plazo venció el dd/mm/aaaa a las 00:00 (hora de Argentina)." |
| Espera de 7 días sin cumplir (4.2) | 409, mostrando `/perfil`; no cambia nada | `apodo_espera` | "Cambiaste tu apodo hace poco. Podés volver a cambiarlo desde el dd/mm/aaaa a las HH:mm (hora de Argentina)." (si hay segundos, se redondea al minuto siguiente) |
| CSRF ausente o vencido | 419 | | "La página caducó. Volvé a cargar el formulario e intentá de nuevo." |
| Sin sesión (con CSRF válido) | 302 a `/ingreso` | | |
| Límite superado | 429 con `Retry-After`, mostrando `/perfil` | `limite_usuario` | "Hiciste demasiados intentos. Probá de nuevo en N minutos." |
| Base no disponible | 503 | | "El servicio no está disponible en este momento. Probá de nuevo en un minuto." |

### Tope, espera, reintentos e idempotencia

- **Tope:** 10 pedidos por hora y por cuenta (valor propuesto, sin medición). Se mantiene aunque exista la espera de 7 días: la espera solo cuenta cambios logrados, y sin el tope una cuenta que puede cambiar probaría sin límite qué apodos ya existen. Cuenta todo POST que llegue al paso 3, válido o no; no cuentan los 419 ni los pedidos sin sesión. Mismo contador atómico de `sesion.md`, sección 7, con el número de usuario como clave.
- **Espera y reintentos:** no hay servicios externos ni reintentos automáticos. Si la base falla, 503 y la persona vuelve a intentar; ese intento cuenta en el tope si llegó al paso 3.
- **Idempotencia:** repetir el pedido (doble clic) deja el mismo apodo; el segundo responde "Ese ya es tu apodo. No hubo cambios." sin error. No reinicia la espera. Con dos pestañas y apodos distintos, se guarda el primero y el segundo recibe `apodo_espera`.

**Riesgo propuesto como aceptado:** el mensaje "ya está en uso" permite probar si un apodo existe (ya pasa en el registro y en las solicitudes de amistad), y quien tome un apodo recién liberado puede hacerse pasar por su dueño anterior. El tope por hora lo frena, no lo evita.

## 5. Historial (`GET /perfil`)

Responde 200. Incluye las inscripciones en las que la cuenta de la sesión es **capitán o integrante**, las mismas que `/mis-inscripciones`.

| Dato por fila | Detalle |
|---|---|
| Torneo | Nombre (enlace a `/torneos/{slug}`) y disciplina |
| Fecha de inicio | `dd/mm/aaaa` |
| Equipo | Nombre del equipo, o "Individual" |
| Mi rol | Capitán, titular o suplente |
| Compañeros | Solo sus apodos actuales y su rol. Nada si es individual o está dada de baja |
| Situación | "Dada de baja" si la inscripción está en `baja`; "Descalificada" si está `descalificada` (con el motivo, solo a los integrantes de ese equipo); si no, "Ya comenzó" cuando el momento actual es igual o posterior a `fecha_inicio` 00:00 de Argentina; si no, "Por jugarse" |

- **Estados del torneo (D-115 a D-117; reglas en `panel-administrador.md`, 11.2 punto 7):** un torneo `borrador` nunca tiene inscripciones y no aparece. Uno `activo` se muestra como arriba. Uno `cancelado` agrega la marca "Torneo cancelado" con el motivo, con prioridad visual sobre "Por jugarse"/"Ya comenzó". Una inscripción `descalificada` se muestra como "Descalificada" y no como activa; nada de esto se duplica acá.
- **Orden:** por fecha de inicio, la más nueva primero; a igual fecha, la inscripción creada más recientemente.
- **Tope:** las primeras 50 filas en ese orden, sin paginación.
- **Vacío:** "Todavía no participaste en ningún torneo." con enlace a `/torneos`.
- **No se dice "jugado" ni se muestra resultado:** la demo no tiene ese dato.
- **Límite heredado:** al dar de baja un equipo se borran sus integrantes, así que esa fila la ve solo el capitán. Quien salió de un equipo deja de verlo (`amistades-e-inscripcion.md`, 5.4 y 8.2).
- Todo texto (apodos y nombres de equipo) se escapa.
- Abrir la página no modifica nada. No tiene límite propio de pedidos. Si la base no responde, 503.

## 6. Datos personales

| Dato | Para qué | Se guarda | Quién lo ve en estas rutas | En logs |
|---|---|---|---|---|
| Apodo propio | Identificarse y cambiarlo | Ya existe; el cambio lo reemplaza | Su dueño (y donde ya era visible) | **Nunca**, ni el viejo ni el nuevo |
| Correo | Saber con qué cuenta se entró | Ya existe | Solo su dueño | **Nunca** |
| Fecha de alta, versión y fecha de las reglas aceptadas | Mostrarle sus datos | Ya existen | Solo su dueño | No |
| Inscripciones, equipo y rol | Armar el historial | Ya existen | Solo su dueño | No |
| Fecha del último cambio de apodo (nueva) | Aplicar la espera de 7 días | Sí, en `users`; solo la última | Su dueño, como fecha desde la que puede cambiar | No |
| Apodos de compañeros | Mostrar con quién jugó | Ya existen | Integrantes del mismo equipo | **Nunca** |

No se crean tablas. Las columnas nuevas son dos: el plazo del torneo (4.1) y la fecha del último cambio de apodo (4.2). Nada sale del sistema. No se muestran la contraseña ni su hash, el número de usuario, ni correos ajenos.

**Evento de log nuevo** (hay que agregarlo a la lista permitida de `estado-y-logs.md`): `perfil.apodo`, con `resultado` (`ok`, `rechazado`, `bloqueado`, `fallido`), `motivo` (`sin_cambios`, `apodo_invalido`, `apodo_prohibido`, `apodo_tomado`, `apodo_bloqueado`, `apodo_espera`, `limite_usuario`) y `usuario` (número propio). Ver la página no genera evento propio.

## 7. Ejemplos ficticios

Perfil de "Lucia Prueba" (`lucia.prueba@ejemplo.test`):

| Torneo | Inicio | Equipo | Mi rol | Compañeros | Situación |
|---|---|---|---|---|---|
| Duelo Dupla 2v2 | 06/06/2027 | Los Cometas | Capitán | Mateo Prueba (titular) | Por jugarse |
| Torneo de Cartas | 10/05/2027 | Individual | Capitán | | Dada de baja |

| Pedido | Respuesta |
|---|---|
| `apodo=Lucia Cometa` (libre) | 302 a `/perfil`, "Apodo actualizado." |
| `apodo=  Lucia    Cometa  ` repetido después | 302, "Ese ya es tu apodo. No hubo cambios." |
| `apodo=MATEO PRUEBA` (de otra cuenta) | 302, "Ese apodo ya está en uso. Elegí otro." |
| `apodo=ab` | 302, mensaje de `apodo_invalido` |
| Cambio pedido el 05/05/2027 estando inscripta en el torneo de cartas | 409: "No podés cambiar tu apodo: estás inscripto en Torneo de juego de cartas digital (ficticio) y su reglamento permitía cambiarlo hasta 7 días antes del inicio. El plazo venció el 03/05/2027 a las 00:00 (hora de Argentina)." |
| Segundo cambio, habiendo hecho el primero el 10/12/2026 a las 15:30:00 (hora de Argentina) | 409: "Cambiaste tu apodo hace poco. Podés volver a cambiarlo desde el 17/12/2026 a las 15:30 (hora de Argentina)." |
| Undécimo pedido en la hora | 429 con `Retry-After` |

## 8. Criterios de aceptación

Los nombres y las fechas de la sección 7 son ilustrativos; las pruebas crean sus propios datos. Salvo que el criterio diga otra cosa, cada cambio de apodo se prueba con una cuenta que no está en espera ni bloqueada por un torneo.

### Acceso

1. Sin sesión, `GET /perfil` da 302 a `/ingreso`. `POST /perfil/apodo` sin `_token` da 419; con `_token` y sin sesión, 302 a `/ingreso`. En ningún caso cambia un dato.
2. Con sesión de A, `/perfil` muestra su apodo, su correo, su fecha de alta y la versión y fecha de las reglas aceptadas. No contiene el correo de ninguna otra cuenta.
3. Con inscripciones de A y de B (en equipos distintos), `/perfil` de A no muestra ninguna de B. Agregar `?usuario=<B>` no cambia la página; `/perfil/<B>` da 404.
4. Un POST de A con `apodo` válido más `id=<B>`, `correo` y `rol=administrador` cambia solo el apodo de A.
5. La cuenta administrador ve solo su propio perfil e historial.
6. El menú muestra "Mi perfil" con sesión y no lo muestra sin sesión.

### Apodo

7. Un apodo libre y válido: 302 "Apodo actualizado."; `/perfil` y la cabecera muestran el nuevo.
8. El apodo de otra cuenta, igual o con otras mayúsculas o espacios repetidos: `apodo_tomado`; nada cambia y el valor escrito queda en el campo.
9. Cambiar solo las mayúsculas del propio apodo funciona.
10. Enviar el apodo actual dos veces: "Ese ya es tu apodo. No hubo cambios."
11. 2 caracteres, 31 caracteres, vacío, solo espacios, `<b>x</b>` o un arreglo (`apodo[]=x`): `apodo_invalido`, sin cambios y sin error 500. 3 y 30 caracteres se aceptan.
12. Dos cuentas que piden a la vez el mismo apodo libre: una lo obtiene y la otra recibe `apodo_tomado`; ningún 500.
13. Después de cambiarlo, otra cuenta puede tomar el apodo anterior.
14. Con un equipo inscripto, después del cambio la ficha pública del torneo y `/amigos` de un amigo muestran el apodo nuevo; la amistad y la inscripción siguen.
15. Una solicitud de amistad enviada con el apodo nuevo llega a la cuenta.
16. Diez pedidos en una hora se procesan (se acepten o no); el undécimo da 429 con `Retry-After` y no cambia nada. El tope de una cuenta no afecta a otra.

### Historial

17. Sin inscripciones: "Todavía no participaste en ningún torneo." con enlace a `/torneos`.
18. Con inscripciones en dos torneos, aparecen las dos con torneo, fecha, equipo o "Individual", rol y situación, en el orden de la sección 5.
19. Un titular y un suplente ven la inscripción con su rol y los apodos de sus compañeros.
20. Con reloj controlado: un segundo antes de `fecha_inicio` 00:00 de Argentina dice "Por jugarse"; en ese instante, "Ya comenzó".
21. Tras la baja del equipo, el capitán ve la fila "Dada de baja" sin compañeros; los demás integrantes no la ven.
22. Quien salió de un equipo ya no lo ve.
23. Con 51 inscripciones propias se muestran 50.
24. La página no tiene formularios de baja ni de salida y no muestra resultados.
25. Un nombre o apodo con caracteres especiales se muestra como texto, nunca como HTML.

### Logs

26. Cada POST que llegue al paso del límite genera un `perfil.apodo` en JSON válido con solo los campos de la sección 6; ningún log contiene apodos ni correos.

### En el sitio publicado (manual)

27. Con una cuenta que tenga inscripciones: abrir "Mi perfil", cambiar el apodo, verlo en la cabecera y en la ficha del torneo, y comprobar que en lugar del formulario aparece desde cuándo se puede volver a cambiar. El apodo anterior no se puede recuperar hasta pasados 7 días: conviene usar una cuenta creada para la prueba y no las de quien corrige.

El estado "Ya comenzó" y el bloqueo del apodo no se pueden ver en el sitio hasta 2027, porque los torneos de ejemplo tienen fechas futuras; se prueban solo de forma automática.

### Plazo del apodo (automáticas, con reloj controlado)

28. Con inscripción activa en un torneo de plazo 3: un segundo antes del momento límite el cambio funciona; en ese instante da 409 `apodo_bloqueado`, sin cambios en la base.
29. Con plazo 7, el límite es 7 días antes de `fecha_inicio` 00:00 de Argentina.
30. Estando bloqueada, `GET /perfil` no muestra el formulario y muestra el mensaje con el nombre del torneo, los días y la fecha.
31. Con inscripción solo en un torneo sin plazo, el cambio funciona el día antes del inicio y también después.
32. Con dos inscripciones, una en período de bloqueo y otra con el plazo sin vencer o ya comenzada: bloquea y nombra la que está en el período. Con las dos en el período, nombra la que venció primero.
33. Tras dar de baja la inscripción antes del inicio, el cambio funciona. Quien salió de un equipo tampoco queda bloqueado.
34. Un titular y un suplente quedan bloqueados igual que el capitán.
35. Inscribirse después del momento límite, con las inscripciones todavía abiertas, bloquea de inmediato.
36. Con inscripción activa: un segundo antes de `fecha_inicio` 00:00 de Argentina da 409 `apodo_bloqueado`; en ese instante y después, el cambio funciona y `/perfil` vuelve a mostrar el formulario (sin espera de 7 días pendiente). Con espera pendiente, desde el inicio responde `apodo_espera`.
37. Estando bloqueada: cambiar solo mayúsculas da 409; enviar el apodo idéntico responde "Ese ya es tu apodo. No hubo cambios."; pedir el apodo de otra cuenta da `apodo_bloqueado`, no `apodo_tomado`.
38. El bloqueo de una cuenta no afecta a otra sin inscripciones. Los pedidos bloqueados cuentan en el tope de 10 por hora.
39. Después de la migración, la liga tiene 3, cartas 7 y los otros dos torneos vacío; no cambian reglamentos ni inscripciones. La base rechaza 0 y 366.

### Espera de 7 días (automáticas, con reloj controlado)

40. Una cuenta que nunca cambió su apodo (recién registrada o anterior a la migración) puede cambiarlo; queda guardada la fecha del cambio.
41. Un segundo antes de cumplirse 7 días, otro cambio da 409 `apodo_espera` con la fecha y hora desde la que se puede, sin modificar apodo ni fecha. En el instante exacto de los 7 días, funciona y empieza una espera nueva.
42. En espera, `GET /perfil` no muestra el formulario y muestra ese mensaje; el historial se ve igual.
43. Enviar el apodo idéntico, o recibir `apodo_invalido`, `apodo_tomado`, `apodo_bloqueado` o 429, no guarda ni mueve la fecha.
44. Un cambio de solo mayúsculas inicia la espera.
45. En espera, pedir el apodo de otra cuenta da `apodo_espera`, no `apodo_tomado`.
46. En espera y además con un torneo en período de bloqueo: `apodo_bloqueado`. Con la espera cumplida y el torneo todavía en ese período, sigue `apodo_bloqueado`.
47. Dos cambios simultáneos de la misma cuenta a apodos distintos: uno se guarda y el otro da `apodo_espera`; ningún 500.
48. La espera de una cuenta no afecta a otra, y otra cuenta puede tomar el apodo que quedó libre.
49. Con inscripción activa en un torneo dentro de su plazo, el cambio da 409 `apodo_bloqueado`. Al cancelar ese torneo, el cambio se acepta. Si además hay otro torneo activo dentro de su plazo, el cambio sigue bloqueado por ese otro.

### Filtro de palabras ofensivas (propuesta)

50. Valen los criterios 39 a 46 de `sesion.md`, sección 14.8, aplicados a `POST /perfil/apodo` (`apodo_prohibido`, orden respecto de `apodo_espera` y `apodo_bloqueado`, apodo existente sin tocar, log sin el apodo).

## 9. Supuestos (por confirmar)

| ID | Supuesto escrito | Alternativa |
|---|---|---|
| S2 | Los torneos cuyo reglamento no fija plazo (copa de shooter y duelo de duplas) no bloquean | Darles un plazo y publicar una versión nueva de su reglamento |
| S3 | El plazo se guarda en una columna del torneo, con una migración | Una lista fija en la configuración, sin migración, que habría que editar con cada torneo nuevo |
| S4 | Dar de baja la inscripción destraba el cambio, aunque después la persona vuelva a inscribirse | Recordar el bloqueo después de la baja (requiere guardar más datos) |
| S5 | Cambiar solo mayúsculas cuenta como cambio e inicia la espera de 7 días | Dejarlo libre y sin mover la fecha |
| S6 | La espera vale igual para la cuenta administrador y las cuentas de prueba | Exceptuarlas |

Además: `fecha_inicio` está cargada en todos los torneos; el límite de 10 por hora, el tope de 50 filas y los textos nuevos son propuestas de este contrato; las filas dadas de baja se incluyen en el historial porque `/mis-inscripciones` ya las muestra.

## 10. Qué hay que revisar si se aprueba o cambia

- `base-de-datos`: migraciones nuevas con `torneos.dias_limite_apodo` y sus dos valores (4.1) y con `users.apodo_cambiado_en` (4.2).
- `backend`: dos rutas, cambio de apodo con el control de plazo y de espera, consulta del historial, límite y evento.
- `frontend`: página `/perfil` (incluidos los estados bloqueado y en espera), enlace en el menú, mensajes.
- `qa`: criterios 1 a 50.
- `estado-y-logs.md`: agregar las rutas y el evento `perfil.apodo`.
- `sesion.md`: aclarar que el apodo se puede cambiar desde el perfil, con el plazo de 4.1.
- `reglamentos-y-asistente.md` 2.1: sumar la columna a `torneos`; `fecha_inicio` ya no es solo informativa.
- Cuando exista el panel del administrador: al crear o editar un torneo tiene que poder cargarse el plazo, y cambiar `fecha_inicio` mueve el bloqueo. El panel ya permite cancelar un torneo y descalificar un equipo: el historial ya muestra esas situaciones (sección 5). **Resuelta (decisión de la persona responsable, 14/12/2026):** un torneo cancelado o una inscripción descalificada no bloquean el cambio de apodo (RN-PH-06; criterio 49). Falta que `panel-administrador.md` lo diga.

## 11. Respuestas de la persona responsable (10 de diciembre de 2026)

| Tema | Respuesta |
|---|---|
| Resultados en el historial | Historial sin resultados |
| Cambiar el apodo estando inscripto | Se bloquea según el plazo que dice el reglamento de cada torneo en el que está inscripto (3 o 7 días antes del inicio). Con varios, frena el primero que ya entró en plazo |
| Qué se puede editar | Solo el apodo |
| Apodo con el torneo ya comenzado | Se desbloquea: el bloqueo por reglamento cubre solo desde N días antes hasta el inicio |
| Frecuencia de cambio (regla agregada) | 7 días de espera entre un cambio y el siguiente; el primero es libre. Se suma al bloqueo por reglamento |
