---
id: game-tables.panel.campaign-roster
title: Plantilla, solicitudes e invitaciones de una campaña
summary: Gestiona los jugadores fijos de una campaña desde el panel, responde a las solicitudes, invita por email y entiende qué pasa en sus sesiones.
category: activities
audience: panel
order: 70
keywords: [plantilla, jugadores fijos, grupo, roster, solicitudes, solicitud, pedir entrar, aceptar, rechazar, invitar, invitación, invitaciones, reenviar invitación, cancelar invitación, quitar jugador, echar de la campaña, sacar de la plantilla, campaña, campana, correos de campaña]
related: [game-tables.panel.create-campaign, game-tables.panel.campaign-sessions, game-tables.panel.settings, game-tables.panel.participants]
conditions:
  permissions:
    all: ['gametables:campaigns.update']
---
La plantilla son los jugadores fijos de una campaña. Quien está en ella queda inscrito solo en cada sesión que se publica. Desde el panel la gestionas en tres pestañas de la ficha de la campaña. La dirección de la campaña tiene las mismas herramientas en la web.

## Abrir la plantilla

1. En el menú lateral, abre **Actividades** → **Mesas** y elige **Campañas**, que sale debajo de **Mesas**.
2. Entra en la campaña.
3. Baja hasta las pestañas **Plantilla**, **Solicitudes** e **Invitaciones**.

Los cambios en la plantilla solo se pueden hacer con la campaña publicada (o aprobada, si llegó de la web) y mientras no esté **Completada** ni **Cancelada**. Las plazas las marca el **Máximo de jugadores** de la campaña.

## Plantilla

Muestra el **Nombre**, el **Email** y **En la plantilla desde** de cada jugador.

Para quitar a alguien:

1. Pulsa **Quitar** en su fila.
2. Lee el aviso: "Perderá sus plazas en las próximas sesiones y recibirá un correo."
3. Confirma.

En el panel no hay un botón para añadir directamente: la gente entra aceptando su solicitud o su invitación.

## Solicitudes

Aquí llegan las peticiones de quienes pulsan **Solicitar unirse** en la web. La lista enseña al principio las pendientes. Cambia el filtro **Estado** para ver las **Aceptada**, **Rechazada** o **Retirada**.

- **Aceptar**, en el menú **⋯** de la solicitud: confirma y la persona entra en la plantilla, si queda sitio y la campaña sigue aceptando jugadores nuevos. En una campaña solo para el rol {{association_role}}, la persona tiene que seguir teniéndolo. Si no se cumple, la solicitud sigue pendiente.
- **Rechazar**, en el mismo menú: puedes escribir un **Motivo (opcional)**, que se le envía por correo.

Solo pueden pedir entrar quienes cumplen **Quién puede solicitar**, y solo mientras la campaña acepta jugadores nuevos y le quedan plazas. Las invitaciones siguen las mismas reglas.

## Invitaciones

Para invitar a alguien, con cuenta o sin ella:

1. Pulsa **Invitar jugador**.
2. Escribe su **Email**.
3. Marca "Confirmo que esta persona me ha dado permiso para usar su email para invitarla a la campaña.".
4. Pulsa el botón para enviarla.

La persona recibe el correo **(quien invita) te invita a la campaña "(campaña)"**. Sale el nombre público de quien invita, o **La dirección de la campaña** si no tiene o lo oculta como director. Si no tiene cuenta, puede crearla desde el enlace. La invitación caduca a los 14 días. La lista muestra **Email**, **Invitada por**, **Envíos** y **Caduca**.

- **Reenviar**, en el menú **⋯** de la invitación: manda el correo otra vez. Han de pasar 24 horas desde el último envío, y a un mismo email no se le pueden mandar más de tres en 30 días por campaña. Si la persona la rechazó, no se le puede volver a invitar durante 30 días.
- **Cancelar**, en el mismo menú: la invitación deja de valer.

Mientras la campaña no acepta jugadores nuevos, **Invitar jugador** y **Reenviar** aparecen desactivados y la pestaña explica por qué. Las invitaciones pendientes no se pueden aceptar hasta que vuelva a aceptarlos. Si la campaña es solo para el rol {{association_role}}, no se puede invitar a una cuenta que no lo tenga, y quien no tiene cuenta tendrá que tenerlo al aceptar.

Una invitación no reserva plaza. Si hay más invitaciones pendientes que plazas libres, la pestaña lo avisa: entrará quien acepte primero.

