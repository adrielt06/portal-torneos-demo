# Contrato: prueba temporal de la conexión Render a Cloudflare

Estado: aprobado el 1 de diciembre de 2026. No autoriza las llamadas reales

> **Nota del 2 de diciembre de 2026 (D-067):** esta página quedó **apagada de forma permanente** (`PRUEBA_IA_HABILITADA=false`) y **no suma al contador del asistente** (`reglamentos-y-asistente.md`). El contrato se conserva como registro de la prueba que se hizo; no se vuelve a encender sin revisar antes el principio del cupo diario de ese contrato.

Proyecto: Portal de Torneos — demo académica. Los textos de ejemplo son ficticios.

Esto no es el asistente. Es una prueba temporal para comprobar, con llamadas reales y limitadas, que el sitio publicado puede hablar con Gemma 4 en Cloudflare Workers AI, comparar tres formas de pedir la respuesta y ver qué datos de consumo informa el servicio. No reemplaza los logs del asistente, que se definen aparte. Se apaga o se retira al terminar.

**Las llamadas reales requieren autorización expresa de la persona responsable del proyecto.** Ninguna prueba automática llama a Cloudflare: la IA se simula siempre.

## 1. Flujo y disparador

1. Una persona con rol `administrador` y sesión iniciada abre `GET /admin/prueba-ia` y pulsa un botón (POST con CSRF).
2. El sitio reserva el uso en la base, **cierra la transacción** y recién después llama a Cloudflare con la clave guardada en variables de entorno.
3. Valida la respuesta, guarda el resultado y redirige a la misma página.

La ruta existe solo si `PRUEBA_IA_HABILITADA=true` (apagada por defecto). Son páginas Blade y un formulario: no están en `docs/openapi.yaml`.

## 2. Pedido (POST `/admin/prueba-ia`)

| Campo | Reglas |
|---|---|
| `variante` | Obligatorio. Exactamente `A`, `B` o `C` |
| `clave_idempotencia` | Obligatorio. UUID que el servidor genera al mostrar la página y viaja oculto |
| `_token` | Obligatorio (CSRF) |

No hay texto libre ni elección de modelo. Cualquier campo extra se ignora. Permisos: sesión y rol `administrador`.

## 3. Lo que se envía a Cloudflare

**Documentación oficial consultada** (es documentación, no una prueba real; el comportamiento queda sin comprobar hasta la primera llamada): esquemas de entrada y salida del modelo en `developers.cloudflare.com/workers-ai/models/gemma-4-26b-a4b-it/` (`sync-input.json` y `sync-output.json`) y la página de JSON Mode en `developers.cloudflare.com/workers-ai/features/json-mode/`.

**Ruta elegida:** `POST https://api.cloudflare.com/client/v4/accounts/<ID_DE_CUENTA_EN_VARIABLE_DE_ENTORNO>/ai/run/@cf/google/gemma-4-26b-a4b-it`, con `Authorization: Bearer <CLAVE_EN_VARIABLE_DE_ENTORNO>`. Se elige porque es la ruta con el modelo propio en la dirección y cuya entrada es la que documenta `chat_template_kwargs` y `response_format` para este modelo. La alternativa documentada (`.../ai/v1/chat/completions`, con el modelo en el cuerpo) no se usa. Ninguna de las dos queda comprobada hasta la prueba real.

Cuerpo común a las tres variantes, todo fijo en el servidor:

- `messages`: un mensaje `system` (instrucciones: responder solo con un JSON con `respuesta`, `articulo` y `no_se`, citando el artículo del reglamento dado) y uno `user` con un reglamento ficticio breve de tres artículos y una pregunta fija. Pregunta: "¿Cuántas personas puede anotar cada equipo en la lista?". El artículo 2 del reglamento ficticio dice que son 8 como máximo.
- `max_completion_tokens`: 1000 (`max_tokens` está obsoleto y no se usa).
- `stream`: `false`.
- Nada de datos de la cuenta de la persona (apodo, correo).

### Las tres variantes

