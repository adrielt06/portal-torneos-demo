# Laboratorio local (Llama en la PC)

Esto es el laboratorio, no la demo. La demo usa Gemma 4 en Cloudflare; Llama nunca la reemplaza.

Built with Llama

Llama 3.2 is licensed under the Llama 3.2 Community License, Copyright © Meta Platforms, Inc. All Rights Reserved.

## Qué hace

`php artisan ia:laboratorio {modelo=llama3.2:3b} {--grupo=practica}` le hace al modelo de Ollama las preguntas de `ia/evaluacion/<grupo>.json`. Usa el mismo pedido (`PedidoAsistente`: instrucciones, reglamento y pregunta) y el mismo validador (`ValidadorConsulta`) que la demo. Mide milisegundos, tokens de entrada y salida, tokens por segundo y tiempo de carga, y guarda `ia/laboratorio/resultados/<modelo>-<grupo>-<fecha>.json` con una fila por pregunta y un resumen.

- No corrige: la corrección la hace la persona responsable con `ia/evaluacion/reglas-de-correccion.md`.
- No escribe en la base (solo lee el reglamento de cada torneo), no usa contadores ni topes de la demo.
- Configuración: `num_ctx` 8192, `num_predict` igual al máximo de salida de la demo, `format` json, sin streaming. No envía temperatura (la demo tampoco).
- Los grupos de examen (`examen`, `examen-v2` y `examen-v3`) solo corren si su archivo coincide con el hash fijado: `examen` con `ia/evaluacion/hash-examen.sha256`, `examen-v2` con `ia/evaluacion/hash-examen-v2.sha256` y `examen-v3` con `ia/evaluacion/hash-examen-v3.sha256`. No se usan antes de tiempo.

## Grupos

| Grupo | Archivo | Hash |
|---|---|---|
| `practica` | `ia/evaluacion/practica.json` | no lleva |
| `practica-v2` | `ia/evaluacion/practica-v2.json` | no lleva |
| `examen` | `ia/evaluacion/examen.json` | `ia/evaluacion/hash-examen.sha256` |
| `examen-v2` | `ia/evaluacion/examen-v2.json` | `ia/evaluacion/hash-examen-v2.sha256` |
| `examen-v3` | `ia/evaluacion/examen-v3.json` | `ia/evaluacion/hash-examen-v3.sha256` |

- `practica.json` y `examen.json` son la versión 1 y quedan como línea base de comparación.
- `practica-v2.json` y `examen-v2.json` son las preguntas para los reglamentos nuevos (creadas el 8/12).
- El hash v2 se fija en `ia/evaluacion/hash-examen-v2.sha256`. Lo calcula la conversación principal, no el laboratorio. Hasta que exista ese archivo, `examen-v2` no corre.
- El reglamento de cada pregunta se toma de la base por torneo y `reglamento_version`, igual para todos los grupos.
- Si Ollama no responde, avisa y sale con error. Un error de servicio no se completa ni se repite.

## Cómo se corre (Docker en Windows)

1. Ollama abierto en Windows, escuchando solo en la propia PC (`127.0.0.1:11434`), sin puertos abiertos ni túneles. El modelo ya debe estar descargado.
2. Dentro del contenedor, `OLLAMA_URL` es `http://host.docker.internal:11434` (valor por defecto).
3. Con una base de pruebas (`migrate:fresh` la borra y las migraciones cargan los torneos y reglamentos ficticios), correr:

```
docker run --rm --network <red-de-la-base> --network bridge \
  -v "<ruta-del-repositorio>:/app" -w /app \
  -e APP_KEY=<clave-generada> -e DB_CONNECTION=pgsql -e DB_HOST=<contenedor-de-la-base> \
  -e DB_DATABASE=<base> -e DB_USERNAME=<usuario> -e DB_PASSWORD=<contraseña> \
  -e OLLAMA_URL=http://host.docker.internal:11434 \
  <imagen-de-pruebas> sh -c "php artisan migrate:fresh --force -q && php artisan ia:laboratorio llama3.2:3b --grupo=practica"
```

Desde Git Bash, anteponer `MSYS_NO_PATHCONV=1` al comando.

Se usan dos redes: la de la base resuelve el contenedor de la base, y `bridge` llega a Ollama en la PC (`host.docker.internal` no se resuelve en la red de la base; `--add-host` no funcionó en Docker Desktop).
`migrate:fresh` borra esa base: usar solo una base de pruebas, porque los reglamentos ficticios los cargan las migraciones.

## Datos

Solo datos ficticios: torneos de ejemplo y preguntas inventadas. No usar datos reales. Los archivos de modelos no van a Git.