## Qué pasa en las sesiones

- Quien entra en la plantilla queda inscrito en las sesiones publicadas cuyas inscripciones siguen abiertas: confirmado si hay plaza, o en la lista de espera, con prioridad, si no. Su correo de bienvenida le dice en qué sesiones está.
- Quien sale o es quitado pierde su plaza en las sesiones que aún no han empezado. Las sesiones ya jugadas no cambian.
- Si una sesión estaba llena, la plaza que se libera pasa al primero de la lista de espera.

La guía de sesiones de campaña explica la inscripción automática en detalle.

## Cuando un jugador se da de baja de la web

Al darse de baja su cuenta, o al desactivarla desde el panel, la persona sale de la plantilla de las campañas que no están **Completada** ni **Cancelada**, y pierde sus plazas en las sesiones que aún no han empezado. Las sesiones jugadas no cambian. Sus solicitudes pendientes pasan a **Retirada**. La dirección recibe el aviso de salida de la plantilla, y la persona no recibe nada. Si recupera la cuenta, tiene que volver a entrar.

Quien dirige una campaña sigue en ella aunque su cuenta ya no esté activa. Quien puede revisar campañas recibe un aviso para decidir si la dirige otra persona o si se cancela.

## Correos

Cada correo se puede apagar en **Sistema** → **Configuración** → **Mesas**, sección **Notificaciones de campañas**, salvo la invitación, que no tiene interruptor. Encendidos, cada persona con cuenta puede quitar en **Ajustes de la cuenta** los optativos: la invitación y la sesión programada ("Novedades de mis campañas") y los avisos a la dirección ("Avisos como director de juego"). Los que responden a su solicitud o la meten o la sacan de la plantilla le llegan siempre.

| Ajuste | Quién lo recibe y cuándo |
|---|---|
| **Sesión programada (a la plantilla)** | Cada jugador inscrito en una sesión nueva |
| **Solicitud recibida (a la dirección)** | La dirección, cuando alguien pide entrar |
| **Solicitud aceptada** | Quien pidió entrar, al aceptarle |
| **Solicitud rechazada** | Quien pidió entrar, al rechazarle |
| **Añadido a la plantilla** | Quien acepta una invitación, con las sesiones en las que queda inscrito |
| **Invitación aceptada (a la dirección)** | La dirección, cuando alguien acepta su invitación |
| **Quitado de la plantilla** | Quien es quitado |
| **Salida de la plantilla (a la dirección)** | La dirección, cuando alguien sale por su cuenta o se da de baja de la web |

## Si algo no sale bien

- **"Esta campaña no está publicada."**: publícala antes de cambiar la plantilla.
- **"La campaña ha terminado: su plantilla ya no cambia."**: la campaña está **Completada** o **Cancelada**.
- **"La plantilla está completa."**: sube el **Máximo de jugadores** de la campaña o quita a alguien.
- **"Quien dirige la campaña no puede entrar en la plantilla como jugador."**: esa cuenta es de un director.
- **"Esa cuenta ya forma parte de la plantilla."**: ya está dentro.
- **"La campaña no acepta jugadores nuevos: no se pueden enviar invitaciones mientras siga así."**: activa **Acepta nuevos jugadores** en la campaña para invitar.
- **"Esta campaña solo admite el rol {{association_role}} y esa cuenta no lo tiene."**: la campaña es solo para el rol {{association_role}} y esa cuenta no lo tiene.
- **"Han de pasar 24 horas desde el último envío para volver a enviarla."**: espera y reenvíala después.
- **"Ya no se pueden enviar más invitaciones a este email en esta campaña por ahora."**: se alcanzó el límite de envíos o la persona la rechazó hace poco.
- **"Esta solicitud ya no está pendiente."**: alguien la ha resuelto o la persona la retiró.
- **"Esta campaña no acepta jugadores nuevos ahora mismo, así que no se puede aceptar la solicitud. Seguirá pendiente hasta que vuelva a aceptarlos."**: activa **Acepta nuevos jugadores** en la campaña (o sácala de **En pausa**) y vuelve a aceptarla.
- **"Esta campaña solo admite el rol {{association_role}} y esa cuenta no lo tiene, así que no se puede aceptar la solicitud. Seguirá pendiente."**: la persona ha dejado de tener el rol {{association_role}} desde que lo pidió.

[[action:filament.admin.resources.campaigns.index|Ver las campañas|if=gametables:campaigns.view_any]]