B cambia **una sola cosa** respecto de A, y C cambia **una sola cosa** respecto de B. Así, A y B comparan el razonamiento, y B y C comparan el formato.

| Variante | Diferencia |
|---|---|
| A | Ninguna: sin `<|think|>` en las instrucciones y sin `chat_template_kwargs` ni `response_format` |
| B | A, más `chat_template_kwargs: {"enable_thinking": false}` |
| C | B, más `response_format` con esquema JSON (abajo). Mantiene `enable_thinking: false` |

**Aclaración sobre A:** según el esquema de entrada, `enable_thinking` vale `true` por omisión. Por eso A **podría tener el razonamiento activado** aunque no tenga `<|think|>`. Que A desactive o no el razonamiento es justamente lo que mide la prueba. `clear_thinking` no se usa. La configuración final de razonamiento y de formato se decide después de la prueba, no acá.

**Forma de `response_format` en C** (la forma del esquema de entrada de Gemma 4, no la de la página general de JSON Mode):

```json
{
  "type": "json_schema",
  "json_schema": {
    "name": "respuesta_prueba",
    "strict": true,
    "schema": {
      "type": "object",
      "properties": {
        "respuesta": {"type": "string"},
        "articulo": {"type": "integer"},
        "no_se": {"type": "boolean"}
      },
      "required": ["respuesta", "articulo", "no_se"],
      "additionalProperties": false
    }
  }
}
```

- `strict: true` es **una propuesta** (la documentación no da valor por omisión). No promete que el modelo cumpla el esquema.
- Riesgo anotado: la página general de JSON Mode muestra el esquema directamente dentro de `json_schema`, sin `name` ni `schema`. Se usa solo la forma de arriba; **no se prueban las dos**. Si el servicio rechaza la forma, el resultado se registra como error.
- Esa página tampoco lista a Gemma 4 entre los modelos compatibles (puede estar incompleta) y menciona el error "JSON Mode couldn't be met" sin documentar su código HTTP ni su estructura.
- Laravel valida la respuesta siempre, también con C.

## 4. Tope, reserva e idempotencia

Tope persistente en la base. Tope efectivo = el menor entre `PRUEBA_IA_MAX_LLAMADAS` y **12, fijo en el código**. Un valor ausente, negativo o no entero equivale a 0. **Con 0 no se puede llamar.** El valor predeterminado es 0.

**Cómo se autoriza en la práctica:** la persona responsable autoriza por separado cada tanda y entonces sube el valor total en Render (es un total acumulado, no un incremento; cambiarlo requiere reiniciar o volver a publicar, supuesto por confirmar):

| Tanda | Valor | Uso |
|---|---|---|
| 1 | 1 | Una sola llamada, variante A |
| 2 | 3 | Completar A |
| 3 | 6 | Variante B (3 llamadas) |
| 4 | 9 | Variante C (3 llamadas) |
| 5 | 12 | Margen (3 llamadas), solo si hace falta |

Sin una autorización nueva, el valor no se sube. Al terminar se pone `PRUEBA_IA_HABILITADA=false` y `PRUEBA_IA_MAX_LLAMADAS=0`.

Orden de los pasos del POST:

1. Comprobar: ruta habilitada, sesión, rol, variables `WORKERS_AI_ACCOUNT_ID` y `WORKERS_AI_TOKEN` presentes (si faltan, 503 sin reservar nada).
2. Validar `variante` y `clave_idempotencia`.
3. **Transacción corta de reserva**, con un bloqueo de la base que serializa los pedidos simultáneos:
   1. Si ya existe una fila con esa `clave_idempotencia`: no se llama (sección siguiente).
   2. Si hay una reserva sin terminar de menos de 60 s: 409.
   3. Si las reservas existentes alcanzan el tope efectivo: 429.
   4. Insertar la fila (`clave_idempotencia` única, variante, estado `reservada`, hora).
4. **COMMIT antes de llamar a Cloudflare.** Durante la espera no hay transacción abierta ni bloqueos.
5. Llamar a Cloudflare (sección 5).
6. En otra transacción breve, guardar el resultado en la misma fila.
7. Registrar el log y redirigir.

