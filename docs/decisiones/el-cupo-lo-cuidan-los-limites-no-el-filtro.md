# El cupo lo cuidan los límites, no el filtro

**Contexto.** Se había afinado el filtro de entrada del asistente. La revisión de seguridad (`red-team`) encontró tres formas de severidad media de esquivarlo, y dos las había abierto el propio ajuste. La persona responsable planteó que el filtro "es un problema que crece" y propuso reemplazarlo por un modelo local que evaluara si cada pregunta es legítima.

**Propuesta de la IA.** Explicó que un modelo local no entra en el plan gratuito de Render y que la PC de la persona responsable no está conectada a la demo. Comparó dos caminos: (A) un clasificador en Cloudflare, con unas 27 neuronas por consulta frente a unas 10 de hoy (estimación con precios sin verificar); (B) que el cupo lo cuiden los límites por cuenta, por IP y del sitio, que el filtro quede como barrera simple para lo evidente y que los hallazgos se declaren como límites conocidos. Recomendó B.

**Alternativas.** Modelo local (propuesta humana inicial); A; B; seguir afinando el filtro por cada hallazgo.

**Decisión humana.** Cambió su propuesta inicial y eligió B.

**Razón.** "Llama Guard no está pensado para resolver el problema que tenemos, el modelo Gemma respondió bien a inyecciones durante su evaluación y aunque se salte el filtro y logre engañar al modelo, este no tiene ningún poder real de modificar reglas, precios, información, datos, etc. La advertencia en el asistente ya informa al usuario que la info podría ser errónea [...]."

**Límite que queda.** El filtro no detiene todos los intentos de inyección; el control real del consumo son los topes.
