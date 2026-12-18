# IA de la demo y laboratorio local

**Contexto.** Había que elegir una IA sin costo que funcionara durante la corrección y que permitiera estudiar un modelo local.

**Propuesta de la IA.** Cambió durante la conversación:

1. La API de Claude, como en el diseño original.
2. Tras el pedido de la persona responsable de usar un modelo local entrenado: un modelo en su PC conectado al sitio con un túnel. Requería dejar la PC encendida.
3. Gemma 4 en Cloudflare para la demo, y Llama 3.2 3B (base y ajustado) solo para pruebas en la PC.

**Alternativas descartadas.** Mistral 7B con ajuste en Cloudflare y un modelo propio en Hugging Face ZeroGPU.

**Decisión humana.** Pidió buscar alternativas a dejar la PC encendida y pidió que se explicara mejor la tercera opción. Con la explicación, la aceptó.

**Razón.** "Gemma me permite un modelo gratis en la nube, con disponibilidad 24/7, evitando la incomodidad de mantener mi PC encendida. Mi PC queda como laboratorio para experimentar las capacidades de un modelo local."

**Qué quedó.** La demo usa Gemma 4 en Cloudflare. Llama se usa solo en la PC y nunca reemplaza a Gemma en la demo.
