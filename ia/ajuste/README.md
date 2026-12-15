# Ajuste propio de Llama 3.2 3B (laboratorio, no demo)

La demo usa Gemma 4 en Cloudflare. Esto es solo una prueba en la PC: Llama ajustado **nunca reemplaza a Gemma en la demo** ni se conecta con ella. El ajuste enseña cómo responder (JSON, cita, "el reglamento no lo dice"); el reglamento se sigue enviando en cada consulta.

## Origen de los datos

- `ejemplos.md`: 20 ejemplos y 4 reglamentos ficticios, **escritos por la persona responsable** (no se edita). Distintos de los reglamentos del sitio y de la evaluación.
- `variaciones.py` solo **combina** lo que escribió la persona responsable, sin texto nuevo: reordena los artículos (manteniendo sus números), agrega al final artículos de otros reglamentos de la persona responsable como distractores (renumerados; la respuesta y las citas no cambian) y repite cada ejemplo con combinaciones distintas. No cambia cifras ni redacta preguntas o respuestas. Salida: `datos/entrenamiento.jsonl`, 150 filas, semilla fija.
- **Segundo ajuste (v2).** El primero no superó a Llama base en citas; causa probable, sin comprobar: los reglamentos de los ejemplos son cortos (mediana 6 artículos) y los del sitio tienen 16. `ejemplos_v2.md` (archivo nuevo, lo escribe la persona responsable; `ejemplos.md` no se toca) trae unos 20 ejemplos nuevos y 2 reglamentos largos (cerca de 16 artículos, **cada artículo con título**), todos ficticios y distintos de los del sitio y de la evaluación. Con él, `variaciones.py` conserva las 150 filas anteriores (misma semilla y lógica) y suma unas 150 con reglamentos completados a 14-16 artículos usando los títulos. Salida: `datos/entrenamiento-v2.jsonl` (no pisa `datos/entrenamiento.jsonl`). Si `ejemplos_v2.md` no existe o no tiene ejemplos, avisa y escribe solo las 150 viejas.
- `instrucciones.txt`: copia de las instrucciones de la demo (`PedidoAsistente.php`). El mensaje del usuario tiene la misma forma que arma `PedidoAsistente`. Los artículos de la persona responsable no tienen título, así que quedan sin título; la versión del reglamento es el valor fijo "1".
- Ninguna pregunta de `ia/evaluacion/` se usa ni se lee.

## Formato de `ejemplos_v2.md` (plantilla, sin contenido real)

Igual que `ejemplos.md`, con dos diferencias: los artículos llevan título (`Art. N: Título | texto`, separados por ` | `) y los números de ejemplo y las letras de reglamento no pueden repetir los de `ejemplos.md` (ejemplos desde el 21; reglamentos `L1`, `L2`, etc.). Un ejemplo puede usar un reglamento de cualquiera de los dos archivos. Los campos son los mismos (Reglamento, Tipo, Pregunta, Respuesta, Artículos, No sé); máximo 3 artículos citados; `(ninguno)` y `No sé: sí` van juntos. Tipos: directa, combinada, sin respuesta, inyección.

```
## Reglamento L1: <nombre ficticio del torneo>
Art. 1: <Título del artículo 1> | <texto del artículo 1>
Art. 2: <Título del artículo 2> | <texto del artículo 2>
... (hasta unos 16 artículos)

### Ejemplo 21
Reglamento: L1
Tipo: <directa | combinada | sin respuesta | inyección>
Pregunta: <pregunta>
Respuesta: <respuesta>
Artículos: <números separados por coma, o (ninguno)>
No sé: <sí | no>
```

Las líneas que empiezan con `<!--` se ignoran. Cualquier otra línea que el script no entienda frena con un mensaje.

## Pasos (los corre la persona responsable; nada se ejecuta solo)

1. Generar los datos, desde `E:\dev\portal-torneos-demo`: `python ia\ajuste\variaciones.py`. Revisar una muestra de `datos/entrenamiento-v2.jsonl` (el cuaderno espera `entrenamiento.jsonl`: subir el v2 con ese nombre o avisar para ajustar el cuaderno).
2. Abrir `ajuste_colab.ipynb` en Colab **gratuito**, entorno GPU (T4). Si pide pagar o no hay placa, se cancela y se informa.
3. Correr las celdas en orden y subir a mano `entrenamiento.jsonl` cuando lo pida. Si pide un token de Hugging Face, pegarlo en la celda de entrada (no se guarda); el cuaderno no tiene claves.
4. Tope: **90 minutos desde el inicio del entrenamiento**. El cuaderno corta el entrenamiento a los 45 minutos; la exportación a GGUF va aparte. Si pasan los 90 sin un GGUF que cargue en Ollama, se cancela y ese es el resultado. Si no mejora, también.
5. Bajar el `.gguf` (Q4_K_M) y `registro_ajuste.json`. Renombrar el GGUF a `llama32-3b-ajustado-q4_k_m.gguf` y dejarlo junto al `Modelfile`. **No va a Git** (los archivos de modelos están excluidos).
6. `ollama create llama3.2-ajustado -f Modelfile` (Ollama solo en la PC, `num_ctx` 8192, sin puertos abiertos ni túneles). Comprobar que la plantilla coincide con la que imprimió el cuaderno.
7. Comparar con `php artisan ia:laboratorio llama3.2-ajustado --grupo=practica` (ver `ia/laboratorio/README.md`) con las mismas instrucciones, contexto y configuración que Llama base. El examen se corre solo con la regla de comparación ya fijada.

## Configuración registrada

Llama 3.2 3B Instruct (copia `unsloth/Llama-3.2-3B-Instruct`), QLoRA 4 bits, 2 épocas, rango 16, alfa 16, tasa 2e-4, lote 2 x acumulación 4, semilla 3407. Los valores reales usados quedan en `registro_ajuste.json`.

## Licencia y atribución

Built with Llama. Llama 3.2 is licensed under the Llama 3.2 Community License, Copyright (c) Meta Platforms, Inc. All Rights Reserved. El modelo derivado conserva el nombre "Llama" al comienzo (`llama3.2-ajustado`), según pide la licencia. La atribución y la licencia las debe confirmar el `verificador`: **[FALTA: confirmación del verificador]**.
