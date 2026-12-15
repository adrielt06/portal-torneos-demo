# Contrato: panel de uso del asistente

Estado: **aprobado por la persona responsable el 4 de diciembre de 2026** (D-084), con las tres elecciones resueltas abajo.

Proyecto: Portal de Torneos — demo académica. Todos los datos de ejemplo son ficticios; los correos usan `@ejemplo.test`.

Completa la fila "Panel de uso" de la sección 13 de `reglamentos-y-asistente.md` y el punto "el panel de uso se agrega en la misma página" de `asistente-proteccion.md` (3.5). Los topes y su zona horaria están en la sección 7 del primero; el estado y el interruptor, en el segundo. **No agrega tablas, rutas ni dependencias.**

## 1. Qué es y quién llama

Una sección nueva dentro de `GET /admin/asistente` (página Blade, no JSON, **no va en `openapi.yaml`**). La abre una persona con rol `administrador` desde el navegador, para ver cuánto cupo se usó y si algo falla. Va **encima** del estado, de las alertas y de los dos botones existentes; no los reemplaza.

| Caso | Respuesta |
|---|---|
| Sin sesión | 302 a `/ingreso` |
| Rol distinto de `administrador` | 403, "No tenés permiso para ver esta página." |
| Administrador | 200 con la página |
| Base no disponible | 503 con el mensaje de `estado-y-logs.md` (el panel no se muestra a medias) |

Reglas de apertura: **solo lectura**. No llama a Cloudflare, no reserva ni cuenta nada, no escribe en ninguna tabla, no cambia el estado del disyuntor y no genera el evento `asistente.consulta`. Abrirla muchas veces no consume cupo. Sin tiempo de espera externo ni reintentos; sin idempotencia que cuidar (es un GET).

## 2. Qué cifras muestra

Todas salen de `consultas_asistente` y `estado_asistente`, con los **topes efectivos** de `ConfigAsistente` (los mismos que aplica la reserva: el menor entre la variable y el valor del código). Los textos van en español.

| Cifra | Cómo se calcula | Se compara con |
|---|---|---|
| Llamadas del sitio hoy | Suma de `llamadas_enviadas` con `creada_en` en el día UTC actual, que se renueva a las 21:00 de Argentina (00:00 UTC) (cuenta reintentos y fallas, como el tope) | Tope diario del sitio (250 por defecto; cambio del 8/12/2026, antes 500) |
| Llamadas del sitio este mes | Igual, con el mes calendario UTC | Tope mensual del sitio (7.500) (cambio del 8/12/2026, antes 15.000) |
| Consultas hoy | Cantidad de filas de hoy (informativa: una consulta con reintento son 2 llamadas) | Sin tope |
| Mi cuenta: intentos esta hora | Filas de la cuenta de **quien mira** (`usuario_id`) en la hora UTC actual | Tope de administrador por hora (30) |
| Mi cuenta: respondidas hoy | Filas de esa cuenta hoy con estado `respuesta_con_cita`, `no_se` o `no_verificada` | Tope de administrador por día (30) |
| Neuronas hoy | Suma de `neuronas` de hoy, con 2 decimales. Las nulas no se suman | Límite documentado de Cloudflare: 10.000 por día y por cuenta. La suma del sitio es un cálculo propio; el dato oficial está en el panel de Cloudflare |
| Tokens hoy | Suma de `tokens_entrada` y de `tokens_salida` de hoy (las nulas no se suman) | Sin tope |
| Filas sin dato | Cantidad de filas de hoy con `neuronas` o tokens nulos | Se muestra al lado: "N consultas sin dato" |
| Latencia mediana hoy | Mediana de `ms` de hoy, solo filas con `ms` no nulo, en milisegundos | Sin tope |
| Fallas hoy por categoría | Cantidad de filas de hoy con `categoria_error` no nulo, agrupadas por categoría (`timeout`, `conexion`, `clave`, `limite_cloudflare`, `json_mode_no_cumplido`, `http_4xx`, `http_5xx`, `respuesta_invalida`). Se muestran las 8, con 0 si no hubo | Sin tope |

Reglas de cálculo:

