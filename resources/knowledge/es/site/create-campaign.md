---
id: game-tables.create-campaign
title: Crear una campaña
summary: Rellena el formulario de una campaña nueva campo a campo y prepara lo que viene después, la plantilla y las sesiones.
category: campaigns
audience: site
order: 40
keywords: [crear campaña, nueva campaña, organizar campaña, dirigir campaña, máster, master, DM, GM, director, frecuencia, semanal, quincenal, mensual, notas de horario, plazas, jugadores, sinopsis, formato, ubicación, enlace online, herramientas de seguridad, avisos de contenido, crar campaña, campana, información para los inscritos, qué traer, canal de voz]
related: [game-tables.review-and-publish, game-tables.manage-roster, game-tables.add-session, game-tables.campaigns-overview]
conditions:
  capabilities: [game-tables.can_create_campaigns]
---
Puedes proponer tu propia campaña desde la web. Una vez publicada, gestionas su plantilla de jugadores y le añades sesiones. Esta guía recorre el formulario **Crear campaña** campo a campo.

## Antes de empezar

- Abre el formulario desde **Mis campañas** con **Crear campaña**, o desde **Ajustes de la cuenta** (pestaña **Mesas**, apartado **Campañas**, **Crear nueva campaña**).
- Si la web te pide verificar tu email, hazlo antes: hasta entonces no puedes crear campañas.

El formulario tiene tres pestañas: **Básico**, **Contenido** y **Ubicación**. Si al guardar falta algo, arriba sale "No se ha podido guardar" con la lista de campos que revisar.

## Básico

| Campo | Qué poner |
|---|---|
| **Sistema de juego** | El juego de la campaña. Obligatorio. Al añadir sesiones, se rellena con este. |
| **Título de la campaña** | Entre 5 y 200 caracteres. Obligatorio. |
| **Frecuencia de las sesiones** | **Semanal**, **Quincenal**, **Mensual** o **Irregular**. Obligatorio. |
| **Notas de horario** | Cuándo se juega, por ejemplo "Sábados por la tarde, horario flexible" (hasta 500 caracteres). |
| **Formato** | **Presencial**, **Online** o **Híbrido**. Obligatorio. Al añadir sesiones, se propone el de la campaña. |
| **Mínimo de jugadores** | Los jugadores que necesitas para jugar. Obligatorio. |
| **Máximo de jugadores** | Las plazas de la plantilla. No puede ser menor que el mínimo ni pasar del límite de la web, el mismo que el de las mesas. Obligatorio. |
| **Idioma** | Por defecto, español. |
| **Nivel de experiencia** | **Sin experiencia necesaria**, **Principiante**, **Intermedio** o **Avanzado**. |

## Contenido

- **Sinopsis**: la premisa y el tono de la campaña (hasta 5000 caracteres).
- **Tono de la campaña**: **Serio**, **Ligero**, **Mixto** u **Oscuro**.
- **Géneros**: marca todos los que encajen, como **Fantasía**, **Terror** o **Ciencia ficción**.
- **Creación de personajes**: **Personajes pregenerados**, **Trae tu personaje**, **Creación en mesa** o **Cualquiera**.
- **Herramientas de seguridad**: las que vais a usar.
- **Avisos de contenido**: temas delicados de la lista, agrupados por intensidad.
- **Avisos personalizados**: los que no estén en la lista. Escribe uno y pulsa Enter.

## Ubicación

- **Presencial**: **Ubicación física**, dónde se jugarán las sesiones presenciales.
- **Online**: **Enlace de la sesión online**, la dirección de Discord, Roll20, Foundry VTT o la plataforma que uséis. Tiene que ser un enlace completo, con `https://` (o `http://`) delante.
- **Híbrido**: los dos campos.

El enlace online solo lo ven en la ficha de la campaña la dirección y los jugadores de la plantilla. La ubicación la ve todo el mundo.

## Guardar

Pulsa **Crear campaña** y llegarás a **Mis campañas**. Verás "Campaña creada correctamente" si queda como borrador, o "Campaña creada y publicada: ya es visible." si se publica en ese momento.

Según la configuración de la web y tu rol, la campaña se publica en ese momento o queda como borrador para que la envíes a revisión. La guía "Revisión y publicación de lo que creas" lo explica. Mientras sea borrador, puedes cambiarla con **Editar** y **Guardar cambios**.

Toda campaña nueva empieza en estado **Reclutando**, aceptando jugadores nuevos de cualquier cuenta. El estado lo cambia después la organización.

## Siguientes pasos

Cuando la campaña está aprobada, en **Mis campañas** tienes dos botones:

1. **Plantilla**: decide si aceptas jugadores nuevos y quién puede solicitar, responde a las solicitudes e invita a gente por email. Lo explica la guía "Gestionar la plantilla de tu campaña".
2. **Añadir sesión**: crea cada sesión. Al publicarse, la plantilla queda inscrita en ella. Lo explica la guía "Añadir una sesión a tu campaña".

Tú diriges la campaña. Si la organización le asigna más directores con cuenta, también podrán gestionarla.

## Información para los inscritos

En **Mis campañas** y en la página de la campaña tienes **Información para los inscritos**: un texto con enlaces, de hasta 1.000 caracteres, con lo que deben saber quienes juegan, como qué traer o el enlace al canal de voz.

- Lo ven solo la plantilla y la dirección de la campaña: en la página de la campaña, en la de cada sesión y en los correos de las sesiones (nueva sesión, inscripción, confirmación, plaza disponible y recordatorio).
- Lo puedes cambiar siempre, también con la campaña en revisión o publicada, y no vuelve a revisión. Los correos llevan el texto que haya cuando salen.
- Las sesiones no tienen texto propio: usan el de la campaña.

## Si algo no sale bien

- **"El título debe tener al menos 5 caracteres"**: alarga el título.
- **"El campo frecuencia de las sesiones es obligatorio."** o **"El campo sistema de juego es obligatorio."**: elige una opción.
- **"El máximo de jugadores debe ser mayor o igual al mínimo"**: sube el máximo o baja el mínimo.
- **"El campo máximo de jugadores no puede ser mayor que …"**: la web tiene un límite de plazas.
- **"El campo enlace de la sesión online debe ser una URL válida."**: copia el enlace completo.
- **"No puedes crear campañas"**: la configuración de la web no te deja crear campañas ahora. Si sale una fecha, podrás a partir de ese día.
- **"Esta campaña no se puede editar en este momento"**: ya la has enviado a revisión o está publicada.

[[action:campaigns.frontend-create|Crear una campaña]]
