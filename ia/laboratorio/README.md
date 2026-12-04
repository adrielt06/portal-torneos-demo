# Laboratorio local (Llama en la PC)

Esto es el laboratorio, no la demo. La demo usa Gemma 4 en Cloudflare; Llama nunca la reemplaza.

## Qué hace

`php artisan ia:laboratorio {modelo=llama3.2:3b} {--grupo=practica}` le hace al modelo de Ollama las preguntas de `ia/evaluacion/`. Usa el mismo pedido (`PedidoAsistente`: instrucciones, reglamento y pregunta) y el mismo validador (`ValidadorConsulta`) que la demo. Mide milisegundos, tokens de entrada y salida, tokens por segundo y tiempo de carga, y guarda `ia/laboratorio/resultados/<modelo>-<grupo>-<fecha>.json` con una fila por pregunta y un resumen.

- No corrige: la corrección la hace Adriel con `ia/evaluacion/reglas-de-correccion.md`.
- No escribe en la base (solo lee el reglamento de cada torneo), no usa contadores ni topes de la demo.
- Configuración: `num_ctx` 8192, `num_predict` igual al máximo de salida de la demo, `format` json, sin streaming. No envía temperatura (la demo tampoco).
- `--grupo=examen` solo corre si el archivo coincide con `hash-examen.sha256`. No se usa antes de tiempo.
- Si Ollama no responde, avisa y sale con error. Un error de servicio no se completa ni se repite.

## Cómo se corre (Docker en Windows)

1. Ollama abierto en Windows, escuchando solo en la propia PC (`127.0.0.1:11434`), sin puertos abiertos ni túneles. El modelo ya debe estar descargado.
2. Dentro del contenedor, `OLLAMA_URL` es `http://host.docker.internal:11434` (valor por defecto).
3. Con la base de desarrollo cargada (los torneos de ejemplo), correr:

```
docker compose exec app php artisan ia:laboratorio llama3.2:3b --grupo=practica
```

(El nombre del servicio depende del `docker-compose` del proyecto.)

## Datos

Solo datos ficticios: torneos de ejemplo y preguntas inventadas. No usar datos reales. Los archivos de modelos no van a Git.