**Cada llamada enviada cuenta, aunque falle** (tiempo agotado, error, respuesta inválida). Una reserva que se interrumpe antes de terminar también cuenta: se cuenta de más, nunca de menos. El tope lo garantiza la base (bloqueo y unicidad), no la memoria de la aplicación.

**Idempotencia:**

| Situación | Resultado |
|---|---|
| Misma clave, resultado guardado | No se llama. Se muestra el resultado. No cuenta de nuevo |
| Misma clave, fila `reservada` | No se llama. "La prueba está en curso o quedó interrumpida. Recargá la página para generar una nueva." |
| Doble clic | Misma clave: una sola llamada |
| Recargar y pulsar de nuevo | Clave nueva: llamada nueva, cuenta en el tope |

## 5. Tiempos y reintentos

- 20 s de espera total en el servidor (5 s para conectar, valor propuesto) y 30 s en el navegador. El script debe poder esperar más de 20 s.
- Supuesto sin confirmar: cuánto tolera el proxy de Render antes de cortar. Se anota al probar.
- **Sin reintentos automáticos.** Cada reintento gastaría tope, un fallo rápido es en sí un resultado de la prueba, y repetir a mano ya es posible y cuenta igual.

## 6. Validación de la respuesta (siempre)

El formato JSON no está garantizado. El sitio no da nada por hecho:

1. Sin respuesta HTTP: `timeout` o `conexion`.
2. El cliente HTTP **no sigue redirecciones**, para no enviar el pedido ni la clave a otra dirección. Código HTTP: 3xx, `respuesta_invalida`; 401 o 403, `clave`; 429, `limite_cloudflare`; otros 4xx, `http_4xx`; 5xx, `http_5xx`. Si la respuesta de error indica en forma reconocible que no se pudo cumplir el esquema ("JSON Mode couldn't be met"), la categoría es `json_mode_no_cumplido`; **no se guarda ni registra el mensaje literal**. El código HTTP de ese error no está documentado: se registra el que llegue.
3. Si el cuerpo no es JSON válido: `respuesta_invalida`.
4. Se aceptan **solo dos formas**: `choices` en la raíz del cuerpo, o `choices` dentro de `result`. Se registra cuál llegó (`forma_respuesta`: `raiz`, `result` o `ninguna`). Cualquier otra forma, `respuesta_invalida`.
5. Se toma `choices[0].message.content` (texto o nulo). Nulo o vacío: `respuesta_invalida`.
6. `choices[0].finish_reason`: se registra si es `stop`, `length`, `tool_calls`, `content_filter` o `function_call`; otro valor se registra como `otro`. `length` con contenido vacío sugiere que el razonamiento gastó los 1000 tokens.
7. Validación estricta del contenido: JSON puro, sin texto extra ni cercos de código, con exactamente `respuesta` (texto no vacío, hasta 400 caracteres), `articulo` (entero) y `no_se` (booleano). Resultado: `json_valido` y `esquema_ok`. Si alguno es falso, el estado es `respuesta_invalida`, aunque el código HTTP sea 2xx; `ok` exige que los dos sean verdaderos.
8. `cita_esperada`: `articulo` igual a 2 (solo informativo).
9. Una respuesta inválida nunca se presenta como correcta.

Mensajes para la persona administradora: `timeout` "Cloudflare no respondió en 20 segundos."; `conexion` "No se pudo conectar con Cloudflare."; `clave` "Cloudflare rechazó la clave. Revisá la configuración."; `limite_cloudflare` "Cloudflare indica que se alcanzó su límite."; `json_mode_no_cumplido` "Cloudflare no pudo cumplir el esquema JSON pedido."; `http_4xx` y `http_5xx` "Cloudflare devolvió un error."; `respuesta_invalida` "La respuesta no tenía el formato esperado."

## 7. Tokens y razonamiento

