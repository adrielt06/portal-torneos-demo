# El asistente no responde sobre torneos cancelados

**Contexto.** El asistente respondía preguntas sobre un torneo cancelado que había estado publicado, y el contrato no lo aclaraba. La duda surgió cuando `backend` aplicaba un cambio anterior.

**Propuesta de la IA.** La conversación principal recomendó dejar que respondiera y anotarlo en el contrato: la ficha ya es pública y no hay riesgo de seguridad.

**Alternativa.** Rechazar las preguntas sobre torneos cancelados, con otra ronda de `backend` y `qa`.

**Decisión humana.** Rechazó la propuesta de la IA y eligió la alternativa.

**Razón.** "A fin de evitar gasto innecesario de cuota."

**Resultado.** Se actualizó el contrato (`especificador`), el validador del pedido (`backend`), la ficha del torneo cancelado, que muestra un aviso en lugar de la caja del asistente (`frontend`), y se escribieron pruebas nuevas (`qa`, con una segunda ronda por un armado incorrecto).
