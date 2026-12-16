# Laboratorio local (no es la demo)

```mermaid
%% Título: Laboratorio local con Ollama (separado de la demo)
%% Origen: app/Console/Commands/LaboratorioLocal.php, ia/laboratorio/README.md, ia/evaluacion/
%% Fecha: 2026-12-16 | Commit: sin indicar
flowchart LR
    subgraph PC["PC de la persona responsable"]
        direction LR
        P["ia/evaluacion/<br/>preguntas (JSON)"]
        K["php artisan<br/>ia:laboratorio"]
        O["Ollama<br/>Llama 3.2 3B<br/>127.0.0.1:11434"]
        R["ia/laboratorio/<br/>resultados (JSON)"]
        BD[("Base de desarrollo<br/>(solo lectura de reglamentos)")]
    end
    P --> K
    BD --> K
    K -->|"POST /api/chat"| O
    O --> K
    K --> R
```

Qué muestra: un comando que se corre en la PC, nunca en el sitio publicado (en producción sale sin hacer nada). Lee las preguntas de evaluación y el reglamento de cada torneo de la base de desarrollo, se las hace a Llama 3.2 3B en Ollama y guarda las mediciones en un archivo.
Usa el mismo pedido y el mismo validador que la demo, pero no escribe en la base ni usa contadores ni topes.
No corrige las respuestas: la corrección la hace la persona responsable. Los exámenes solo corren si el archivo coincide con su hash fijado.
No tiene ninguna conexión con la demo: la demo usa Gemma 4 en Cloudflare, y Llama nunca la reemplaza.