`usage` es opcional en la respuesta. Según la documentación, si está presente trae `prompt_tokens`, `completion_tokens` y `total_tokens`, y opcionalmente `completion_tokens_details.reasoning_tokens`.

- `tokens_entrada`, `tokens_salida`, `tokens_total` y `tokens_razonamiento` se completan **solo** con esos campos cuando existen y son números enteros. Si no, `null`. **Nunca se estiman ni se inventan.**
- Se registra además la **estructura**: los nombres de las claves del primer nivel, de `choices[0].message` (nombres solamente) y de `usage` hasta dos niveles, solo con letras, números y guiones bajos, hasta 40 caracteres y 30 nombres. Sirve para detectar campos no documentados.
- Si aparece cualquier campo con el texto del razonamiento, **no se guarda ni se registra**; a lo sumo queda su nombre en la estructura.

## 8. Qué se ve, qué va al log y qué se guarda

**En pantalla** (solo administrador, tras el redireccionamiento): llamadas usadas y tope efectivo; por llamada: variante, hora, estado, código HTTP, ms, `forma_respuesta`, `finish_reason`, las tres validaciones, los cuatro números de tokens (o "no informado"), la estructura y el texto de la respuesta. Un botón por variante, con una clave nueva en cada carga.

**En el log** (una línea JSON, evento `ia.prueba`):

| Campo | Contenido |
|---|---|
| `ts`, `nivel`, `evento`, `solicitud` | Los comunes |
| `origen` | `cloudflare` |
| `modelo` | `@cf/google/gemma-4-26b-a4b-it` |
| `variante` | `A`, `B` o `C` |
| `payload` | La variante y la **estructura del pedido con el texto oculto**: roles de los mensajes con `"[oculto: N caracteres]"`, `max_completion_tokens`, `stream`, en B y C `chat_template_kwargs.enable_thinking: false` y, solo en C, `response_format` como `"presente"` |
| `estado`, `http`, `ms` | Resultado, código HTTP (o `null`) y tiempo total medido por el sitio |
| `forma_respuesta`, `finish_reason` | Ver sección 6 |
| `json_valido`, `esquema_ok`, `cita_esperada` | Booleanos |
| `tokens_entrada`, `tokens_salida`, `tokens_total`, `tokens_razonamiento` | Los informados por el servicio o `null` |
| `estructura_respuesta` | Lista de nombres (sección 7) |
| `llamadas_usadas`, `tope` | Contador y tope efectivo |

Ejemplo ficticio (los números son inventados; solo muestran el formato):

```json
{"ts":"2026-12-01T18:00:00Z","nivel":"info","evento":"ia.prueba","solicitud":"ejemplo-0001","origen":"cloudflare","modelo":"@cf/google/gemma-4-26b-a4b-it","variante":"B","payload":{"variante":"B","messages":[{"rol":"system","texto":"[oculto: 480 caracteres]"},{"rol":"user","texto":"[oculto: 910 caracteres]"}],"max_completion_tokens":1000,"stream":false,"chat_template_kwargs":{"enable_thinking":false}},"estado":"ok","http":200,"ms":3100,"forma_respuesta":"raiz","finish_reason":"stop","json_valido":true,"esquema_ok":true,"cita_esperada":true,"tokens_entrada":410,"tokens_salida":60,"tokens_total":470,"tokens_razonamiento":null,"estructura_respuesta":["choices","usage"],"llamadas_usadas":1,"tope":1}
```

`ia.prueba_rechazada`: `solicitud`, `variante` y `motivo` (`tope`, `en_curso`, `repetida`, `deshabilitada`, `sin_configuracion`).

**Nunca en el log:** el texto de la respuesta, la pregunta, el reglamento, las instrucciones, la clave de idempotencia, el token CSRF, cuerpos de pedido o respuesta, encabezados, la clave, el identificador de cuenta, la dirección completa del servicio, el correo, la IP, el mensaje literal de errores de Cloudflare ni mensajes de excepción (los errores del cliente HTTP incluyen la dirección con el identificador de cuenta: se reducen a la categoría).