- **Zona horaria y corte del día: los mismos que los topes** (sección 7 del contrato madre): ventanas fijas en **UTC**, el día empieza a las 00:00 UTC (21:00 de Argentina del día anterior) y el mes el día 1 a las 00:00 UTC (21:00 de Argentina del último día del mes anterior). Los conteos diarios se renuevan así a las 21:00 de Argentina. Se usa `Ventanas::ahora()` para que el reloj controlado de las pruebas valga también acá. Junto a cada título de "hoy" se muestra el texto "Desde las 21:00 de ayer (hora de Argentina)" y "Se reinicia a las 21:00 (hora de Argentina)".
- Si no hay datos: ceros, la latencia dice "Sin datos" (nunca 0) y no hay error.
- Una neurona o un token nulo es "no informado": **nunca se estima ni se toma como 0 en la mediana**; en las sumas simplemente no aporta, y por eso se muestra "N consultas sin dato".
- Las filas `reservada` interrumpidas cuentan en las llamadas (igual que en el tope) y no aportan a `ms`.
- Solo cifras agregadas. **No se muestra** ninguna fila individual, pregunta, respuesta, HMAC, usuario de otras cuentas ni IP. El límite por IP vive en la caché y **no se muestra**.
- Decidido por la persona responsable: "Mi cuenta" es solo la cuenta del administrador que mira (los topes son por cuenta).

## 3. Alertas

Se muestran arriba, en una lista con texto, **no solo con color**. Se calculan al abrir; no se guardan.

| Alerta | Cuándo | Nivel |
|---|---|---|
| Cupo del sitio al 80 % | Llamadas hoy (o este mes) >= 80 % del tope efectivo y menores al 100 % | Aviso |
| Cupo del sitio al 100 % | Llamadas hoy (o este mes) >= tope efectivo | Crítica |
| Tope de la cuenta administrador al 80 % o 100 % | Intentos de la hora o respondidas de hoy de quien mira, con los mismos porcentajes | Aviso / Crítica |
| Neuronas altas | Neuronas hoy >= 40 % del cupo de referencia (4.000 de 10.000) (D-094, 2026-12-05) | Aviso |
| Disyuntor abierto o en prueba | `estado_asistente.estado` es `abierto` o `prueba` | Crítica |
| Apagado manual | `apagado_manual` verdadero | Aviso |
| Apagado por clave | `apagado_por_clave` verdadero: "La clave de Cloudflare no funciona. Reemplazala en Render y encendé el asistente." | Crítica |
| Variable apagada | `ASISTENTE_HABILITADO=false` | Aviso |
| Cupo del proveedor | Hay al menos una fila de hoy con `limite_cloudflare` | Aviso |

- Un tope efectivo de 0 se trata como alcanzado (100 %), sin dividir por cero.
- **Las alertas de estado (disyuntor, apagado por clave, apagado manual) no se pueden ocultar ni recortar** (`PLAN.md` 2.10): son las ya definidas en `asistente-proteccion.md` 3.5, que este contrato solo ordena junto a las demás.
- Se muestra la causa **real** (`apagado_por_clave`), que es la que el 503 público disfraza; esta página es solo para administradores.
- Decidido por la persona responsable: umbrales de 80 % (aviso) y 100 % (crítica) de cada tope, y aviso de neuronas altas al 40 % del cupo de referencia (4.000 de 10.000) (D-094, 2026-12-05).
- Decidido por la persona responsable: se muestra la comparación con el cupo de referencia de 10.000 neuronas, con la aclaración visible "Límite de Cloudflare: 10.000 por día. El consumo es un cálculo del sitio; el dato oficial está en el panel de Cloudflare." (el límite está documentado por Cloudflare; lo que no es oficial es la suma del campo `neuronas`, observado y no documentado). Texto ajustado por la persona responsable el 4 de diciembre de 2026.

## 4. Accesibilidad y teléfono

- HTML semántico: un `<h2>` por bloque ("Uso de hoy", "Uso del mes", "Fallas de hoy", "Alertas") y tablas con `<th scope>` para las cifras; sin gráficos obligatorios.
- El estado de cada tope se dice con texto ("82 de 100, 82 %, aviso"), no solo con color ni solo con barras; si hay barra, es un complemento con `role="progressbar"`, `aria-valuenow`, `aria-valuemax` y etiqueta.
- Las alertas críticas van en un bloque con `role="alert"`, las de aviso con `role="status"`.
- Funciona **sin JavaScript** y sin recarga automática: la persona recarga la página para actualizar. La hora de cálculo y los rótulos se muestran solo en hora de Argentina (decisión del 14/12/2026); las ventanas siguen calculándose en UTC.
- En 360 px de ancho no hay desplazamiento horizontal de la página; las tablas se apilan o se desplazan dentro de su caja. Los botones existentes de apagar y encender mantienen su tamaño táctil.
- Todo el texto dinámico se escapa.

## 5. Si la base falla

Si cualquiera de las consultas falla, la página responde 503 con el mensaje de `estado-y-logs.md` y **no muestra cifras parciales** ni cifras inventadas. No hay reintentos. Los botones de apagar y encender siguen sus propias reglas (3.5).

## 6. Datos y logs

