# Apodo único para las solicitudes de amistad

**Contexto.** Para enviar una solicitud de amistad hay que identificar a la persona. El contrato de sesión decía que el apodo no era único, y el diseño original exigía que lo fuera. Fue el error principal del proyecto (ver [`../cowork.md`](../cowork.md)).

**Propuesta de la IA.** El `especificador` señaló la contradicción y recomendó un código de amigo de 8 caracteres, generado al primer uso, para no tocar el registro.

**Alternativas.** Código de amigo (recomendado); correo (permite averiguar qué cuentas existen); apodo único (exige cambiar el registro y las cuentas existentes).

**Decisión humana.** Modificó la propuesta: eligió el apodo único y pidió revisar el esquema de la base por otros campos que debieran ser únicos. Más tarde pidió que el código de amigo volviera como alternativa para encontrar a quien tiene un apodo difícil de escribir.

**Razón.** "El nickname suele ser algo personal y único en cada jugador. Hacerlo único facilita mucho para los usuarios encontrarse entre sí para vincularse."

**Resultado.** Índice único sin distinguir mayúsculas, validación en el registro y pruebas nuevas. La persona responsable comprobó que no había apodos repetidos en la base. El `auditor` confirmó que el apodo era el único campo de identidad sin unicidad.