**En la base** (tabla temporal): clave de idempotencia, variante, estado, horas de creación y de fin, código HTTP, ms, `forma_respuesta`, `finish_reason`, las tres validaciones, los cuatro números de tokens (nulos si no hay), la estructura y `texto_respuesta` **truncado a 4.000 caracteres**, más el número del usuario que ejecutó. El texto de la respuesta se guarda **solo en la base**, nunca en logs. No se guardan encabezados, la clave, el cuerpo completo ni el identificador de cuenta. No hay datos de personas en el texto: pregunta y reglamento son fijos y ficticios.

## 9. Errores del pedido

| Caso | Código | Mensaje |
|---|---|---|
| Interruptor apagado | 404 | Página "No encontrada" |
| Sin sesión | 302 a `/ingreso` | — |
| Rol distinto de administrador | 403 | "No tenés permiso para ver esta página." |
| CSRF inválido | 419 | "La página caducó. Volvé a cargar la página." |
| `variante` o clave inválidas | 422 | "Pedido inválido. Recargá la página." |
| Faltan variables de la IA | 503 | "La conexión con la IA no está configurada." (no cuenta) |
| Otra prueba en curso | 409 | "Hay una prueba en curso. Esperá unos segundos." |
| Tope efectivo alcanzado (incluye tope 0) | 429 | "No hay llamadas disponibles: se alcanzó el tope de la prueba." |
| La llamada se hizo y falló | 302 a la página; la fila muestra el estado | Mensajes de la sección 6 (cuenta en el tope) |

## 10. Variables de entorno de este contrato

| Variable | Propósito | Secreta | Dónde se carga | Valor |
|---|---|---|---|---|
| `PRUEBA_IA_HABILITADA` | Interruptor de la ruta | No | Render, y `.env` local si se prueba | `false` |
| `PRUEBA_IA_MAX_LLAMADAS` | Tope total persistente, máximo efectivo 12 | No | Render | `0` |
| `WORKERS_AI_ACCOUNT_ID` | Identificador de cuenta de Cloudflare (se trata como secreto) | Sí | Render y `.env` local | — |
| `WORKERS_AI_TOKEN` | Clave de Workers AI con permisos solo para Workers AI | Sí | Render y `.env` local | — |

El modelo, `max_completion_tokens`, los 20 s y el máximo fijo de 12 son constantes del código.

## 11. Ejemplos ficticios

Pedido (campos del formulario):

```text
variante=C
clave_idempotencia=00000000-0000-4000-8000-000000000001
_token=<TOKEN_CSRF_DE_LA_PAGINA>
```

Respuesta: `302 Location: /admin/prueba-ia`.

| Entrada | Resultado |
|---|---|
| `variante=D` | 422 |
| Misma `clave_idempotencia` otra vez | 302; sin llamada nueva |
| Llamada con tope efectivo 3 y tres reservas | 429 |
| Cuenta de jugador | 403 |
| Cloudflare no responde en 20 s | 302; la fila muestra `timeout` y el contador sube en uno |

## 12. Criterios de aceptación

### Automáticos

La IA siempre se simula; ninguna prueba llama a Cloudflare.

