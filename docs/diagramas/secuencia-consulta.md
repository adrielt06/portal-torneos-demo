# Secuencia de una consulta al asistente

La consulta es `POST /asistente/consultas` (JSON). Se divide en dos partes: antes de reservar y después de reservar.

## Parte 1: controles antes de llamar a la IA

La parte 1 se reparte en dos diagramas para que se lean en A4.

### Parte 1a: CSRF, sesión, configuración, disyuntor y consentimiento

```mermaid
%% Título: Consulta al asistente, parte 1a (CSRF, sesión, configuración, disyuntor, consentimiento)
%% Origen: app/Http/Controllers/ConsultaAsistenteController.php (pasos 1 a 5), routes/web.php,
%%   app/Asistente/Servicio/ (Puntos/EstadoAsistente), app/RespuestasGuardadas/Respaldo.php
%% Fecha: 2026-12-16 | Commit: sin indicar
sequenceDiagram
    actor U as Navegador
    participant L as Laravel
    participant D as Neon
    U->>L: POST /asistente/consultas<br/>(torneo, pregunta, clave, CSRF)
    alt sin token CSRF
        L-->>U: 419
    else sin sesión
        L-->>U: 401 sin_sesion
    else asistente apagado por configuración
        L->>D: leer respuestas guardadas
        L-->>U: 503 asistente_apagado + respuestas
    else IA sin configurar
        L-->>U: 503 no_configurado
    end
    L->>D: leer estado del disyuntor
    alt apagado o disyuntor abierto
        L->>D: leer respuestas guardadas
        L-->>U: 503 asistente_no_disponible<br/>(Retry-After si es disyuntor)
    end
    L->>D: ¿consentimiento vigente?
    alt sin consentimiento
        L-->>U: 403 consentimiento_requerido
    end
```

Cómo se lee (parte 1a): el servidor revisa en orden el CSRF, la sesión, la configuración, el estado del asistente y el consentimiento. Cada rechazo corta la consulta sin reservar ni contar en los topes de la cuenta o del sitio.
Los 503 de apagado o de no disponible traen hasta 3 respuestas guardadas del torneo, leídas de la base; si el torneo no sirve, la lista va vacía.
Sigue en la parte 1b.

### Parte 1b: pedido, modo, tope por IP, filtro y prueba de reapertura

```mermaid
%% Título: Consulta al asistente, parte 1b (pedido, modo, tope por IP, filtro, reapertura)
%% Origen: app/Http/Controllers/ConsultaAsistenteController.php (pasos 6 bis a 7 bis), routes/web.php,
%%   app/Asistente/Servicio/ (ValidadorPedido, Puntos/FiltroEntrada), app/Limites/LimiteIp.php
%% Fecha: 2026-12-16 | Commit: sin indicar
sequenceDiagram
    actor U as Navegador
    participant L as Laravel
    participant D as Neon
    L->>L: validar pedido y modo
    alt pedido inválido
        L-->>U: 422 pedido_invalido
    end
    L->>D: contar pedido por IP
    alt tope por IP superado
        L-->>U: 429 limite_ip (Retry-After)
    end
    L->>L: filtro de entrada
    alt pregunta desviada
        L-->>U: 422 pregunta_desviada
    end
    L->>D: prueba de reapertura<br/>(solo si la espera del disyuntor terminó)
    alt otra consulta ganó la prueba
        L-->>U: 503 asistente_no_disponible
    end
```

Cómo se lee (parte 1b): después del consentimiento, el servidor valida el pedido y el modo, cuenta el pedido por IP, aplica el filtro de entrada y, al final, la prueba de reapertura. Los rechazos de esta parte también cortan la consulta sin reservar ni contar en los topes de la cuenta o del sitio.
El administrador puede pedir un modo del modelo en el pedido; para el resto, el modo sale de la configuración.
Un torneo en borrador o cancelado se trata como inexistente (mismo 422).
Sigue en la parte 2.

## Parte 2: reserva, llamada a Gemma y cierre

```mermaid
%% Título: Consulta al asistente, parte 2 (reserva, llamada y cierre)
%% Origen: app/Http/Controllers/ConsultaAsistenteController.php (pasos 8 a 14),
%%   app/Asistente/Servicio/ReservadorConsulta.php, app/Asistente/Consulta/ClienteAsistente.php,
%%   app/Asistente/Consulta/ValidadorConsulta.php, app/Asistente/Servicio/RespuestaAsistente.php
%% Fecha: 2026-12-16 | Commit: sin indicar
sequenceDiagram
    actor U as Navegador
    participant L as Laravel
    participant D as Neon
    participant C as Gemma 4 (Cloudflare)
    L->>D: BEGIN, cerrojo, reservar fila y contar
    D-->>L: COMMIT (cerrojo suelto)
    alt misma clave
        L-->>U: mismo resultado, repetida=true<br/>(409 en_curso o interrumpida si no terminó)
    else otra consulta en curso
        L-->>U: 409 ocupado (Retry-After)
    else tope de cuenta o del sitio
        L-->>U: 429 limite_* (Retry-After)
    end
    Note over L,D: sin transacción abierta durante la llamada
    L->>C: POST /ai/run (hasta 20 s)
    C-->>L: respuesta con tokens
    opt falla rápida de conexión (menos de 2 s)
        L->>D: reservar el reintento
        L->>C: segundo intento (una sola vez)
    end
    L->>L: validar JSON, citas y cifras
    L->>D: guardar resultado (transacción breve)
    L->>D: registrar resultado para el disyuntor
    alt respuesta con cita, no_se o no_verificada
        L-->>U: 200 con texto, citas literales y restantes_hoy
    else falló el proveedor o la validación
        L->>D: leer respuestas guardadas
        L-->>U: 504 tiempo_agotado, 502 proveedor_error,<br/>503 cupo_proveedor o 502 respuesta_invalida<br/>+ respuestas_guardadas
    end
```

Cómo se lee: la reserva se hace en una transacción corta que termina (COMMIT) antes de llamar a Gemma; durante la espera no hay transacción ni bloqueo abierto. Cada llamada se reserva antes en el tope del sitio.
La espera total es de 20 s y hay un único reintento, solo si la conexión falló enseguida.
Las citas se validan contra el reglamento enviado (1 a 3 artículos que existan, y cifras respaldadas por esos artículos); si no pasan, la respuesta es `no_verificada` y el texto de las citas sale siempre de la base, no del modelo. Si falla el guardado en la base, la fila se cierra como `respuesta_invalida` (502). Si la base no responde, 503 `base_no_disponible`.
Cuando Gemma falla (o la respuesta no valida), el error trae también `respuestas_guardadas` (lista vigente del torneo; si la lectura falla, el error sale igual sin el campo). El navegador muestra el error y debajo la lista, sin ocultar el formulario, así se puede reintentar. Los demás rechazos (429, 422, 403, 401, 419, 409, 503 `no_configurado` y `base_no_disponible`) no la traen. El log registra el evento sin la pregunta, la respuesta ni la IP.
