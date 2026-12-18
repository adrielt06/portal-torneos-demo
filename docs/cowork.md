# Cómo se trabajó con agentes de IA

Este documento resume cómo se construyó el Portal de Torneos (demo académica) con varios agentes de inteligencia artificial coordinados. Es un resumen para quien mira el repositorio. Las decisiones más importantes están en [`decisiones/`](decisiones/).

## Quién decide

La IA propone, compara y critica. **La persona responsable del proyecto decide.** Ningún agente aprueba su propio trabajo ni marca una decisión como aceptada. En varias decisiones la persona responsable rechazó o modificó lo que recomendaba la IA (por ejemplo, el ajuste de Llama, las citas del asistente y los topes de uso). Cada caso quedó escrito con su razón en `decisiones/`.

## Roles

Una conversación principal (Claude Code, modelo Opus 5.5) coordina: reparte las tareas, corre las pruebas, hace los commits y publica, siempre con permiso. Los demás agentes tienen una tarea y un conjunto de archivos propios, y no ejecutan comandos. Los modelos usados fueron Sonnet 5.5 en casi todos los agentes y Haiku 5.5 en ajustes chicos.

| Agente | Qué hace |
|---|---|
| `especificador` | Escribe los contratos (reglas, casos y criterios de aceptación) y el OpenAPI. Deja las dudas con recomendación. |
| `base-de-datos` | Migraciones, modelos y datos ficticios. |
| `backend` | Lógica del servidor, rutas, límites y logs. |
| `frontend` | Páginas, estilos y JavaScript. |
| `ia` | Cliente del modelo, filtro, validación de citas y laboratorio local. |
| `devops` | Docker y CI. |
| `qa` | Escribe las pruebas a partir del contrato, sin leer antes el código. |
| `red-team` | Revisa los cambios nuevos buscando fallas de seguridad. |
| `verificador`, `web-fetch` | Leen documentación oficial y registran las fuentes. |
| `auditor`, `costeador` | Análisis de impacto y estimación de consumo, en solo lectura. |
| `diagramador` | Diagramas del código real. |
| `cronista`, `redactor` | Registro diario del trabajo y borradores de documentos. |

## Método

1. Primero se aprueba un contrato por escrito y recién después se programa.
2. Trabajan como máximo dos agentes a la vez, en archivos distintos. Cada archivo tiene un dueño.
3. `qa` escribe las pruebas desde el contrato, sin ver la implementación. La conversación principal las corre.
4. Quien construye no aprueba. Si algo falla, lo corrige el agente dueño del archivo, con hasta tres rondas. Después decide la persona responsable.
5. Antes de cada commit se comparan los archivos tocados con los permitidos y se buscan claves y datos privados. La suite completa corre en el CI de GitHub después de cada publicación.
6. Cada día se registraron las decisiones y los errores importantes en el momento en que ocurrieron.

## Reglas que se mantuvieron

- Sin datos reales: todo ejemplo, cuenta y reglamento es ficticio.
- Sin costos: se usaron planes gratuitos y no se cargó ninguna tarjeta.
- Nada se publicó sin permiso. Las claves las cargó la persona responsable; los agentes nunca las vieron.

## El error principal

El diseño original exigía que el apodo de cada jugador fuera único. El contrato de sesión, escrito al empezar, lo declaró "no único" sin explicar por qué ni registrar una decisión. Esa contradicción pasó la revisión de la conversación principal, las pruebas de `qa` y la revisión de `red-team`, porque todos comparaban contra el contrato y no contra el diseño original. Entre el 1 y el 7 de diciembre de 2026, el sitio publicado aceptaba apodos repetidos ("Ana" y "ana" se veían iguales).

Lo detectó el `especificador` al escribir el contrato de amistades, donde el apodo es la forma de encontrar a otra persona. La persona responsable eligió el apodo único, pidió revisar el resto del esquema (el apodo era el único campo de identidad sin unicidad) y comprobó que no había apodos repetidos en la base. Se agregaron un índice único sin distinguir mayúsculas, la validación en el registro y pruebas. Pasaron las pruebas locales y el CI. No se perdieron datos.

## Qué se aprendió

- Un contrato bien escrito no prueba que respete el diseño de origen. La propuesta de la IA tras este error: comparar cada contrato nuevo con las reglas del diseño original antes de aprobarlo, y no solo con el pedido del día. La persona responsable todavía no la decidió.
- Que `qa` no vea el código sirvió: sus pruebas detectaron errores reales de la aplicación. También se vio que los agentes se equivocan al informar, por ejemplo al decir que probaron algo que no habían ejecutado. Por eso la conversación principal volvió a correr las pruebas.
- Registrar cada decisión con su razón, y decir "sin razón registrada" cuando no la hay, evita reconstruir después lo que nadie dijo.
