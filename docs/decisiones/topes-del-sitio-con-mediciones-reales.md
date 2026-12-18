# Topes del sitio con las mediciones reales

**Contexto.** Con las mediciones de Gemma 4 en Cloudflare (unas 10 neuronas por consulta: 10,07 en la práctica y 10,25 en el examen, muestra de 24 consultas), el tope de 100 llamadas por día usaba cerca del 10 % del cupo gratuito de 10.000 neuronas por día.

**Propuesta de la IA.** El agente `costeador` propuso 150 llamadas por día, 2.000 por mes y alerta en 1.500 neuronas. Ante el pedido de la persona responsable de subirlos, la conversación principal propuso 500 por día (unas 5.100 neuronas, estimación), 15.000 por mes y alerta en 4.000. Mencionó 700 por día como máximo razonable y lo desaconsejó hasta tener el consumo máximo del panel de Cloudflare.

**Alternativas.** Dejar los topes como estaban; la propuesta del `costeador`; 500, 15.000 y 4.000; hasta 700 por día.

**Decisión humana.** Eligió 500, 15.000 y 4.000, más que la propuesta del `costeador`.

**Razón.** "Creo que podría aumentarse aún más, limitar el uso diario a solo 15 % de total del modelo por día me parece poco, cuando toda la cuota va destinada al sitio."

**Pendiente en su momento.** Confirmar con el panel de Cloudflare el consumo máximo por consulta; no se midió cuántas llamadas fallan.