| Qué | Regla |
|---|---|
| Datos personales | Ninguno. Son agregados; el usuario de otras cuentas no se muestra |
| Qué se guarda | Nada nuevo: el panel no escribe |
| Qué sale del sistema | Nada: no hay llamadas externas |
| Log | Una vista no registra eventos. Un error de base usa el evento de error general ya existente, sin mensajes de excepción |
| Nunca en el log | Preguntas, respuestas, HMAC, usuario, IP ni las cifras del panel |

## 7. Ejemplo ficticio

Hoy, 12:40 (hora de Argentina; 15:40 UTC), con topes por defecto: 82 llamadas del sitio hoy (4 son reintentos), 61 consultas, 410 llamadas este mes, 3.912,50 neuronas (2 consultas sin dato), 187.400 tokens de entrada y 21.300 de salida, mediana de 6.840 ms, fallas: 3 `timeout`, 1 `http_5xx`, el resto en 0. Estado: `cerrado`, 1 falla seguida.

Alertas: "Sin alertas de cupo: el sitio usó 82 de 250 llamadas hoy (33 %)". Sin alertas críticas. (cambio del 8/12/2026)

## 8. Criterios de aceptación

Con PostgreSQL real, la IA simulada y el reloj controlado.

1. `GET /admin/asistente` sin sesión da 302 a `/ingreso`; con rol jugador, 403; con administrador, 200 y contiene el panel y los dos botones de siempre.
2. Abrir la página 10 veces no cambia ninguna fila ni contador, no llama al simulado (cero llamadas), no crea filas en `consultas_asistente` ni modifica `estado_asistente` (comparar antes y después), y no genera `asistente.consulta`.
3. Con 5 filas de hoy (una con `llamadas_enviadas = 2`), "Llamadas del sitio hoy" muestra 6 y "Consultas hoy" muestra 5. Con el tope diario del sitio en 8 (variable), el panel muestra "de 8".
4. Una fila creada a las 23:59:59 UTC cuenta en el día anterior y una de las 00:00:00 UTC, en el día nuevo; el mes cambia solo el día 1 a las 00:00 UTC.
5. "Mi cuenta" cuenta solo las filas del administrador que mira: con filas de otro usuario, no cambian sus cifras. Las respondidas cuentan solo `respuesta_con_cita`, `no_se` y `no_verificada`.
6. Neuronas y tokens suman solo valores informados; con una fila de 1,2500 y otra de 2,5000 neuronas el total es 3,75; con filas nulas muestra "N consultas sin dato" y no cambia la suma.
7. Latencia mediana: con `ms` 100, 200 y 900 muestra 200; con un valor nulo en medio, lo ignora; sin ninguna muestra "Sin datos".
8. Fallas por categoría: con 2 `timeout` y 1 `clave` hoy, muestra 2 y 1 y las otras seis categorías en 0; filas de ayer no cuentan.
9. Con 199 llamadas de 250 no hay alerta de cupo; con 200 hay aviso; con 250 hay alerta crítica. Lo mismo con el mes (6.000 y 7.500) y con los topes de la cuenta administrador (24 y 30). (cambio del 8/12/2026; antes 500 y 15.000, D-094)
10. Con tope efectivo 0 (variable negativa) aparece la alerta crítica de 100 % y la página no falla.
11. Con el disyuntor `abierto` o `prueba`, hay alerta crítica; con `apagado_por_clave`, alerta crítica con el texto de la causa real; con `apagado_manual`, aviso; con `ASISTENTE_HABILITADO=false`, aviso. No hay forma de ocultarlas.
12. Con 4.000 neuronas hoy aparece el aviso de neuronas altas; con 3.999,99, no. (D-094)
13. Con la base caída, la página da 503 con el mensaje de `estado-y-logs.md` y no muestra cifras.
14. Con un texto marcador en una pregunta guardada de prueba, ni la página ni el log lo contienen; la página no muestra HMAC, correos ni IP.
15. Las alertas críticas tienen `role="alert"`, cada cifra con tope dice su porcentaje en texto, y la página es utilizable sin JavaScript.
16. A 360 px de ancho la página no tiene desplazamiento horizontal.

## 9. Qué revisar si cambia

Si cambian los topes, la zona horaria de las ventanas o las columnas de `consultas_asistente`: este contrato y la sección 7 de `reglamentos-y-asistente.md`. Si cambia el interruptor o `estado_asistente`: `asistente-proteccion.md` 3.5.

## 10. Supuestos y dudas

- Supuesto: la zona UTC y el corte de las 21:00 de Argentina son los del contrato madre, ya aprobados.
- Supuesto: 10.000 neuronas por día es el cupo gratuito citado en el contrato madre; el campo `neuronas` es un valor **observado, no documentado** (D-072), por lo que sus cifras son una guía y no una medición oficial.
- No hay variables de entorno nuevas: los umbrales de alerta son constantes del código.
