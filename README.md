# Portal de Torneos — demo académica

Sitio web de torneos de videojuegos con un asistente de IA que responde preguntas sobre reglamentos.

> **Estado:** preparación. **La aplicación todavía no está desarrollada ni publicada.** Este README describe lo planificado y se actualiza con cada avance.

Es una demo académica. Los torneos, los reglamentos y las personas son **ficticios**. No representa a ninguna organización real y está pensada para mayores de 18 años.

## Qué va a hacer

- Permitir el registro y el inicio de sesión.
- Mostrar reglamentos ficticios.
- Responder preguntas con IA y mostrar el artículo citado tal como figura en el reglamento. Las respuestas que no pasen las validaciones no se muestran.
- Seguir funcionando aunque la IA no esté disponible. Las respuestas guardadas van a estar identificadas.

## Tecnología prevista

| Parte | Tecnología |
|---|---|
| Aplicación | PHP 8.5, Laravel 13 y Blade |
| Base de datos | PostgreSQL 18 en Neon |
| IA de la demo | Gemma 4 26B en Cloudflare Workers AI |
| Publicación | Docker en Render |
| Pruebas automáticas | GitHub Actions |

El proyecto también incluye un laboratorio con Llama 3.2 3B en una PC. **No forma parte de la demo.**

El objetivo es usar solo planes gratuitos, que tienen límites de uso. Falta comprobar que la configuración prevista funcione en ellos.

## Cómo ejecutarlo y probarlo

Todavía no hay una aplicación para ejecutar. Las instrucciones se van a agregar cuando estén comprobadas.

## Cómo se desarrolla

El proyecto se desarrolla con agentes de IA especializados. Una persona define el alcance, toma las decisiones y autoriza cada publicación. Las reglas técnicas están en [CLAUDE.md](CLAUDE.md).

## Seguridad

Este repositorio no debe incluir claves, contraseñas ni datos reales. El archivo [.env.example](.env.example) solo contiene nombres de variables, sin valores.