1. Con `PRUEBA_IA_HABILITADA=false`, `GET` y `POST /admin/prueba-ia` devuelven 404.
2. Sin sesión, 302 a `/ingreso`; con jugador, 403; con administrador, 200 en el GET.
3. Un POST sin `_token` devuelve 419 y no hay llamada simulada.
4. `variante` inválida (`D`, vacía, ausente) o `clave_idempotencia` mal formada devuelven 422, sin llamada ni fila.
5. Campos extra (`modelo=otro`, `pregunta=hola`) no cambian lo que se envía: el pedido simulado lleva siempre el modelo y los textos fijos y no contiene datos de la cuenta.
6. El pedido simulado de A no contiene `<|think|>`, `chat_template_kwargs` ni `response_format`; el de B es igual a A más `chat_template_kwargs.enable_thinking` en `false`; el de C es igual a B más `response_format` con el esquema de la sección 3, y conserva `chat_template_kwargs.enable_thinking` en `false`. Las tres llevan `max_completion_tokens` igual a 1000, `stream` en `false` y van a la ruta `ai/run` con el modelo fijo.
7. Con tope efectivo 0 (valor ausente, negativo o no entero incluidos), ninguna llamada llega al simulado y la respuesta es 429. Con un valor mayor que 12, el tope efectivo es 12.
8. Con tope 8, las llamadas 1 a 8 llegan al simulado y la novena devuelve 429 sin llamada, aunque las anteriores hayan fallado (tiempo agotado, 500, JSON inválido).
9. Con 20 pedidos simultáneos con claves distintas y tope 8, en PostgreSQL real, el simulado recibe como máximo 8 llamadas.
10. Dos pedidos con la misma `clave_idempotencia` producen una sola llamada y el mismo resultado.
11. Mientras el simulado "espera", no hay transacción abierta (nivel de transacción cero) y la fila reservada ya es visible desde otra conexión. Un pedido concurrente devuelve 409.
12. Sin `WORKERS_AI_ACCOUNT_ID` o `WORKERS_AI_TOKEN`, 503 y sin fila nueva.
13. Una respuesta simulada correcta, con `choices` en la raíz o dentro de `result`, da `json_valido`, `esquema_ok` y `cita_esperada` verdaderos y registra `forma_respuesta`. Una forma distinta, texto no JSON, un campo faltante, tipos equivocados, cercos de código, contenido nulo o vacío y cuerpo no JSON no se presentan como correctos: el estado es `respuesta_invalida`. Una respuesta 3xx tiene el mismo estado, y el pedido no se repite en la dirección de destino.
14. Con `usage` completo, la fila y el log tienen los tokens de entrada, salida y total y, si existe, `completion_tokens_details.reasoning_tokens`. Sin `usage` o con nombres distintos, quedan en `null` y nada se estima.
15. Un campo simulado con texto de razonamiento no aparece en la base ni en el log.
16. Una respuesta de error simulada que dice "JSON Mode couldn't be met" da la categoría `json_mode_no_cumplido` y su mensaje literal no queda en la base ni en el log.
17. El log de cada llamada es una línea JSON con `payload` con el texto oculto, `http`, `ms` y los tokens (o `null`); no contiene el texto de la respuesta, la pregunta, el reglamento, la clave de idempotencia, el token CSRF, la clave, el identificador de cuenta, la dirección completa del servicio ni un mensaje de excepción (se prueba con un simulado que falla con un texto marcador).
18. La base guarda `texto_respuesta` truncado a 4.000 caracteres, y la pantalla muestra el texto, los contadores, las validaciones y los tokens o "no informado".
19. Con un simulado que tarda más de 20 s, el estado es `timeout`, el contador sube en uno y no hay reintento.
20. El contador persiste: con filas existentes en la base, reiniciar el proceso no lo reinicia.
21. El repositorio no contiene la clave, el identificador de cuenta ni respuestas reales de Cloudflare.

### En el sitio publicado

1. Con la ruta apagada, `/admin/prueba-ia` devuelve 404.
2. Antes de la primera llamada real, la persona responsable autorizó expresamente la tanda y el valor de `PRUEBA_IA_MAX_LLAMADAS`; el registro de la prueba indica cuántas llamadas se hicieron.
3. Con tope 0 y la ruta encendida, no se llama a Cloudflare.
4. Tras cada llamada real, el log de Render muestra el `payload` con el texto oculto, el código HTTP, los ms y los tokens informados o `null`, sin datos sensibles. Se revisa antes de guardarlo como evidencia.
5. Se anotan: qué ruta y qué forma de respuesta se observaron, si A tuvo razonamiento activo (por `tokens_razonamiento` y `finish_reason`), si B lo evitó, si C devolvió un JSON que cumple el esquema y qué campos de `usage` llegaron.
6. Al terminar, la ruta queda apagada y el tope en 0.

### Pendientes para el jueves 3

Ninguno propio de este contrato.
