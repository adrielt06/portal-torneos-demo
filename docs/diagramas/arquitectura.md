# Arquitectura de la demo

```mermaid
%% Título: Arquitectura de la demo (Portal de Torneos - demo académica)
%% Origen: routes/web.php, bootstrap/app.php, Dockerfile, config/cache.php, config/session.php,
%%   app/Http/Controllers/, app/Asistente/, app/Limites/, app/RespuestasGuardadas/
%% Fecha: 2026-12-16 | Commit: sin indicar
flowchart LR
    N["Navegador"]
    subgraph R["Render: Laravel en Docker"]
        direction TB
        M1["Sesión, amistades,<br/>inscripción, perfil"]
        M2["Panel del admin:<br/>torneos y publicaciones"]
        M3["Noticias, calendario,<br/>avisos (sin IA)"]
        subgraph A["Asistente"]
            direction TB
            A1["Tope por IP"]
            A2["Filtro de entrada"]
            A3["Disyuntor e<br/>interruptor"]
            A4["Topes por cuenta<br/>y del sitio"]
            A5["Respuestas guardadas"]
            A6["Panel de uso"]
        end
    end
    B[("Neon<br/>PostgreSQL")]
    C["Cloudflare Workers AI<br/>Gemma 4"]
    N -->|"HTTPS"| R
    R -->|"SQL cifrado"| B
    A -->|"HTTPS, token<br/>del servidor"| C
```

```mermaid
%% Título: Capas de caché y de guardado de la demo
%% Origen: Dockerfile (CACHE_STORE y SESSION_DRIVER), config/cache.php, config/session.php,
%%   app/Asistente/Servicio/Puntos/ResultadoParaDisyuntor.php, app/Limites/Contador.php,
%%   app/RespuestasGuardadas/Respaldo.php, ConsultaAsistenteController.php
%% Fecha: 2026-12-16 | Commit: sin indicar
flowchart LR
    L["Laravel"]
    subgraph B["Neon PostgreSQL"]
        direction TB
        S["Sesiones<br/>(driver database)"]
        K["Caché de Laravel<br/>(store database)"]
        Q["Consultas por clave<br/>(repetición sin llamar)"]
        G["Respuestas guardadas"]
        E["Estado del disyuntor"]
    end
    C["Gemma 4"]
    L --> S
    L --> K
    L --> Q
    L --> G
    L --> E
    L -.->|"solo si no se repite<br/>la clave"| C
```

Qué muestra: el navegador solo habla con Laravel, que corre en Docker en Render. Laravel es lo único que usa la base en Neon y lo único que llama a Gemma 4 en Cloudflare, con un token del servidor.
Las páginas de torneos, noticias y calendario no llaman a la IA. El asistente pasa por el tope por IP, el filtro, el estado con disyuntor, los topes de cuenta y del sitio, y recién ahí llama a Gemma.
No hay una caché de respuestas del modelo. Lo que existe es la caché de Laravel guardada en la base (se usa para marcar un rechazo del disyuntor), las sesiones en la base y la repetición de una consulta por su clave, que devuelve el resultado ya guardado sin volver a llamar.
Las respuestas guardadas son textos fijos cargados de antemano; se muestran cuando el asistente está apagado o no disponible y también cuando falla el proveedor de IA. El panel de uso es de solo lectura y está dentro de `/admin/asistente`.
El laboratorio local no figura acá porque no tiene conexión con la demo (ver `laboratorio.md`).
