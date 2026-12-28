# Mesas de rol

Módulo de GuildForge para gestionar mesas de rol y campañas: inscripciones de usuarios e invitados, lista de espera, avisos de contenido, herramientas de seguridad, correos, creación de mesas y campañas desde la web con moderación y gestión desde el panel.

## Características

- **Mesas**: sesiones de juego de tipo one-shot, aventura, sesión de campaña, demo o tutorial; presenciales, online o híbridas.
- **Campañas**: agrupan sesiones, con estado (reclutando, activa, en pausa, completada, cancelada) y frecuencia.
- **Directores de juego**: director principal y co-directores, propios de la mesa o heredados de la campaña.
- **Plantilla de la campaña**: los jugadores fijos de una campaña. Se inscriben solos en cada sesión que se publica, solicitan entrar desde la web o aceptan una invitación por email de la dirección. Ver [Plantillas de campaña](#plantillas-de-campaña) e [Invitaciones](#invitaciones).
- **Inscripciones**: como jugador o espectador, con confirmación automática o manual por mesa. Los directores pueden gestionarlas desde la web si la mesa lo permite. Ver [Gestión de inscripciones por los directores](#gestión-de-inscripciones-por-los-directores).
- **Invitados**: quien no tiene cuenta se inscribe con nombre y email en las mesas abiertas a todos, y cancela con un enlace con token.
- **Lista de espera** (ajuste, desactivada por defecto): con las plazas de jugador completas o la mesa marcada como completa, los jugadores se apuntan a la lista y cada plaza liberada pasa al primero mientras las inscripciones sigan abiertas (en una mesa marcada como completa, solo a mano). Ver [Lista de espera](#lista-de-espera).
- **Tipos de inscripción**: abierta a todos, solo socios (con acceso anticipado opcional) o solo por invitación.
- **Avisos de contenido** con severidad (leve, moderada, severa) y **herramientas de seguridad** (Carta X, Líneas y velos, Puerta abierta, Estrellas y deseos, Flor de apoyo, Script change, Rosas y espinas, otras).
- **Catálogo**: sistemas de juego y editoriales.
- **Creación desde la web**: los usuarios crean mesas y campañas y las envían a revisión; quien puede moderarlas recibe un correo y las aprueba o rechaza desde el panel.
- **Integración con eventos**: configuración de mesas por evento, enlace a las mesas del evento y botón para crear una mesa desde su página.
- **Calendario**: vista `/mesas/calendario` y mesas en el calendario del core (y en el calendario personal de quien participa confirmado o dirige la mesa, también las sesiones de campaña de la plantilla; core ≥ 3.38), cuya ficha muestra imagen, sinopsis, lugar, sistema, director, plazas y modalidad.
- **Encuestas**: las mesas sueltas, las sesiones de campaña y las campañas son sujetos encuestables del core; con un módulo de encuestas instalado, su director prepara la encuesta, sale al terminar y la ficha lleva a ella (ver [Encuestas](#encuestas)).
- **Buscador del sitio**: las mesas y campañas del listado público aparecen en `/buscar` y en las sugerencias de la cabecera (tipos `gametables.tables` y `gametables.campaigns`). Las mesas pasadas siguen saliendo, marcadas como «Jugada»; las campañas completadas, como «Terminada». Nunca se indexan borradores, mesas o campañas sin publicar o canceladas, ni las notas internas o de moderación. Guardar o borrar una mesa o campaña actualiza su resultado, y renombrar un sistema de juego actualiza sus mesas y campañas.
- **Actividad**: las mesas y sesiones de campaña completadas y las campañas completadas se ofrecen por el contrato de actividad del core (tipos `game-tables.session` y `game-tables.campaign`): quién jugó, quién dirigió (solo con nombre público) y quién las creó, con su sistema de juego. Otros módulos (por ejemplo, el de logros) cuentan partidas sin depender de este (ver [Actividad](#actividad)).
- **Publicaciones**: las mesas sueltas y las campañas publicadas se ofrecen por el contrato de publicaciones del core (tipos `game-table` y `campaign`), con su sistema de juego, si están llenas y si admiten inscripciones; otros módulos (por ejemplo, el del foro) las anuncian fuera de la web y se enteran de cada cambio. Sin ninguno instalado, nada cambia.
- **Registros enlazables** (core ≥ 3.92): las mesas y las campañas se ofrecen por el contrato de registros enlazables del core (tipos `game-table` y `campaign`), así que otros módulos enlazan sus datos a ellas sin depender de este. Por ejemplo, el de reservas del local enlaza una reserva a una mesa. Cada persona encuentra lo que ve en las páginas, y quien ve borradores en el panel, también esos. Además, cada persona recibe lo que organiza (lo que creó o dirige): solo mesas publicadas que no han terminado, primero las que se están jugando, y campañas publicadas en curso; nunca borradores ni enlaces al panel para quien no entra en él.
- **Plantilla y dirección de las campañas**: la fuente de campañas ofrece también quién juega (la plantilla) y quién dirige (el máster principal y los co-másteres con cuenta), y anuncia cada alta, salida o cambio de dirección de una campaña publicada (`PublicationRosterChanged`, core#467). Así otros módulos (el foro) dan a cada campaña un espacio privado sin importar clases de este módulo.
- **Foro**: las fichas de mesa suelta y de campaña ponen la ranura `subject-discussion` del core (con `subjectType` `game-table` o `campaign` y `subjectId`), donde un módulo de foro dibuja la conversación; sin módulo del foro, la ficha sale sin el bloque. Las sesiones de una campaña no tienen conversación propia.
- **Ajustes de la cuenta**: pestañas con las mesas en las que participa el usuario, las que ha creado y sus campañas.
- **Perfil público** (`/miembros/<dirección>`, core ≥ 3.79): sección **Mesas** (columna principal: las cinco próximas mesas que dirige y las cinco en las que juega con plaza confirmada), sección **Últimas partidas** (columna principal: las cinco últimas mesas ya empezadas en las que jugó con plaza confirmada, de la más reciente a la más antigua), sección **Campañas** (columna lateral: sus campañas en curso, que dirige o en las que juega) y los contadores **Mesas dirigidas**, **Partidas jugadas** (mesas y sesiones de campaña ya empezadas en las que tuvo plaza confirmada de jugador) y **Campañas** (las que dirige y las de cuya plantilla forma parte). Los contadores son totales que no nombran ninguna mesa ni campaña, así que salen igual para cualquiera que vea el perfil. En las secciones solo sale lo que quien mira ya ve en las páginas de mesas y campañas: mesas y campañas del listado público (nunca borradores, pendientes de revisión, sin publicar ni canceladas) y, como director, solo con su nombre público. Dónde juega (en **Mesas**, **Últimas partidas** y **Campañas**) solo lo ve la propia persona y quien ya ve a los jugadores en la web: la dirección de una mesa que delega sus inscripciones (**Gestionar inscritos**) y la de una campaña con esa persona en su plantilla, si puede abrir esas páginas (con el email verificado cuando el sitio lo pide); los permisos del panel no lo amplían. En su propio perfil, la persona ve además cuántas de sus próximas mesas no salen porque su nombre de director no es público. Sin nada que mostrar, la sección o el contador no salen.
- **Correos** de inscripción, confirmación, rechazo, lista de espera, cancelación y moderación.
- **Zonas horarias**: las fechas se guardan en la zona de almacenamiento del sitio (UTC cuando el sitio lo usa) y todo lo que ve o escribe una persona (correos, panel, web, horas de los turnos de un evento) está en la zona de visualización del sitio (por defecto Europe/Madrid); los días (calendario del mes, acceso anticipado, plazos de invitación) son días de ese calendario.

## Requisitos

- GuildForge core `^3.128.0` (textos de los módulos en la política de privacidad; antes, asistencia de un evento que no cambia al borrar los datos de sus invitados, ver [Participantes de un evento](#participantes-de-un-evento); antes, asistencia de un evento con los invitados a los que no se puede escribir; antes, avisos que declaran a quién nombran, ver [Avisos en la web](#avisos-en-la-web); antes, contrato de datos personales y plazos de conservación, ver [Datos personales](#datos-personales); antes, lo que escriben las personas, como el título o la ubicación de la mesa, sale como texto en los correos, ver [Correos](#correos); antes, contenido de los correos editable desde el panel e «Información para los inscritos» de cada mesa y campaña, ver [Contenido de los correos](#contenido-de-los-correos); antes, analítica de uso: eventos y filtros de las listas, ver [Analítica de uso](#analítica-de-uso); antes, mensajería privada: la dirección y quien pide unirse a una campaña se escriben mientras la solicitud está pendiente, ver [Mensajes de una solicitud](#mensajes-de-una-solicitud); antes, botones de la ficha de evento con las clases de botón del core; antes, los bots no cuentan en la plantilla de las campañas ni en la actividad del perfil; antes, registros enlazables, con lo que organiza cada persona; antes, miniaturas de la biblioteca de medios solo donde la fuente las declara, ver [Biblioteca de medios](#biblioteca-de-medios); antes, contrato de actividad: partidas y campañas completadas para otros módulos, ver [Actividad](#actividad); antes, cerrar sesión desde la invitación a una campaña da de baja el navegador de las notificaciones push; antes, secciones y contadores del perfil público; antes, avisos en la campana de la web que se olvidan al anonimizar a quien nombran, ver [Avisos en la web](#avisos-en-la-web); antes, ranura `subject-discussion` de las fichas, donde un módulo de foro dibuja la conversación; antes, plantilla y dirección de las campañas para otros módulos; antes, actividad del foro en las fichas; antes, contrato de publicaciones: mesas sueltas y campañas para los módulos que las anuncian fuera de la web; antes, categorías de correo: cada persona elige en Ajustes de la cuenta qué correos optativos recibe, ver [Categorías de correo](#categorías-de-correo); antes, fuentes del buscador del sitio y contrato de encuestas: sujetos encuestables, enlaces desde la ficha, aviso de cancelación y campo «Encuesta al terminar»; almacenamiento de fechas en UTC y zona horaria de visualización, pestañas de Ajustes de la cuenta que se ocultan, avisos legales editables de los correos y si la cuenta debe verificar su email; ver [Verificación de email](#verificación-de-email))
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

## Instalación

1. Descarga `game-tables-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-game-tables` en GitHub.
2. En el panel, activa el modo mantenimiento (**Configuración del sitio** → pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar**, sube el ZIP y confirma con **Instalar / actualizar**.
4. Pulsa **Habilitar** en el módulo: la primera vez ejecuta sus migraciones y seeders (editoriales, sistemas de juego y avisos de contenido).
5. Desactiva el modo mantenimiento.

Las versiones nuevas se aplican desde **Actualizaciones de módulos** (también con el modo mantenimiento activo) o con `php artisan module:update game-tables`.

La migración `2026_10_19_000002` crea un índice único (un invitado activo por email y mesa) y falla si ya hay inscripciones de invitado activas con el mismo email en la misma mesa: compruébalas y corrígelas antes de actualizar.

### En desarrollo

Con el repositorio clonado en `src/modules/game-tables`:

```bash
php artisan module:discover
php artisan module:enable game-tables
```

Los componentes Vue se compilan con las herramientas del core, desde `src/`:

```bash
docker exec guildforge_node npm run build:module -- game-tables
```

En las releases los assets los compila el CI y van dentro del ZIP.

## Configuración

Se configura en el panel: **Sistema** → **Configuración** → **Mesas** (permiso `gametables.settings`, que los administradores tienen siempre; el botón **Configuración** de **Módulos** lleva a esta misma página, pero solo lo ve quien además puede entrar en **Módulos**). Los valores iniciales son los que trae el módulo en `config/settings.php`; lo que se guarda en el panel prevalece sobre ellos clave a clave.

| Sección | Qué controla |
|---------|--------------|
| **Inscripciones** | **Lista de espera**: si las mesas con las plazas de jugador completas, o marcadas como completas, ofrecen la lista de espera (desactivada: la mesa completa rechaza a los jugadores). Ver [Lista de espera](#lista-de-espera) |
| **Inscripciones de invitados** | **Plaza mientras no confirma** (`guest_confirmation.mode`: `hold` reserva la plaza con plazo, `wait` no ocupa plaza hasta confirmar; por defecto `hold`), **Plazo de confirmación** en horas (`guest_confirmation.hold_hours`, 2), **Máximo de plazas sin confirmar por mesa** (`guest_confirmation.max_unconfirmed_held`, 2), **Email con cuenta registrada** (`guest_accounts.mode`: `require_login` o `allow_guest`; por defecto `require_login`), inscripciones de invitado por minuto y por hora y conexión (`guest_rate_limit.per_minute` 5, `guest_rate_limit.per_hour` 20) y la ventana de «Posible duplicado» en horas (`duplicate_signal.window_hours`, 24). Ver [Inscripciones de invitados](#inscripciones-de-invitados) |
| **Automatización** | **Actualizar el estado de las mesas automáticamente** (clave `automation.auto_status_enabled`, activado por defecto): cada cinco minutos las mesas programadas o completas pasan a «En progreso» a su hora de inicio y las mesas en progreso pasan a «Completada» al terminar. Ver [Cambio de estado automático](#cambio-de-estado-automático) |
| **Acceso anticipado para socios** | **Acceso anticipado para socios** (clave `membership_integration.enabled`): si quienes tienen el rol de socio del core pueden inscribirse antes de la apertura según los días de acceso anticipado de cada mesa (desactivado, se inscriben con la apertura general); no depende del módulo de gestión de socios. **Días de acceso anticipado**: con cuántos empieza cada mesa nueva del panel |
| **Valores por defecto** | Duración y número de jugadores y espectadores con los que empiezan los formularios de mesa del panel y de la web; confirmación automática y tipo de inscripción de las mesas nuevas del panel y de las creadas desde la web. Al guardar, cada valor por defecto se comprueba contra los **Límites** del mismo envío (no contra los guardados antes) y el mínimo de jugadores no puede superar el máximo; si no, el campo muestra el error y no se guarda nada. Los topes fijos siguen por encima: 20 jugadores, 50 espectadores, 720 minutos y 30 días de acceso anticipado |
| **Notificaciones** | Correos de inscripción y de cancelación a los directores y al email de la mesa, y correos de promoción desde la lista de espera (al participante y a los directores) |
| **Notificaciones de campañas** | Ocho interruptores, todos activados por defecto (`campaign_notifications.*`): `session_scheduled`, `join_request_received`, `join_request_accepted`, `join_request_rejected`, `roster_added`, `invitation_accepted`, `roster_removed` y `player_left`. El correo de invitación no tiene interruptor: es la invitación misma. Ver [Correos de las plantillas](#correos-de-las-plantillas) |
| **Límites** | Máximo de jugadores, de espectadores y de duración en los formularios de mesa del panel y de la web (también al validar el envío) |
| **Creación desde web** | Activar la creación desde la web, qué se puede crear (mesas, campañas o ambas), quién puede crear (cualquier persona, usuarios registrados, roles concretos separados por comas o un permiso) y el modo de publicación (`auto`, `approval`, `role_based`) |

Quién crea mesas en el panel lo decide el permiso `gametables.create` (ver [Permisos](#permisos)); quién las crea desde la web, **Creación desde web**.

### Categorías de correo

Cada persona elige en la pestaña **Avisos** de **Ajustes de la cuenta** qué correos optativos del módulo recibe (core ≥ 3.47), y por separado si los ve en la campana de la web (ver [Avisos en la web](#avisos-en-la-web)). Los interruptores de **Notificaciones** y **Notificaciones de campañas** y el **Notificar por email** de cada director siguen mandando: una preferencia personal solo sirve para recibir menos. Todas van en la sección «Mesas de rol» (`GameTablesMailCategories`; las claves no cambian nunca):

| Clave | Categoría | Tipo | Correos | La ve |
|-------|-----------|------|---------|-------|
| `game-tables.sign-ups` | Mis inscripciones | Obligatoria | Inscripción, baja, confirmación, rechazo, plaza desde la lista de espera, mesa cancelada, cancelación por la organización, ausencia en una sesión, respuesta y mensajes de la dirección a una solicitud de campaña, entrada y salida de la plantilla | Todo el mundo |
| `game-tables.reminders` | Recordatorios de partidas | Optativa | Recordatorio antes de la mesa | Todo el mundo |
| `game-tables.campaign-news` | Novedades de mis campañas | Optativa | Invitación a una campaña (a una cuenta), sesión programada | Todo el mundo |
| `game-tables.direction` | Avisos como director de juego | Optativa | Inscripción, cancelación y promoción en mis mesas; solicitud recibida, mensajes sobre una solicitud, invitación aceptada y jugador que se va en mis campañas | Quien es director con cuenta de alguna mesa o campaña, o creó una campaña en la web |
| `game-tables.proposals` | Revisión de mis propuestas | Obligatoria | Mesa o campaña aprobada o rechazada | Quien puede proponer en la web o ya propuso algo |
| `game-tables.moderation` | Mesas y campañas por revisar | Optativa | Nueva mesa o campaña pendiente de moderación, y mesa o campaña que pierde a alguien que la dirige | Quien puede moderar (acceso al panel y `gametables.update` o `campaigns.update`) |

A una cuenta se le escribe siempre como cuenta (`$user->notify()` o `MailRecipientNotifier`), para que el core aplique sus preferencias y añada el pie con la baja; `NotificationRecipientResolverInterface` devuelve `MailRecipientDTO` con el `userId` de la cuenta. Solo van a una dirección los invitados, los directores externos y el email de la mesa. Los correos solo de invitados (`Guest*`) no tienen categoría.

### Avisos en la web

Las seis categorías declaran `site: true` (core ≥ 3.58): cada notificación que va a una cuenta sale también en la campana de la cabecera (`HasSiteNotification`, canal `site`); las obligatorias se ven siempre, con el candado de Ajustes de la cuenta. La campana guarda avisos solo para cuentas, así que los invitados, los directores externos y el email de la mesa siguen recibiendo solo el correo, y las cuatro `Guest*` no pasan por ella.

- **Destino**: una ruta del sitio, nunca una dirección absoluta ni un token. La deciden en `toSiteNotification()`, al entregar el aviso y no al ponerlo en cola, las reglas de la página a la que lleva (`SiteNoticeTargets`): la ficha de la mesa o la campaña mientras está publicada; **Gestionar inscritos** para un director de una mesa que delega sus inscripciones cuando hay que aprobar a alguien; la plantilla para quien dirige la campaña; la pestaña de invitaciones de Ajustes de la cuenta (`/perfil?tab=gametables-invitations`) mientras la invitación sigue pendiente para el email de la cuenta, no el enlace del correo; la edición de la propuesta rechazada para su autor; y su revisión en el panel para quien modera mientras sigue pendiente. Sin destino (ya no puede verlo o ya no lo dirige) no se guarda nada.
- **Grupos**: los avisos a la dirección se juntan por mesa o campaña (`game-tables.table:<id>`, `game-tables.campaign:<id>`) con un título neutro, «Ana y 3 más: novedades en «La tumba»»; los de moderación, en una sola fila pendiente de revisar (`game-tables.moderation`), y los de quien dirigía y ya no tiene cuenta activa, en otra (`game-tables.director-gone`).
- **Personas**: todo aviso que nombra a alguien lleva su cuenta en `actorId` (la del participante, el jugador, quien invita o quien propuso), así que el core lo borra al anonimizarla y nadie recibe aviso de lo que hizo él mismo (un moderador no se entera de su propia propuesta). Los tres avisos a la dirección sobre una inscripción declaran además `game-tables.participant:<id>` en `namedPeople`, tenga cuenta o no. `NamedParticipants` los olvida en la misma transacción que borra los datos, la inscripción o la mesa, y al entregarlos vuelve a leer la inscripción: si ya no es de nadie, no se guarda nada.
- **Asunto**: cada notificación implementa `HasMailSubject` sobre su mesa o su campaña (`GameTablesMailSubjects`, tipos `game-tables.table` y `game-tables.campaign`); la sesión nueva de una campaña es sobre la campaña, así que silenciarla calla sus sesiones nuevas. Al borrar una mesa o campaña (web, panel, repositorios o la cuenta que la creó borrada del todo) se llama a `forgetSubject()` tras el commit (`ForgetsDeletedSubjects`): se van sus silencios y sus avisos. Borrar solo una sesión no olvida el aviso de su sesión nueva, que es sobre la campaña.
- **Título de lo silenciado** (core#1229): `GameTableMailSubjectTitleSource` y `CampaignMailSubjectTitleSource` dicen el título que tiene ahora. El de lo publicado lo lee cualquiera. El de lo que no está publicado, solo quien lo creó o lo dirige y quien ve la lista o modera en el panel.
- **Textos**: `lang/*/notices.php`, escritos al entregar el aviso.

### Configuración por evento

El formulario de eventos tiene la pestaña **Configuración de mesas**:

- **Habilitar mesas para este evento**: sin esto no se pueden crear mesas desde la web para el evento.
- **Programación**: horario libre o por turnos (nombre, hora de inicio y fin, máximo de mesas por turno). En un evento de varios días cada turno tiene además su día (el primero por defecto); en uno de un solo día, los turnos van en ese día. Un turno cuya hora de fin no es posterior a la de inicio acaba al día siguiente.
- **Ubicación**: elección libre, ubicación fija o la del evento.
- **Apertura de la creación** de mesas.
- **Elegibilidad propia** del evento (nivel de acceso, roles o permiso), en lugar de la global.
- **Acceso anticipado** por roles o permiso, con los días de antelación.

Una mesa creada desde la web en el evento cierra sus inscripciones al empezar el evento si se juega su primer día, y a su propia hora de inicio si se juega un día posterior; nunca después de empezar la mesa. Los días son los del calendario del sitio.

## Estados

### Mesa

| Estado | Valor | Descripción |
|--------|-------|-------------|
| Borrador | `draft` | No publicada |
| Programada | `scheduled` | Publicada; admite inscripciones según sus fechas |
| Completa | `full` | Marcada a mano como completa; se sigue mostrando, pero ningún jugador nuevo ocupa una plaza libre: solo entra en la lista de espera (si está activada) y el director da las plazas a mano |
| En progreso | `in_progress` | Sesión en juego |
| Completada | `completed` | Sesión terminada |
| Cancelada | `cancelled` | Mesa cancelada: se cancelan sus inscripciones y se avisa a los participantes |

La publicación es un indicador aparte (`is_published`). **Publicar** deja la mesa en `scheduled` y **Despublicar** la devuelve a `draft`, solo antes de que empiece (`draft`, `scheduled` o `full`): una mesa en curso, completada o cancelada no se despublica, porque en borrador ya no podría iniciarse ni completarse; para quitar de la web una mesa en curso, se cancela. Las inscripciones se admiten mientras la mesa está publicada y en `scheduled` o `full` (o en `in_progress` si tiene activado **Permitir inscripciones durante la partida**), dentro de sus fechas de inscripción y nunca desde la hora de inicio: la fecha de cierre solo puede adelantar ese límite, y el panel no deja guardarla posterior al inicio. Con **Permitir inscripciones durante la partida** el límite es la hora de final (inicio + duración) y la ventana la decide la hora, no el estado: entre el inicio y el final se admiten inscripciones aunque nadie haya pulsado **Iniciar**, solo con plaza libre (sin lista de espera). Aparte, los socios pueden inscribirse antes de la fecha de apertura si la mesa tiene días de acceso anticipado y **Acceso anticipado para socios** está activado. Socio es quien tiene el rol de socio del core: el que se elige en **Configuración del sitio** (`socio` por defecto); no depende del módulo de socios. Si ese ajuste no apunta a un rol válido, nadie cuenta como socio: no hay acceso anticipado y las mesas «Solo socios» no admiten a nadie. Además:

- Las mesas «Solo socios» solo admiten socios; los invitados solo pueden inscribirse en las mesas abiertas a todos.
- Sin plazas de jugador libres no se admiten jugadores nuevos, salvo en la lista de espera si está activada.
- Una mesa en `full` no da plazas libres de jugador a nadie nuevo, aunque le queden (`GameTable::admitsNewPlayersToSeats()`): usuarios e invitados solo entran en la lista de espera, si está activada y abierta; si no, se rechazan como inscripciones cerradas (`registration_closed`). Los espectadores no cambian. Una inscripción que ya tenía su plaza (un invitado sin confirmar que reenvía el formulario, o cuya fila pasa a su cuenta) la conserva. Las altas desde el panel (**Añadir participante**) van a la lista de espera; **Confirmar**, **Promover** y la aprobación de los directores en **Gestionar inscritos** sí ocupan plazas libres. La plantilla de una campaña se inscribe en sus sesiones como en `scheduled`. Las tarjetas y el calendario muestran la mesa como completa, con sus plazas contadas como son.
- Los espectadores solo necesitan una plaza de espectador libre, aunque las de jugador estén completas; no tienen lista de espera.
- Ocupan plaza las inscripciones confirmadas y, con la lista de espera activada y en mesas con confirmación manual, también las pendientes, de jugador y de espectador. En los demás casos una inscripción pendiente no ocupa plaza.
- Nadie puede tener dos inscripciones activas en la misma mesa, contando la lista de espera (los invitados se distinguen por su email, ya normalizado). Las inscripciones de invitado sin confirmar el email también cuentan como activas.
- Las mesas «Por invitación» no admiten inscripciones desde la web, ni de invitados ni de usuarios con sesión, sean socios o no y sean cuales sean sus fechas: la página dice «Esta mesa es solo por invitación: la organización inscribe a los jugadores» y la organización añade a los participantes desde el panel.
- Los participantes (usuarios desde la página de la mesa e invitados con el enlace de su correo) solo pueden cancelar su inscripción, también la de la lista de espera, antes de la hora de inicio, incluso en las mesas que admiten inscripciones durante la partida; después, el botón, la caja de la sesión de campaña y la página del enlace explican que la partida ya ha comenzado o, pasada su hora de fin, que ya ha terminado (`withdrawalRefusal`: `table_started` o `table_ended`). Desde el panel, **Cancelar inscripción** no tiene ese límite, pero tras el inicio no pasa a nadie de la lista de espera.
- Desde la web solo se inscribe como jugador o espectador; los directores se asignan en el panel.

La página de la mesa y el servidor usan el mismo cálculo: el servidor cuenta las plazas ocupadas y libres de jugador y de espectador y los jugadores que esperan en la lista, y la página muestra esas cifras tal cual (las tarjetas de `/mesas`, del calendario del módulo y del core, de las mesas de una campaña y de las mesas creadas, en Ajustes de la cuenta, muestran las plazas de jugador con ese mismo cálculo: solo ocupan plaza las inscripciones confirmadas de jugador y, con la lista de espera activada en mesas con confirmación manual, también las pendientes de jugador; las canceladas, rechazadas, de no presentados, en espera o de espectadores nunca ocupan plaza en ellas); el servidor decide qué ofrece la página a cada rol (inscripción, lista de espera o el motivo del rechazo) y vuelve a aplicarlo al recibir la inscripción; a los invitados solo se les comprueba el email al enviar. Una inscripción que no cumple las reglas no se crea y se responde con el motivo (error de formulario en la web, 422 a los clientes JSON). Los administradores que añaden participantes desde el panel no están sujetos a ellas. En la lista de participantes del panel, el estado solo cambia con las acciones de fila **Confirmar**, **Rechazar**, **Promover**, **Cancelar inscripción** y **No presentado**, que pasan por el servicio de inscripciones y el bloqueo de la mesa; con la lista de espera activada, **Confirmar** y **Promover** nunca superan las plazas de jugador ni de espectador (desactivada no las comprueban, como antes). Las ve quien puede editar la mesa, igual que la página en la que están.

- **Cancelar inscripción** (pide confirmación; para inscripciones pendientes, confirmadas o en la lista de espera, las que se pueden cancelar) hace lo mismo que la cancelación del propio participante: libera la plaza y pasa al primero de la lista de espera cuando corresponde, que recibe su aviso de promoción de siempre. El participante, usuario o invitado, recibe un correo propio («La organización ha cancelado tu inscripción en…»), salvo un jugador de la plantilla en una sesión de campaña, que recibe el de ausencia («Ausencia anotada: …»: sigue en la campaña y puede volver a apuntarse); los directores no reciben el aviso de cancelación (sí el de promoción, si alguien pasa de la lista).
- **No presentado** (pide confirmación; solo para participantes confirmados, una vez empezada la mesa) no envía correos ni promueve a nadie.
- **Editar** cambia las notas y el contacto del invitado (el email en minúsculas, y no el de otro invitado activo de la misma mesa: «Ya existe una inscripción con este email»), no el estado. El rol, el tipo de participante y el usuario no se editan: un cambio de rol o de persona es otra plaza, así que se cancela la inscripción y se añade de nuevo, que pasa por el bloqueo y las reglas de aforo.
- **Borrar** (en una fila o en bloque) solo es para inscripciones canceladas, rechazadas o caducadas, que ya no ocupan ni esperan plaza; para dar de baja a alguien se usa **Cancelar inscripción**, que libera la plaza y avisa a la lista de espera. En bloque se borran solo las seleccionadas que estén canceladas, rechazadas o caducadas, las demás se quedan, y el aviso dice cuántas se han borrado y cuántas hay que cancelar antes. El estado se comprueba al borrar: una inscripción que se reactiva mientras tanto (la persona vuelve a inscribirse) no se borra. Lo ve quien puede editar la mesa, igual que las acciones de estado.

En el panel, la cabecera de la mesa tiene las acciones **Publicar**, **Despublicar**, **Iniciar**, **Completar** y **Cancelar mesa**. **Iniciar** (mesas programadas o completas) y **Completar** (mesas en progreso) pasan por el mismo servicio que el cambio automático: **Completar** emite `GameTableCompleted`, y si la mesa ya ha cambiado de estado entretanto avisan («La mesa ya no está en un estado que permita este cambio») sin cambiar nada. Ninguna mesa en borrador, cancelada o completada se puede iniciar ni completar.

### Gestión de inscripciones por los directores

Cada mesa suelta tiene en el panel la casilla **El director gestiona las inscripciones** (desactivada por defecto). Con ella activada, los directores de la mesa ven y resuelven las inscripciones desde la web, sin pasar por el panel:

- Solo existe para mesas sueltas: las sesiones de una campaña no la ofrecen, y si una mesa con la casilla activada se une a una campaña, la casilla se desactiva sola.
- Exige que todos los directores estén vinculados a una cuenta del sitio; si alguno no lo está, el panel no deja guardarla y dice a quién falta vincular.
- El modo de confirmación (automática o manual) sigue siendo una decisión de la organización: los directores no lo cambian.
- **Mis mesas** (`/mesas/mis-mesas`) separa los borradores de las mesas publicadas y, en las que el usuario dirige con la casilla activada, enlaza a **Gestionar inscritos** (`/mesas/mis-mesas/{slug}/inscritos`) con el número de solicitudes pendientes.
- En **Gestionar inscritos** los directores ven las inscripciones solo con el nombre público y el estado (nunca el email ni el teléfono) y pueden aprobar o rechazar las pendientes. Siempre dentro de las plazas de la mesa, también con la lista de espera desactivada, y nunca aprueban a un invitado que no ha confirmado su email ni en una partida terminada o cancelada. Aprobar o rechazar una inscripción que ya no está pendiente avisa y no cambia nada. La organización conserva todos sus permisos en el panel.
- Al rechazar, el motivo es opcional (en el panel y en la web) y, si se escribe, aparece en el correo de rechazo que recibe el participante.
- El correo de nueva inscripción que reciben los directores enlaza a **Gestionar inscritos** cuando la inscripción está pendiente, y también el de promoción desde la lista de espera cuando la persona promovida queda pendiente. Los demás destinatarios (directores sin cuenta vinculada, email de la mesa) reciben el texto que remite al panel; nadie recibe dos copias.

#### Historial de inscripciones

La pestaña **Historial de inscripciones** de la mesa en el panel (solo para la organización, no para los directores) registra cada cambio de estado: quién lo hizo (una cuenta, el propio inscrito o el sistema, como en las promociones desde la lista de espera y las caducidades), cuándo y con qué motivo. Los nombres se leen en el momento de mostrarlos, así que una cuenta anonimizada aparece como anonimizada; los de los invitados se conservan hasta que pasa su plazo de conservación (ver [Datos personales](#datos-personales)). El comando `game-tables:prune-participant-status-log`, programado a diario, borra el historial 12 meses después del inicio de la mesa.

### Cambio de estado automático

Con **Automatización** → **Actualizar el estado de las mesas automáticamente** activado (por defecto), el comando `game-tables:update-statuses`, que el módulo programa cada cinco minutos sin ejecuciones solapadas, hace lo mismo que **Iniciar** y **Completar**:

- Las mesas **Programada** o **Completa** cuya hora de inicio ha llegado pasan a **En progreso**.
- Las mesas **En progreso** cuyo final (inicio más duración) ha llegado pasan a **Completada** y se emite `GameTableCompleted`. Una mesa programada que ya terminó pasa por los dos estados en la misma ejecución.
- Los borradores y las mesas canceladas o completadas no cambian. Cada mesa se vuelve a leer antes de cambiarla: si alguien la ha cambiado a mano entretanto, se salta; si una falla, se anota en el log y se sigue con las demás. El comando imprime cuántas ha iniciado, completado, saltado y cuántas han fallado.
- No se envían correos. Las horas se comparan como instantes en la zona de almacenamiento. Mientras el sitio guarde en Europe/Madrid, las fechas son hora de pared sin desplazamiento y una hora de inicio dentro de la hora que se repite en octubre (de 02:00 a 02:59) se lee como su segunda pasada; con el almacenamiento en UTC (DavidMRGaona/GuildForge#107) cada pasada tiene su instante.

Las inscripciones no cambian: ya se cierran a la hora de inicio, y las mesas que admiten inscripciones durante la partida las siguen admitiendo en **En progreso** hasta el final. Basta con que el planificador de Laravel esté en marcha (`php artisan schedule:work`, o `php artisan schedule:run` cada minuto); `php artisan schedule:list` muestra la tarea. Con el ajuste desactivado, el estado solo cambia con las acciones del panel.

### Lista de espera

Se activa en **Sistema** → **Configuración** → **Mesas** → **Inscripciones** → **Lista de espera** (`registration.waiting_list_enabled`, desactivada por defecto). Desactivada, una mesa con las plazas de jugador completas rechaza a los jugadores; la lista solo recoge a quien añade un administrador desde el panel.

Activada:

- **Quién**: solo jugadores, usuarios e invitados, cuando las plazas de jugador están completas y se cumplen las demás reglas de inscripción (fechas, acceso anticipado, tipo de inscripción, no estar ya inscrito). La página muestra **Apuntarse a la lista de espera** con una línea que explica la promoción, y cada persona recibe su puesto (1, 2…). Los espectadores no tienen lista de espera.
- **Puesto**: el número que ven la página de la mesa, Ajustes de la cuenta, el mensaje y el correo de inscripción y la columna **Puesto en lista de espera** del panel es el puesto entre quienes esperan con el mismo rol, por posición guardada y después por fecha de inscripción. Las posiciones guardadas no se reescriben cuando alguien sale de la lista, así que pueden tener huecos; el puesto no. El orden de promoción es ese mismo.
- **Promoción automática**: cuando un jugador confirmado cancela (o la organización cancela su inscripción desde el panel), el primer jugador de la lista ocupa su plaza; una promoción por plaza liberada, nunca por encima del máximo de jugadores. Los espectadores en espera nunca pasan a una plaza de jugador. En una mesa marcada como completa (`full`) no hay promoción automática: el director promueve a mano, y la página lo explica en vez de prometer la plaza.
- **Mesas con confirmación manual**: los jugadores pendientes ocupan plaza (confirmados + pendientes cuentan para el aforo), así que quien llega con la mesa así llena va a la lista detrás de los que ya esperan, y cancelar o **Rechazar** una inscripción pendiente también libera plaza y pasa al primero de la lista (a pendiente). El promovido queda pendiente y el director lo confirma o lo rechaza; los correos al participante y a los directores lo dicen. En las demás mesas el promovido queda confirmado. Los espectadores pendientes también ocupan plaza de espectador: con esas plazas así llenas, la web rechaza a los espectadores nuevos («No quedan plazas de espectador disponibles») y el panel los añade a la lista de espera.
- **Límite en el panel**: con la lista activada, **Confirmar** y **Promover** no dejan superar las plazas de jugador ni las de espectador, contadas como en la inscripción (en mesas con confirmación manual también ocupan plaza los pendientes; un pendiente que ya ocupa la suya solo necesita hueco entre los confirmados). Avisan de que la mesa está completa o de que no quedan plazas de espectador y no cambian nada.
- **Activar la lista en una mesa manual que ya supera su aforo** (confirmados + pendientes por encima de `max_players`): no se toca ninguna fila; quien llega va a la lista, confirmar a un pendiente se rechaza mientras los confirmados estén en el máximo y la lista avanza a medida que se liberen plazas.
- **Cierre**: la lista se cierra con las inscripciones (fecha de cierre pasada, mesa no publicada o en un estado que no admite inscripciones) y siempre a la hora de inicio, también en las mesas que admiten inscripciones durante la partida. Desde entonces no se admiten altas en la lista ni hay promoción automática; las filas se conservan y el director puede promover a mano con la acción **Promover** del panel, que confirma al participante bajo el mismo bloqueo de la mesa y no hace nada si ya no está en espera.
- **Concurrencia**: las inscripciones (también las del panel), cancelaciones, confirmaciones y promociones de una mesa se hacen en una transacción con bloqueo de la fila de la mesa (en PostgreSQL), así que dos cancelaciones simultáneas no promueven dos veces a la misma persona ni sobrepasan el aforo, y dos peticiones simultáneas no crean dos filas para la misma persona.

Con la lista desactivada todo sigue como en la versión 2.5.0 salvo esto: los espectadores no dependen de las plazas de jugador, y las reglas de promoción (una por plaza, sin pasar el aforo, pendiente en mesas con confirmación manual, sin promoción tras el cierre) se aplican a las filas en espera que añade un administrador o que quedan de cuando la lista estaba activada; quien llega a una mesa completa recibe «La mesa está completa». Que los pendientes (jugadores y espectadores) ocupen plaza, que rechazar a un pendiente promueva y el límite de **Confirmar** y **Promover** solo se aplican con la lista activada.

Los emails de los invitados se guardan en minúsculas y se comparan sin distinguir mayúsculas. Quien solo puede entrar como espectador (plazas de jugador completas y sin lista) ve **Inscribirse como espectador**, tenga sesión o no; el invitado ve además un aviso de que las plazas de jugador están completas.

### Cuentas que se van

Al desactivarse o anonimizarse una cuenta (`UserDeactivated`, `UserAnonymized`), `ReleaseSeatsOfGoneAccount` libera en cola, tras el commit, lo que aún no ha empezado (`GoneAccountSeats`):

- **Mesas y sesiones**: se cancelan sus inscripciones confirmadas, pendientes y en espera, como jugador o espectador, publicada o no la mesa. No se tocan las mesas cuya hora de inicio ha llegado ni las que alguien ha iniciado, completado o cancelado (`GameTable::isStillToStart()`).
- **Plazas de invitado de la misma persona** (`GuestSeatsOfAccount`): también se cancelan. Un email lo puede compartir una familia, así que hacen falta tres cosas: el email verificado de la cuenta, el mismo nombre que la cuenta o que su nombre público (sin contar mayúsculas ni tildes) y que la cuenta no tenga su propia inscripción en esa mesa. Las demás no se tocan.
- **Al anonimizar**, esas plazas de invitado se liberan dentro de `eraseFor()`, antes de borrar los datos por los que se reconocen. Los avisos salen en cola tras el commit (`TellOfReleasedSeat`), así que una vista previa no libera ni avisa. Vale también si la cuenta se desactiva y se anonimiza en la misma transacción.
- **Campañas**: sale de la plantilla de las que no están completadas ni canceladas, y sus solicitudes pendientes se retiran, con su conversación cerrada. En las sesiones queda como quien sale de la plantilla (`left_roster`), así que si vuelve a entrar se le inscribe otra vez.
- **La plaza** pasa a la lista de espera con las reglas de cualquier cancelación: nadie asciende si la lista está cerrada, la mesa sin publicar o marcada como completa. La lista se salta las cuentas que ya no están.
- **Avisos**: a quien recibe la plaza, el de siempre. A la dirección, el de cancelación o el de salida de la plantilla, con sus ajustes. En una sesión de una campaña completada o cancelada, cuya plantilla no cambia, el de cancelación. A quien se va, ninguno. En el historial consta el sistema, con el motivo.
- **Quien dirige** no pierde ese papel. `NotifyStaffOfGoneDirector` avisa a quien modera (categoría `game-tables.moderation`) de cada mesa sin empezar y campaña sin terminar que dirigía, sin decir quién es. Las sesiones que heredan la dirección van con su campaña. Al anonimizar una cuenta que ya estaba desactivada no se repite.
- **Volver**: recuperar la cuenta no devuelve nada. Si se recupera antes de que corra el trabajo, no pierde nada.

Cada campaña y cada plaza se liberan por separado, con sus avisos en la misma transacción: si una falla, las demás siguen, se anota solo con ids y la clase del error, y el trabajo se repite (tres intentos). Repetirlo no cambia nada de lo ya hecho.

**Bloqueos**: primero la cuenta (`AccountPresenceInterface`), después la campaña o la mesa (el orden completo está en **Orden de los bloqueos**, en Datos personales). Quien da una plaza (inscribirse, la plantilla, una solicitud, el panel) también toma antes la cuenta y la rechaza si ya no está.

Una inscripción de invitado hecha después de desactivar la cuenta no se cancela al anonimizarla: se queda sin datos y conserva la plaza. Una fila cancelada que se vuelve a usar guarda su `created_at` antiguo, así que cuentan también `confirmation_sent_at` y `email_confirmed_at`: si alguna de las tres fechas no es anterior a la baja, no se toca. En una cuenta que se anonimiza sin desactivarla antes no hay fecha que comparar.

### Inscripciones de invitados

Un invitado se inscribe con nombre, email y consentimiento, y su inscripción queda **sin confirmar** hasta que pulsa el enlace del correo que recibe. La casilla del consentimiento enlaza la política de privacidad solo mientras está publicada (`PrivacyPolicyLink`), y sin ella pide aceptar el tratamiento de los datos. No se guarda qué frase se aceptó. Qué pasa mientras tanto lo decide **Plaza mientras no confirma**:

- **`hold`** (por defecto): la inscripción reserva su plaza hasta un plazo de `guest_confirmation.hold_hours` horas (2 por defecto) desde el envío, contadas como tiempo real también la noche del cambio de hora, y el plazo nunca pasa del cierre de inscripciones de la mesa. Si la mesa tiene lista de espera y estaba llena, el invitado conserva su puesto en ella con el mismo plazo.
- **`wait`**: no ocupa plaza hasta que confirma; el correo avisa de que la plaza no está garantizada. Sin plaza, la inscripción espera hasta que se cierran las inscripciones de la mesa.
- **Tope**: como mucho `guest_confirmation.max_unconfirmed_held` (2 por defecto) invitados sin confirmar retienen plaza a la vez en una mesa; los siguientes esperan sin plaza, como en `wait`.
- **Reenvío**: quien vuelve a enviar el formulario con un email pendiente ve «Ya tienes una inscripción pendiente: revisa tu correo». El correo solo se reenvía si el último envío tiene cinco minutos o más; el plazo no se mueve.

**Cuentas.** Solo cuentan las cuentas con el email verificado: una cuenta sin verificar no impide inscribirse como invitado con ese email. Con **Email con cuenta registrada** en `require_login`, ese email se rechaza con «Este email pertenece a una cuenta. Inicia sesión para inscribirte.» y un enlace para iniciar sesión; con `allow_guest` se admite como invitado salvo que esa cuenta ya esté inscrita («Ya hay una inscripción con tu email.»). Si un usuario con sesión se inscribe en una mesa donde ya tenía una inscripción de invitado con su email verificado, la inscripción pasa a su cuenta (se borran los datos personales de invitado: nombre, apellidos, email y teléfono, y el enlace de cancelación) y, si estaba sin confirmar, su email queda confirmado por la cuenta; no se crea otra.

**Enlace de confirmación.** `GET /mesas/confirmar/{token}` solo muestra los datos de la inscripción; la confirmación se hace con el botón (`POST` a la misma ruta), para que un escáner de correo no confirme por el invitado. Al confirmar, la inscripción sin plaza se coloca bajo el bloqueo de la mesa: si ya no hay plaza o las inscripciones se han cerrado, la inscripción pasa a **Caducada**. La misma página muestra el resultado: plaza confirmada, pendiente de aprobación por la organización, en la lista de espera con su puesto, ya confirmada, llena mientras confirmaba, inscripciones cerradas o enlace no válido (caducado, cancelado, desconocido o de una mesa no publicada); este último también al abrir el enlace. Antes de confirmar, la página muestra el estado «Pendiente de confirmar». Está limitado a 20 peticiones por minuto y 100 por hora y conexión; pasado el límite, la página lo explica (estado 429).

**Límite de inscripciones.** El formulario de invitado (solo invitados) admite `guest_rate_limit.per_minute` (5) y `guest_rate_limit.per_hour` (20) envíos por conexión; pasado el límite se muestra un error en el formulario.

**Caducidad.** El comando `game-tables:expire-guest-registrations`, programado cada cinco minutos sin ejecuciones solapadas, pasa a **Caducada** las inscripciones sin confirmar cuyo plazo ha vencido y las que esperaban sin plaza cuando se cierran las inscripciones de su mesa. Solo se envía correo («Inscripción caducada») si la fila retenía plaza; la que esperaba sin plaza caduca en silencio. Al liberarse una plaza se promueve a la lista de espera como en una cancelación. Es independiente de **Actualizar el estado de las mesas automáticamente**: funciona aunque ese ajuste esté desactivado.

**Posible duplicado.** Cada inscripción hecha desde la web guarda una huella de la conexión y el navegador. En el panel, la columna **Avisos** marca **Posible duplicado** en dos inscripciones activas de la misma mesa con la misma huella (al menos una de invitado) hechas con `duplicate_signal.window_hours` horas de diferencia o menos, ventana inclusive. Es solo un aviso; no bloquea nada. La huella se borra cuando termina la mesa. Las columnas de avisos muestran también **Email sin confirmar** y la fecha en que **Caduca**.

**Acciones de la organización.** Las inscripciones que añade la organización desde el panel no pasan por la confirmación del invitado: **Marcar email como confirmado** (como si hubiera pulsado el enlace; si no tenía plaza, la coloca antes bajo el mismo bloqueo y, sin plaza libre, avisa de que la mesa está llena y no cambia nada), **Confirmar** y **Promover** confirman también el email. Confirmar el email de un invitado sin confirmar de cualquiera de estas tres formas no envía a la organización el aviso de inscripción de invitado (es su propia acción) y el invitado recibe un solo correo. Añadir a un invitado desde el panel sigue avisando como siempre.

**Cookie.** El formulario guarda un indicio en el navegador, la cookie `gt_guest_registrations` (categoría preferencias, 90 días), con las mesas en las que se ha inscrito como invitado para avisar si lo intenta otra vez. No se lee ni escribe sin consentimiento. El módulo la declara en el registro de cookies del core, y si cookie-consent está instalado aparece en su banner; sin cookie-consent no hay forma de dar ese consentimiento, así que la cookie nunca se escribe.

### Inscripción

| Estado | Valor | Descripción |
|--------|-------|-------------|
| Pendiente | `pending` | Pendiente de confirmación |
| Confirmado | `confirmed` | Plaza confirmada |
| Lista de espera | `waiting_list` | Sin plaza, en espera |
| Cancelado | `cancelled` | Cancelada por el participante, por la organización desde el panel o al cancelarse la mesa |
| Rechazado | `rejected` | Rechazada por un administrador |
| No presentado | `no_show` | No asistió; lo marca la organización desde el panel, una vez empezada la mesa |
| Caducada | `expired` | Inscripción de invitado que no confirmó su email a tiempo (o antes del cierre de inscripciones, si esperaba sin plaza); no ocupa ni espera plaza y se puede borrar |

### Moderación (creación desde la web)

| Estado | Valor | Descripción |
|--------|-------|-------------|
| Borrador | `draft` | El autor la prepara y la puede editar; si viene de un rechazo, guarda el motivo |
| Pendiente de revisión | `pending_review` | Enviada a revisión |
| Aprobada | `approved` | Aprobada y publicada |
| Rechazada | `rejected` | Solo en filas rechazadas antes de la versión 2.10.0; se trata como un borrador hasta que se convierte |

Las mesas y campañas creadas desde el panel no tienen estado de moderación.

## Encuestas

Las mesas sueltas, las sesiones de campaña y las campañas son sujetos encuestables a través del contrato del core (`SurveySubjectSourceInterface`), cada uno con su tipo: `game-table`, `campaign-session` y `campaign`. Así las sesiones no cuentan como mesas sueltas en las estadísticas, y cada tipo tiene su plantilla y su forma de envío en los ajustes del módulo de encuestas. El módulo no depende de ningún módulo de encuestas: sin uno instalado, nada cambia.

| | Mesa suelta | Sesión de campaña | Campaña |
|---|---|---|---|
| **De qué va** | título, franja, directores; sistema, formato y tipo de mesa | lo mismo que la mesa, más el título de la campaña | título, de la primera a la última sesión (sin borradores ni canceladas), directores; sistema y frecuencia |
| **Quién la recibe** | los jugadores confirmados con cuenta (no las anonimizadas) y los invitados que confirmaron su correo | igual que la mesa | el plantel (no las cuentas anonimizadas) |
| **Quién la gestiona** | los directores de la mesa | los directores de la sesión (los de la campaña que hereda y los suyos) | los directores de la campaña |
| **Fin** | al completarse | al completarse | al pasar a **Completada** |

- **Datos guardados**: el módulo de encuestas guarda lo que dice «De qué va», así que sigue ahí aunque se borre la mesa o la campaña.
- **Organizadores**: los directores no reciben la encuesta salvo que también hayan jugado (mesa y sesión) o estén en el plantel (campaña). Tampoco la reciben los espectadores, los pendientes, la lista de espera ni los no presentados. Quién gestiona se comprueba en el momento.
- **Fin de mesas y sesiones**: con el botón **Completar**, el estado del formulario del panel o el cambio de estado automático se avisa al módulo de encuestas, después de guardar. Si se completa tarde, el fin es el de la franja; si se completa antes, el momento de completarla.
- **Fin de la campaña**: el cambio de estado en el panel avisa al guardar, y el módulo despacha además su evento `CampaignStatusChanged`. Reabrirla y volver a completarla no envía otra encuesta.
- **Cancelación**: se avisa también al cancelar una mesa, una sesión o una campaña, o al borrarlas antes de que terminen, para que las encuestas preparadas para su final no se queden esperando. Al borrar una campaña, sus sesiones pendientes también se dan por canceladas, aunque queden como mesas sueltas.
- **Envío**: por defecto, todo va a un clic (el director recibe el aviso al terminar) hasta que se active el envío automático del tipo en los ajustes de encuestas. Es lo recomendable para las sesiones, para no saturar a los jugadores.
- **Fichas**: el director ve **Encuestas de la mesa**, **Encuestas de la sesión** o **Encuestas de la campaña** en cualquier estado (desde ahí prepara la encuesta antes de que termine). Cada persona que la recibió ve **Responder** mientras puede responder y **Resultados** cuando la encuesta los comparte con quien responde.
- **Encuesta al terminar**: los formularios de mesa y de campaña del panel (pestaña **Publicación**) llevan el campo «Encuesta al terminar» del core, para elegir la plantilla del tipo (por defecto), otra plantilla, una encuesta propia o ninguna. Una mesa con campaña elige como sesión de campaña. Sin el módulo de encuestas no aparece. Los directores eligen lo mismo en la web, desde la página de encuestas de su mesa o campaña.

### Participantes de un evento

El módulo dice quién participó en un evento a través de sus mesas, con el contrato de participantes de evento del core (`EventParticipantSourceInterface`, core ≥ 3.109). Así, lo que lea los participantes de un evento (su encuesta, por ejemplo) llega también a quien jugó o dirigió una mesa sin inscribirse en él.

- Cuentan las mesas del evento que no están canceladas ni en borrador, sueltas o sesiones de campaña.
- Participan los jugadores confirmados con cuenta, los invitados que confirmaron su correo (con su id de participante como referencia) y quien dirige cada mesa con cuenta: sus directores y, en una sesión, los de la campaña que no estén excluidos de ella. Los directores sin cuenta no cuentan, porque su correo no lo ha confirmado nadie.
- Los invitados con plaza a los que no se puede escribir (con una dirección mal escrita o con los datos ya borrados al vencer su plazo) cuentan en la asistencia del evento como número, sin decir quiénes son (core ≥ 3.121). Cuentan desde el principio, así que la cifra no cambia al borrar sus datos.
- Un invitado con sitio en varias mesas del mismo evento cuenta una sola vez, y sigue así al borrar sus datos (core ≥ 3.126). Al borrarlos, el módulo pregunta al core si esa persona sigue contando en el evento por otra inscripción, suya o de otro módulo, y en ese caso marca la fila (`counted_elsewhere`). Las filas marcadas no suman en la asistencia del evento, y en su mesa siguen contando igual. La marca es un sí o un no: nunca dice por cuál otra cuenta ni une las filas de una persona. Las que se borraron antes de existir la marca se quedan como estaban, una por mesa. Si después se cancela o se borra la inscripción por la que cuenta, o su mesa, o la mesa sale del evento, el total baja en uno. Puede contar dos veces quien estaba en lista de espera o pendiente en otra mesa al borrarse sus datos y consigue sitio después, y quien se borró mientras el core no podía leer a los participantes del evento.
- Qué inscripción cuenta en un evento se decide en un solo sitio, `EventTableSeats`, que usan la fuente y el borrado.
- No participan los espectadores, los pendientes, la lista de espera ni los no presentados.
- Las encuestas de cada mesa no cambian: siguen llegando solo a sus jugadores.

## Actividad

Las partidas y las campañas completadas se ofrecen por el contrato de actividad del core (`ActivitySourceInterface`, core#774) a los módulos que construyen sobre ellas, como el de logros. Este módulo no depende de ninguno: sin uno instalado, nada cambia.

- **`game-tables.session`** (tipo `game_session`): cada mesa suelta o sesión de campaña completada. Juegan (`player`) los jugadores confirmados con cuenta; dirigen (`director`) el máster principal y los co-másteres con cuenta y nombre público, también los de su campaña cuando se jugó, salvo que estén excluidos (ver [Quién dirigió una sesión ya jugada](#quién-dirigió-una-sesión-ya-jugada)); quien la creó tiene el papel `creator`. Una misma persona puede tener varios papeles. Ocurrió cuando empezó.
- **`game-tables.campaign`** (tipo `campaign`): cada campaña completada. Juega su plantilla (también las cuentas desactivadas: decide quien las lee), dirigen sus másteres con cuenta y nombre público, y quien la creó tiene `creator`. Ocurrió en su última sesión completada o, sin ninguna, cuando se creó. Completarla otra vez solo actualiza sus datos.
- **Atributo** `game_system`: el id y el nombre del sistema de juego, para contar sistemas distintos aunque se renombren.
- **Qué cuenta**: solo mesas y campañas publicadas (una sesión, además, de una campaña publicada), que cualquier persona con cuenta puede saber que existen. Nunca los espectadores, los pendientes, la lista de espera, los no presentados ni los invitados sin cuenta. La respuesta es la misma para cualquiera: nunca depende de quién la pida.
- **Másteres con el nombre oculto**: quien eligió no mostrar su nombre nunca figura como `director`, igual que en el perfil y en las fichas, también si solo lo oculta una de sus dos fichas; si además jugó, cuenta como `player`. El contrato solo lleva el id de la cuenta, nunca un nombre: quien lo muestra es quien aplica la regla del nombre público.
- **Jugadores, una excepción aceptada**: la plantilla de una campaña y los jugadores confirmados de una sesión cuentan como `player`, aunque el perfil solo enseña a otras personas lo que alguien dirige con nombre público. Quien lee la actividad solo muestra a los demás totales («10 partidas»), nunca una mesa o campaña concreta salvo que `describe()` la dé para quien mira (`describe()` decide por persona), y cada cual puede ocultar sus logros.
- **Avisos de cambio**: se avisa al core, después de guardar, cada vez que pueden cambiar los datos de una mesa o campaña completada: al completarla (botón **Completar**, estado del formulario del panel o cambio de estado automático), al confirmar, cancelar o quitar a un jugador, al cambiar la dirección o el nombre público de un máster (si cambia la dirección de una campaña, solo sus sesiones completadas que aún la siguen), al publicarla o retirarla, al salir del estado completada, al cambiar la plantilla de una campaña completada, al mover o borrar una sesión completada (cambia la fecha de su campaña), al renombrar su sistema de juego y al borrarla (también cuando se borra una cuenta del todo y se lleva lo suyo). Guardar sin cambiar nada de eso no avisa.
- **Enlaces**: el título y la dirección de una mesa o campaña solo se dan si su página se puede abrir, la misma regla que la página.

### Actividades para la memoria anual

Las mesas y las sesiones de campaña se ofrecen también por el contrato de actividades de un periodo del core (`PeriodActivitySourceInterface`, core#1021), para el módulo que haga la memoria de la asociación. Es aparte de la actividad de arriba: se pide por fechas, cuenta a los invitados y dice lugar y acceso. Este módulo no depende de ninguno: sin uno instalado, nada cambia.

| | `game-tables.table` | `game-tables.campaign_session` |
|---|---|---|
| **Qué es** | cada mesa sin campaña | cada sesión de una campaña |
| **Tipo** | `GameSession` | `CampaignSession` |
| **Campaña** | ninguna | su id y su título, solo si la campaña está publicada |

- **Qué cuenta**: lo publicado que no está en borrador ni cancelado y empieza en el periodo, también lo que está por jugar. Una sesión publicada de una campaña sin publicar sale, pero sin nombrar la campaña.
- **Asistentes**: los jugadores confirmados con cuenta y los invitados que confirmaron su correo. No cuentan los no presentados, los espectadores, los pendientes ni la lista de espera. En una mesa completada es la asistencia real. Antes de completarse son las inscripciones confirmadas.
- **La cifra no baja al borrar datos**: cuentan inscripciones, no a quién se puede escribir. Borrar los datos de un invitado o de un director externo y desactivar o anonimizar una cuenta no la cambian.
- **Voluntarios**: quien dirige la mesa y, en una sesión, quien dirige la campaña, o la dirigía cuando se jugó, salvo que esté excluido de ella. Cuentan también quienes ocultan su nombre, porque de este contrato solo salen totales, y quienes no tienen cuenta, como número. Quien borró del todo su cuenta va como persona sin identificar (`unidentified`): se sabe que participó, pero no si era socia.
- **Sin nadie en la dirección, los voluntarios no se saben**: van a `null`, nunca a 0, porque alguien la dirigió y nadie lo anotó. Pasa en una mesa sin directores y en una sesión sin los suyos ni los de su campaña, también si se excluyó de ella a todos los heredados: eso dice quién no la dirigió, no que no la dirigiera nadie. El módulo no distingue las partidas que se juegan sin director, así que salen igual.
- **Dirigir y jugar la misma mesa**: quien dirige con su cuenta y tiene plaza con esa misma cuenta cuenta solo como voluntario. Sin cuenta no se puede saber que es la misma persona: puede contar como voluntario y como asistente, o dos veces como voluntario si tiene dos fichas de dirección.

La respuesta sale de lo que hay guardado al preguntar, así que un periodo ya pasado puede cambiar en estos casos:

- **Corregir la dirección de una campaña**, con la casilla **Cambiar también las sesiones ya jugadas**, cambia los voluntarios de las sesiones completadas que aún la seguían. Sin la casilla, cambiar la dirección no cambia ninguna sesión completada.
- **Borrar una campaña** deja sus sesiones como mesas sueltas: pasan a `game-tables.table`. Las completadas conservan a sus voluntarios. De las demás, si no tenían directores propios, dejan de saberse.
- **Cambios de dirección anteriores a esta versión**: no dejaron rastro, así que las sesiones de entonces salen con los directores que tenía la campaña al actualizar.
- **Borrar del todo la cuenta de un jugador** borra sus inscripciones, así que baja la asistencia.
- **Borrar del todo la cuenta de quien creó una mesa** borra la mesa entera, con sus asistentes y voluntarios.

**Borrar del todo la cuenta de un director** no cambia la cifra: pasa a contar como persona sin identificar, y una sola vez aunque tenga dos fichas de dirección en la misma mesa. Lo dice la marca `deleted_account_key` de sus fichas (ver [Datos personales](#datos-personales)). Las fichas sin marca cuentan como de personas sin cuenta: las de cuentas borradas antes de que existiera la marca, con el módulo desactivado o directamente en la base de datos.

El resto de los datos:

- **Lugar**: el de la mesa. Una mesa en línea sin lugar dice "En línea". Una híbrida sin lugar lo deja sin decir.
- **Acceso**: `everyone` es abierta, `members_only` solo para socios e `invite` por invitación.
- **Precio**: el módulo no lo guarda, así que va como desconocido, nunca como gratuito.
- **La misma respuesta para cualquiera**, y nunca el nombre de una persona. Si una mesa no se puede leer, falla la fuente entera: nunca una lista a la que le falte una.

## Biblioteca de medios

Las imágenes de las mesas (carpeta `game-tables/`) y de las campañas (`campaigns/`) salen en la biblioteca de medios del panel (fuentes `gametables.tables` y `gametables.campaigns`). Las dos fuentes declaran `ShowsMediaPreviews` (core#837), así que la biblioteca enseña sus miniaturas y las ofrece en «Elegir de la biblioteca».

- **Sin publicar, oculta**: mientras una mesa o campaña no está publicada (borrador del panel, borrador de la web, pendiente de revisión o rechazada), su página no se abre, así que la biblioteca enseña un marcador en lugar de la imagen (core#830) y la titula «Mesa sin publicar» o «Campaña sin publicar», no con su título.
- **Publicada, visible**: una mesa o campaña publicada enseña su imagen y su título, también cancelada o completada, igual que su página.
- **Al publicar o retirar** se refrescan sus usos en la biblioteca, como al cambiar la imagen o el título.
- Las advertencias de contenido y las herramientas de seguridad no cambian nada: la imagen es la misma que enseña la página publicada.
- Ocultar una imagen no es un control de acceso: el fichero sigue siendo público en Cloudinary. Tampoco cambia si se usa o si se puede borrar.

Tras instalar o actualizar el módulo, las imágenes salen ocultas hasta la siguiente sincronización de la biblioteca («Actualizar» o la diaria).

## Creación desde la web

Con **Creación desde web** activada, los usuarios con sesión iniciada que cumplan el nivel de acceso pueden:

1. Crear una mesa en `/mesas/crear` (o desde el botón de la página de un evento, que la asocia al evento) o una campaña en `/campanas/crear`. Si no cumplen los requisitos, ven una página que explica el motivo.
2. Editar sus borradores desde **Mis mesas** (`/mesas/mis-mesas`) o **Mis campañas** (`/campanas/mis-campanas`).
3. Enviarlos a revisión, solo si están en borrador.

El autor solo edita, envía a revisión o borra una mesa o campaña que no esté publicada y esté en borrador (o rechazada antes de la versión 2.10.0), lo mismo que ofrecen **Mis mesas** y **Mis campañas**; el servidor responde 403 a cualquier otra petición. Una mesa o campaña publicada desde el panel cuando aún estaba en borrador queda fuera de su alcance, igual que las creadas desde el panel. Los permisos de edición y borrado del panel (`gametables.update`/`.delete`, `campaigns.update`/`.delete`) siguen dando acceso completo.

En el formulario web de mesas el autor es siempre el único director principal; el resto de filas son co-directores sin cuenta. Su título personalizado, su teléfono y **Mostrar nombre públicamente** se guardan en su ficha de director, que comparten todas las mesas que dirige: el formulario parte de ella y lo indica bajo su tarjeta. Guardar una mesa que añade un co-director pide confirmar que los co-directores han dado permiso para dar sus datos; los que ya estaban en la mesa no lo vuelven a pedir. Un co-director que borró sus datos sale como **Invitado/a**, bloqueado: el servidor lo reconoce por su ficha en esa mesa, no pide sus datos, descarta los que lleguen y deja quitarlo.

Según el modo de publicación:

- `auto`: la mesa o campaña queda aprobada y publicada al crearla o al enviarla.
- `approval`: queda pendiente de revisión.
- `role_based`: se publica directamente para los roles o permisos de autopublicación (`frontend_creation.publication.auto_publish_roles` y `auto_publish_permissions`, sin campo en el panel y vacíos por defecto); el resto queda pendiente.

Las mesas y campañas enviadas a revisión se avisan por correo a quien puede moderarlas (acceso al panel y `gametables.update` para mesas o `campaigns.update` para campañas; los administradores siempre) y aparecen en el widget **Pendientes de moderación** del dashboard.

Aprobar o rechazar requiere el permiso de edición (`gametables.update` para mesas, `campaigns.update` para campañas); verlas o ser su autor no basta.

### Flujo de revisión

1. **Borrador**: el autor prepara la mesa o campaña.
2. El autor la **envía a revisión** → **Pendiente de revisión**.
3. Un administrador la **aprueba** → **Aprobada** y publicada.
4. O la **rechaza** con un motivo obligatorio → vuelve a **Borrador**, sin publicar y con el motivo, que el autor ve en **Mis mesas** / **Mis campañas** (y al editar la campaña) hasta que la envía de nuevo; enviarla borra el motivo y el ciclo vuelve a empezar.

Aprobar y rechazar (una a una o, en mesas, en bloque) solo actúan sobre lo que está pendiente de revisión: el servidor rechaza aprobar o rechazar un borrador o una mesa ya aprobada, y las acciones en bloque se saltan lo que no está pendiente.

El panel nunca publica una mesa o campaña creada desde la web que el autor no haya enviado, ni una pendiente de revisión: el interruptor **Publicado** está bloqueado, con el aviso «El autor aún no la ha enviado a revisión.» en borrador o el de usar **Aprobar** o **Rechazar** si está pendiente, y en las mesas no aparece la acción **Publicar**. El servidor lo vuelve a comprobar al guardar, así que un formulario manipulado tampoco la publica. Aprobar es la única forma de publicarlas. Las creadas desde el panel se publican con el interruptor como siempre, y las aprobadas se pueden despublicar y volver a publicar sin que cambie su estado de moderación.

**Mesas**: en **Actividades** → **Mesas** (en la lista o en la página de edición) se aprueban o se rechazan; el autor recibe un correo en ambos casos.

**Campañas**: en **Actividades** → **Mesas** → **Campañas** se aprueban o se rechazan, una a una desde la lista, sin correo al autor.

Una mesa creada o editada desde la web solo se puede vincular a una campaña que dirija quien la crea (las que ofrece el formulario); el servidor rechaza cualquier otra con «Solo puedes vincular la mesa a una campaña que dirijas.». Quién dirige una campaña se explica en [Plantillas de campaña](#quién-dirige-una-campaña). Desde el panel se puede vincular cualquier campaña. Al editar una mesa desde la web se puede conservar la campaña que ya tenga, aunque la haya vinculado un administrador desde el panel.

Dirigir una campaña aprobada basta para crear sus sesiones desde la web, aunque las reglas generales de creación (nivel de acceso, rol o permiso) no lo permitieran; solo hace falta que **Creación desde web** esté activada. Quien solo puede crear sesiones (no cumple las reglas generales) ve únicamente el tipo «Sesión de campaña» y solo puede editar o enviar a revisión las sesiones de campañas que dirige. Editar un borrador o enviarlo a revisión aplica siempre las reglas de creación vigentes en ese momento. Esta excepción no alcanza a las sesiones que pertenecen a un evento: esas siguen las reglas de creación del evento como cualquier mesa. Las sesiones siguen pasando por la revisión de mesas según el modo de publicación.

Del mismo modo, una mesa creada o editada desde la web solo se puede vincular a un evento que ofrezca el formulario: publicado, sin terminar y con las mesas activadas. El servidor rechaza cualquier otro con «Solo puedes vincular la mesa a un evento abierto a nuevas mesas». El panel ofrece cualquier evento publicado que no haya empezado, tenga o no las mesas activadas. Al editar una mesa desde la web se puede conservar el evento que ya tenga, aunque haya terminado o lo haya vinculado un administrador desde el panel.

## Plantillas de campaña

Cada campaña tiene una **plantilla**: las personas que juegan la campaña entera. Las campañas ya existentes arrancan con la plantilla vacía.

Las campañas que ya estén cerradas (**Acepta nuevos jugadores** desactivado, o en pausa, completadas o canceladas) rechazan desde que se instala esta versión las inscripciones web de quien no esté en la plantilla. Las inscripciones que ya existían se mantienen. La dirección debe invitar a sus jugadores a la plantilla: cuando un jugador entra, sus inscripciones en las próximas sesiones pasan a ser de la plantilla, sin enviar correos de sesión.

### Quién dirige una campaña

La **dirección** la forman:

- quien creó la campaña, solo si la creó desde la web; quien la crea desde el panel (normalmente para otra persona) no forma parte de la dirección;
- todo director de la campaña que tenga cuenta. Los directores externos, sin cuenta, no dirigen ni reciben correos.

Los correos a la dirección respetan el interruptor **Notificar por email** de cada director; quien creó la campaña en la web los recibe siempre. Las cuentas desactivadas o anonimizadas no cuentan mientras lo estén. Los codirectores no ven el motivo de rechazo de moderación dirigido a quien creó la campaña. La dirección gestiona la plantilla y crea sesiones de la campaña desde la web. Quien dirige una campaña no puede entrar en su plantilla como jugador.

### Quién dirigió una sesión ya jugada

Una sesión sigue la dirección de su campaña hasta que se juega. Justo antes de cambiar esa dirección, o de borrar la campaña, sus sesiones **completadas** que aún la siguen guardan a quien la dirigía (#417). Las que quedan por jugar, y las que están en curso, siguen la nueva. Lo hace todo `PlayedSessionDirection`, en la misma transacción que el cambio.

- **Qué se guarda**: el enlace a la ficha de dirección, en `gametables_table_gm` con `source = kept`, y la marca `keeps_direction` en la sesión. Nunca una copia del nombre ni del contacto. La marca hace falta también cuando la campaña no tenía a nadie: dice que la sesión ya no hereda.
- **Qué es cambiar la dirección**: añadir a alguien, quitarlo o poner a otra persona en su fila. No lo es cambiar el orden, el papel, el título o si se enseña el nombre: eso sale igual en todas partes. En un director sin cuenta decide lo que está escrito, sin mirar mayúsculas, acentos ni espacios:
  - Mismo email: es la misma persona, aunque cambie el nombre.
  - Dos emails distintos: es la misma solo si coinciden el nombre y los apellidos.
  - Falta algún email: es la misma si coincide el nombre y los apellidos no se contradicen. Un apellido sin escribir no contradice a nadie.
- **Quien ocupa la fila de un director sin cuenta** hereda sus exclusiones, porque sin cuenta no se sabe si es otra persona o una errata corregida. Otra cuenta es otra persona seguro y no hereda ninguna.
- **Poner a otra persona en una fila** nunca escribe sobre la ficha de la primera, que comparten todas sus mesas y campañas: la nueva persona tiene la suya. `GameMasterService::update()` rechaza un cambio de cuenta.
- **El formulario de una campaña o de una mesa abierto en el panel mientras cambia su dirección** (#452, #458): no se guarda nada y se avisa de que hay que recargar. Lo hacen `RefusesDirectionChangedElsewhere` y `LoadedDirection`, con la campaña o la mesa bloqueada y antes de validar. Tras cada guardado el formulario se queda con lo guardado, así que guardar otra vez desde la misma página no avisa, no deshace nada y no crea fichas. Solo cuenta lo que ese guardado escribiría:
  - Directores propios de la campaña o de la mesa: quiénes son, en qué orden y lo que manda su fila, también si cambia desde otra mesa o campaña. El teléfono de quien tiene cuenta no cuenta, porque su fila no lo manda.
  - En una mesa, de los que vienen de la campaña: si están excluidos, y en los que guarda una sesión jugada, si se ve su nombre. Que la campaña añada, quite o corrija a alguien no avisa. Solo lo hace si en el formulario se ha cambiado la fila de alguien que ya no dirige la campaña, porque ese cambio se perdería.
  - Si la fila de un director propio se ha tocado en el formulario, cuenta cualquier cambio en su ficha, también los que no manda y el borrado de sus datos: esa fila puede pasar a ser de otra persona y llevarse lo que tenía escrito. Sin tocarla, borrar los datos de alguien no avisa, porque no se escribe nada suyo. Lo borrado no vuelve nunca, tampoco en una ficha nueva (`DirectorsErasedWithTheFormOpenTest`).
- **Si la dirección estaba mal puesta**: la casilla **Cambiar también las sesiones ya jugadas** del formulario de la campaña, desmarcada en cada guardado. Con ella, las completadas que aún siguen a la campaña toman la nueva dirección. Las que guardaron la suya en un cambio anterior no se tocan y se corrigen en su formulario, excluyendo a quien sobra y añadiendo a quien falta. La dirección de una campaña solo se cambia en el panel, así que en la web no hay casilla.
- **Excluidos y directores propios**: quien estaba excluido de la sesión sigue excluido, y un director propio sigue siéndolo. Nadie sale dos veces, tampoco con dos fichas (ver [Una persona con dos fichas de dirección](#una-persona-con-dos-fichas-de-dirección)).
- **En el formulario de la sesión**, las filas que vienen de la campaña no tienen papelera: se excluyen. Sí la tienen al vaciar **Campaña**, o si dejan la dirección de la campaña con el formulario abierto, y la sesión completada se queda solo con quien siga en el formulario (#453, #458). Se quita a quien estaba en él al abrirlo y ya no está: alguien que entró después en la dirección se conserva.
- **Reabrir una sesión completada**: la aplicación no lo permite. Si algo lo hiciera, lo que guardó un cambio de dirección se queda, y la que seguía a la campaña la sigue siguiendo.
- **Borrar la campaña y guardar la dirección** van en la misma transacción. Al borrar del todo la cuenta de quien la creó, solo si quien la borra usa una.
- **Una sesión completada que sale de su campaña** guarda la dirección, también si se completa en el mismo guardado. Si se mueve a otra campaña, sigue a la nueva, salvo que ya guardara la suya.

**Constar no es gestionar.** Son dos reglas de `GameTableModel`, y cada lectura usa la suya:

- **Quién la dirigió**: `effective_game_masters`, `loadedEffectiveGameMasters()`, `loadedMainGameMaster()`, `directedBy()` y `withDirector()`. Los propios y los que guardó la sesión. Si aún sigue a la campaña, los de la campaña.
- **Quién la gestiona ahora**: `managingGameMasters()`, `managedBy()` y `TableDirectionInterface`. Los propios y los que dirigen hoy la campaña.

| Qué | Regla |
|---|---|
| Página de la sesión, tarjetas y nombre del director en el calendario público | La dirigió |
| Memoria anual y logros | La dirigió |
| Participantes de un evento (sus encuestas y sus avisos, no los de la sesión) | La dirigió, como quien la jugó |
| Mesas dirigidas en el perfil, solo publicadas y con nombre público | La dirigió |
| Calendario personal, solo lo que ya enseña el calendario público | La dirigió |
| Datos personales: copia, borrado, bloqueos y plazo de conservación | La dirigió |
| Gestionar inscritos, y la guía de ayuda que lo explica | La gestiona |
| Avisos y correos de la sesión, a dónde llevan y el título de lo silenciado | La gestiona |
| Encuestas de la sesión: quién las prepara y ve sus resultados | La gestiona |
| "Mis mesas" | La gestiona |
| Información para los inscritos: leerla y cambiarla | La gestiona |
| Registros enlazables (reservas y otros módulos) | La gestiona |
| Plantilla, invitaciones, solicitudes y su conversación privada, crear sesiones, encuestas de la campaña | La dirección de la campaña de hoy (`CampaignDirectionInterface`) |
| Dirección de una campaña publicada, que leen los anuncios y otros módulos | La dirección de la campaña de hoy |
| A quién se pregunta en la encuesta de una sesión | Ninguna: solo a sus jugadores |
| Buscador y anuncios de mesas | Ninguna: no llevan directores |

Quien dejó la dirección consta en lo que dirigió, pero no lo gestiona, no recibe sus avisos y no gana acceso a una sesión sin publicar. Quien dirige ahora gestiona también las sesiones pasadas, sin constar en ellas: ya no salen en su perfil ni en su calendario personal. Todo lo que decida un permiso, un aviso o el acceso a algo privado usa la segunda. `DirectionRulesTest` falla si aparece un uso nuevo de la primera, para que alguien lo decida.

**Ocultar el nombre.** La ficha es la misma en todas partes. Quien dirige alguna mesa desde la web la cambia allí, como siempre. Si ya no dirige nada, la organización lo hace con **Nombre visible públicamente** en el formulario de la sesión.

### Una persona con dos fichas de dirección

La ficha de un director es por persona y papel, así que quien dirige una campaña y co-dirige una de sus sesiones tiene dos. En todo lo que dice quién dirige sale una sola vez: páginas, tarjetas, calendario, perfil, "Mis mesas", correos y actividad. Lo decide un solo sitio al leer, `DirectorsByPerson`, y las fichas se quedan como están.

- **Quién es la misma persona**: dos fichas de la misma cuenta, también si se borró del todo (`deleted_account_key`), o dos fichas sin cuenta con el mismo email, sin contar mayúsculas ni espacios. Nunca por el nombre. Una ficha con cuenta y otra sin ella no se juntan aunque coincida el email.
- **Papel**: el más alto. Si alguna es de director principal, sale como director principal, en el lugar de esa ficha y con su título.
- **Nombre**: si una de las dos lo oculta, queda oculto. Tampoco sale el título propio ni el id de la ficha que lo enseña, porque en otras páginas van junto al nombre. En su lugar sale el título del sistema de juego o el papel. Su perfil no enseña esa mesa o campaña, y no cuenta como `director` en la actividad.
- **Logros**: al volver a leer esa partida, el módulo de logros retira los reconocimientos dados y recibidos en ella por quien la dirigía con una ficha oculta. Es lo mismo que ya pasa al ocultar el nombre con una sola ficha.
- **Límite conocido**: si la campaña enseña a su directora y solo la ficha de la sesión la oculta, comparando las dos páginas se puede deducir quién es.
- **Correos**: uno, si alguna de las dos quiere avisos.
- **Exclusiones**: van ficha a ficha y se miran antes de juntar. Excluida de una sesión con una ficha, la persona sigue saliendo con la otra, tal como diga esa.
- **Memoria anual**: con cuenta cuenta una vez, como siempre. Sin cuenta cuentan las dos fichas, porque el email no se lee.
- **Formularios del panel y de la web**: enseñan las dos fichas, que es lo que se edita. La copia de los datos personales también.

En una mesa se usan `effective_game_masters` y `managingGameMasters()`, y en una campaña `CampaignModel::directors()`. La relación `gameMasters` da las fichas, no las personas.

### Acceso a la plantilla

Cada campaña define **Quién puede solicitar** (`roster_access`): **Cualquier cuenta** (por defecto) o **Solo socios**. La condición de socio se comprueba con el rol de socio configurado en el core, nunca por nombre de rol. Además:

- la campaña tiene que estar publicada y **abierta**: **Acepta nuevos jugadores** activado y estado Reclutando o Activa. En pausa, completada o cancelada cuenta como cerrada para solicitudes y para inscripciones sueltas;
- el máximo de jugadores de la campaña (vacío = sin límite) limita la plantilla: con la plantilla llena no se puede aceptar ni invitar a nadie, y no puede bajarse por debajo de la plantilla actual;
- una campaña completada o cancelada ya no cambia su plantilla, aunque la dirección puede quitar jugadores.

Se entra de tres formas:

1. **Solicitud.** Desde la ficha de la campaña, con sesión iniciada y un mensaje opcional (hasta 500 caracteres); se puede retirar mientras esté pendiente. Hay un límite de 5 solicitudes por minuto y 20 por hora y usuario. La dirección la acepta o la rechaza (con un motivo opcional) desde la página de plantilla o desde el panel. Mientras está pendiente, las dos partes pueden escribirse sin decidir: ver [Mensajes de una solicitud](#mensajes-de-una-solicitud).
2. **Invitación.** La dirección invita por email a cualquier persona, tenga cuenta o no, y la persona entra al aceptar la invitación con una cuenta de ese email. Las cuentas que ya existen también tienen que aceptar: nadie entra en la plantilla sin pulsar **Aceptar**. Ver [Invitaciones](#invitaciones).
3. **Aceptar una solicitud.**

La dirección puede invitar o aceptar mientras la campaña está cerrada a nuevos jugadores o en pausa (no una vez completada o cancelada); solo las solicitudes necesitan una campaña abierta. Las cuentas anonimizadas no cuentan para el límite, no se inscriben, no reciben correos y sus solicitudes pendientes no se muestran.

### Invitaciones

- **Invitar.** Desde la página de plantilla o desde la pestaña **Invitaciones** del panel, la dirección escribe el email y marca la casilla «Confirmo que esta persona me ha dado permiso para usar su email para invitarla a la campaña.», obligatoria. La casilla es una declaración de quien invita, no el consentimiento de la persona invitada. La respuesta es siempre «Invitación enviada a {email}.», tenga cuenta o no, así que el formulario no sirve para averiguar qué emails tienen cuenta. Solo se responde otra cosa si la campaña no está disponible, ha terminado o tiene la plantilla completa, si ese email es de alguien que ya está en la plantilla o dirige la campaña, y cuando se superan los límites de envío. El email se guarda en minúsculas y sin espacios. Hay un límite de 20 invitaciones y reenvíos por minuto y usuario.
- **El correo.** Dice quién invita (con su nombre público, o "La dirección de la campaña" si no lo tiene o lo oculta) y a qué campaña (con enlace a su ficha), lleva el botón **Ver invitación**, explica cómo rechazar, indica la caducidad e incluye el aviso de protección de datos (ver [Aviso legal del correo](#aviso-legal-del-correo)). No depende de los ajustes de avisos. Si el email es de una cuenta activa, se envía a la cuenta en la categoría optativa «Novedades de mis campañas» (la invitación sigue en Ajustes de la cuenta aunque la desactive); a cualquier otro email, siempre.
- **La página del enlace** (`/campanas/invitaciones/{token}`) no pide sesión y no se indexa. Muestra un estado según quién la abre:
  - **sin sesión:** la campaña, quién invita, el email que hay que usar y los botones **Iniciar sesión** y **Crear cuenta**, que vuelven a la invitación al terminar;
  - **con la cuenta de ese email** (sin distinguir mayúsculas): **Aceptar** y **Rechazar**;
  - **con una cuenta que debe verificar su email:** solo **Rechazar** y el aviso «Verifica tu email para aceptar.», con un enlace a la verificación que vuelve a la invitación al verificar;
  - **con otra cuenta:** «Esta invitación es para otro email», sin decir cuál, y **Cerrar sesión**, que cierra la sesión como el menú de la web (antes da de baja este navegador de las notificaciones push) y vuelve a la invitación;
  - **recién rechazada:** «Invitación rechazada»;
  - **caducada, usada, cancelada o inexistente:** un único mensaje genérico, «Invitación no válida».

  Hay un límite de 30 visitas por minuto y conexión.
- **Aceptar** es siempre un clic explícito de una cuenta con el email invitado; registrarse no cuenta como aceptar. Si el sitio exige verificación de email, la cuenta verifica antes; si no la exige, basta el enlace, que prueba que la persona controla ese buzón. Aceptar sigue las mismas reglas y correos que la entrada por la dirección (sesiones, correo de entrada, solicitud pendiente dada por aceptada), salta **Solo socios** y avisa a la dirección («{nombre} ha aceptado tu invitación», interruptor `invitation_accepted`).
- **Rechazar** solo necesita el enlace, sin cuenta y con confirmación (nunca con solo abrir el enlace): la invitación y el email se borran en el acto y la dirección no recibe aviso. El registro de correos del core conserva el envío durante su plazo.
- **Pestaña de Ajustes de la cuenta.** La subpestaña **Invitaciones** de **Mesas**, con un contador, lista las invitaciones pendientes del email de la cuenta (también las enviadas antes de registrarse) con **Aceptar** y **Rechazar**. Solo aparece si el email de la cuenta está verificado y hay al menos una invitación pendiente; el servidor comprueba las dos cosas en cada acción, aunque se fuerce la petición.
- **Lista de la dirección.** La página de plantilla y la pestaña **Invitaciones** del panel muestran las invitaciones pendientes con el email, quién invitó, los envíos y la caducidad, con **Reenviar** y **Cancelar** (cancelar la borra). Reenviar manda un enlace nuevo (el anterior deja de valer) y no alarga la caducidad. Si hay más invitaciones pendientes que plazas libres, avisa: «Hay más invitaciones pendientes que plazas libres; entrará quien acepte primero.».
- **Límites** por campaña y email, entre todas las invitaciones (cancelar y volver a invitar no reinicia la cuenta): como máximo 3 envíos en 30 días, al menos 24 horas entre dos envíos y 30 días sin poder invitar tras un rechazo. Cancelar no bloquea, pero sus envíos cuentan.
- **Plazas.** Una invitación no reserva plaza: el máximo de jugadores se comprueba al invitar y al aceptar. Si la plantilla está completa al aceptar, la invitación sigue pendiente hasta caducar, por si se libera una plaza.
- **Conservación.** Una invitación caduca a los 14 días de crearse y se borra al aceptarla, rechazarla, cancelarla o caducar, y también cuando la campaña ha terminado o no está ni aprobada ni publicada. Una invitación pertenece a la campaña: sigue valiendo aunque quien la envió deje la dirección o borre su cuenta. Para los límites queda un registro de envíos sin el email en claro (un HMAC de la campaña y el email con la clave de la aplicación), que se borra a los 30 días. La limpieza la hace cada día `game-tables:prune-campaign-invitations`.

#### Aviso legal del correo

El bloque de protección de datos del correo de invitación (finalidad, legitimación, origen, conservación y derechos) se edita en el core, en **Páginas legales → Avisos en correos**, con una vista previa del correo. Los huecos `:inviter`, `:campaign`, `:site` y `:days` se rellenan solos; un texto vacío vuelve al texto por defecto del módulo. El responsable y sus contactos salen siempre de la pestaña **Datos de la asociación** de **Páginas legales** (con el nombre del sitio si el nombre legal está vacío), y el resto del correo no se edita. Detrás del bloque, una línea fija dice que el registro de correos del core guarda el envío, con el plazo de **Privacidad** leído al enviarlo. Si el texto propio de un sitio conserva la promesa de borrar el email al instante, que llevaba la plantilla hasta la 2.59.0, la ayuda del bloque lo avisa. La última línea enlaza la política de privacidad si está publicada al enviarlo. Si no lo está, o no se puede comprobar, dice quién más recibe los datos, los derechos que faltan, cómo pedirlos y dónde reclamar (`PrivacyPolicyLink`). Sin email en los datos de la asociación, el contacto es el de **Nosotros**. Sin ninguno de los dos se enlaza esa página, si tiene teléfono, dirección o redes. La política de privacidad del sitio debe recoger esta finalidad.

La pestaña de Ajustes de la cuenta que se oculta y el aviso editable usan el core `^3.14`, la versión mínima que exige el módulo.

### Páginas de la web

- **Invitación** (`/campanas/invitaciones/{token}`): la página del enlace del correo (ver [Invitaciones](#invitaciones)).
- **Ficha de la campaña**: la caja de unirse muestra el estado de cada persona (invitada, con solicitud pendiente, de la plantilla, campaña completa o cerrada, solo socios o dirección). La plantilla puede **Salir de la campaña** con confirmación.
- **Mis campañas** (`/campanas/mis-campanas`): además de los borradores, lista las campañas aprobadas o publicadas que la persona dirige, también las completadas o canceladas (sin **Añadir sesión**), con el número de solicitudes pendientes y los accesos **Plantilla** y **Añadir sesión**.
- **Plantilla** (`/campanas/mis-campanas/{id}/plantilla`): ajustes (acepta jugadores nuevos, quién puede solicitar y máximo de jugadores; no devuelven la campaña a revisión), solicitudes pendientes, el formulario para invitar, las invitaciones pendientes y la lista de jugadores con una ficha por sesión próxima (va, no va, en espera). El resto de la ficha de una campaña publicada solo se edita en el panel.

### Inscripción al publicar una sesión

Una **sesión de campaña** es cualquier mesa con campaña, sea cual sea su tipo. Cuando queda publicada y admite inscripciones, la plantilla se inscribe sola: por aprobación en la revisión, por publicación directa o desde el panel (el interruptor, el estado o la acción **Publicar**, que pasa por el mismo servicio). No se inscribe al crear el borrador.

- Las inscripciones de la plantilla son de jugador y quedan **confirmadas**, sin pasar por las reglas de la mesa (tipo de inscripción, solo socios o confirmación manual). Cada persona recibe un solo correo de sesión programada.
- **Entrada tardía.** Quien entra en la plantilla cuando ya hay sesiones publicadas se inscribe en las que siguen admitiendo inscripciones; si una sesión ya está llena de gente de fuera, pasa a su lista de espera con prioridad de plantilla. El correo de entrada lista solo las sesiones en las que quedó inscrito.
- **Publicar otra vez** (despublicar y volver a publicar, o un cambio entre Completa y Programada) no crea una segunda fila ni manda un segundo correo. La sincronización solo añade a quien no tiene inscripción y reactiva las canceladas por salir de la plantilla; nunca toca las canceladas por una baja de esa sesión, ni las rechazadas, de no presentados o caducadas. El mismo criterio vale cuando alguien vuelve a apuntarse a una sesión: el camino de la plantilla no deshace una decisión de la organización.
- **Aforo.** La plantilla siempre cabe: una sesión nueva toma por defecto el máximo de la campaña (o el tamaño de la plantilla, si es mayor) y el servidor rechaza un máximo de jugadores menor que la plantilla al crear, editar o publicar, también desde el panel. Las inscripciones que añade el personal desde el panel pueden superar lo que necesita la plantilla.

### Bajas de una sesión y salidas

- **Baja de una sola sesión** («No puedo ir a esta sesión», con el enlace de cancelación del correo, o marcada por la dirección en la ficha de la plantilla). La persona sigue en la plantilla y en las demás sesiones, y la sincronización no la vuelve a inscribir en esa sesión, ni aunque salga de la campaña y vuelva a entrar o la sesión se despublique y se publique de nuevo. Puede **Volver a apuntarse** mientras haya sitio y las inscripciones sigan abiertas, sin pasar por las reglas de la mesa. La dirección puede marcar una ausencia hasta que empiece la sesión y quitarla mientras admita inscripciones. La baja que hace la propia persona usa los correos de cancelación que ya existían, con sus ajustes. La que marca la dirección (o la organización con **Cancelar inscripción** en el panel) le envía «Ausencia anotada: (sesión)», que le dice que sigue en la campaña y cómo volver a apuntarse desde la página de la sesión.
- **Salir de la campaña.** La persona pierde sus plazas en todas las sesiones próximas que no han empezado, publicadas o no, y no recibe correo. Las sesiones pasadas no se tocan. Si la dirección la quita, sí recibe un correo (no uno por sesión). Las plazas que se liberan se anuncian como cualquier promoción de la lista de espera.
- **Plaza liberada.** En una campaña abierta queda para inscripciones sueltas o la lista de espera, como cualquier baja; en una cerrada queda vacía.

### Campañas cerradas y abiertas

- **Cerrada** (sin nuevos jugadores, en pausa, completada o cancelada): solo se inscribe la plantilla. El resto ve «Solo para la plantilla de la campaña» con un enlace a la campaña, no se le ofrece el formulario de invitado y el servidor rechaza las dos vías. El personal puede saltarse esta regla al inscribir desde el panel.
- **Abierta**: se puede ir a una sesión con las reglas normales de la mesa (invitados, aprobación, lista de espera), lo que no hace entrar en la plantilla. La ficha de la sesión enlaza a «Solicita unirte».

### Panel

La ficha de la campaña tiene tres pestañas de relación, **Plantilla** (quitar jugadores), **Invitaciones** (invitar, reenviar y cancelar; ver [Invitaciones](#invitaciones)) y **Solicitudes** (aceptar y rechazar), con las mismas reglas, correos y servicio que la web. Se ven y se usan con el permiso de edición de campañas (`campaigns.update`); no hace falta ningún permiso de usuarios del core. **Quién puede solicitar** está en la pestaña **Progreso**, junto al máximo de jugadores, y **Acepta nuevos jugadores** en **Publicación**.

### Correos de las plantillas

Nueve correos. El de invitación se envía siempre, porque es la invitación misma; los otros ocho tienen su interruptor en **Notificaciones de campañas** (todos activados por defecto):

| Interruptor | Correo | Destinatarios |
|-------------|--------|---------------|
| `session_scheduled` | Sesión programada | Cada persona de la plantilla al publicarse una sesión (con variante si queda en la lista de espera) |
| `join_request_received` | Solicitud recibida | Dirección |
| `join_request_accepted` | Solicitud aceptada | Quien la envió, con las sesiones en las que queda inscrito |
| `join_request_rejected` | Solicitud rechazada | Quien la envió, con el motivo si lo hay |
| — | Invitación a la campaña | El email invitado, al invitar y en cada reenvío |
| `roster_added` | Añadido a la plantilla | La persona añadida (también al aceptar una invitación), con sus sesiones |
| `invitation_accepted` | Invitación aceptada | Dirección |
| `roster_removed` | Quitado de la plantilla | La persona quitada |
| `player_left` | Salida de la plantilla | Dirección |

Los textos que escriben las personas (mensaje de la solicitud, motivo del rechazo, nombres) se muestran tal cual en el correo, nunca como formato.

## Verificación de email

Con **Requerir verificación de email** activado en el core, el servidor cierra a las cuentas que deben verificar su email (sin verificar y creadas desde la fecha de corte del core) todas las rutas con sesión del módulo: inscribirse y cancelar la inscripción, y crear, editar, enviar a revisión o borrar mesas y campañas desde la web. Las visitas van a la página de aviso de verificación y las peticiones JSON reciben un 403. El módulo no cambia esas reglas; la interfaz las anticipa con `useVerificationGate()` del core (`auth.user.mustVerifyEmail`):

- **Botón de inscripción** de la página de la mesa: si la cuenta podría inscribirse o cancelar su inscripción, el botón se muestra desactivado con el motivo («Para inscribirte, verifica tu email.» o «Para cancelar tu inscripción, verifica tu email.») y el enlace «Ver cómo →» al aviso; el diálogo de rol no llega a abrirse. Si el botón ya estaba desactivado por otro motivo (inscripciones cerradas, sin plazas), se muestra como antes.
- **Crear mesa** en la página del evento y **crear mesa o campaña** en las pestañas de Ajustes de la cuenta: desactivados con su motivo y el enlace al aviso (en Ajustes de la cuenta, el motivo se muestra una vez por pestaña).
- **Editar** un borrador desde Ajustes de la cuenta: desactivado; la lista de borradores muestra una vez «Para editar, verifica tu email.» con el enlace al aviso.
- Los formularios de creación y edición, **Mis mesas** y **Mis campañas** no llegan a mostrarse a esas cuentas: el servidor las lleva al aviso. Si una inscripción se envía igualmente (por ejemplo, porque el estado cambió en otra pestaña), la página termina en el aviso sin mostrar error ni mensaje de éxito.

Los invitados (inscripción sin cuenta y cancelación con el enlace del correo), las cuentas verificadas, las creadas antes de la fecha de corte y todas cuando el ajuste está desactivado ven y usan el módulo como antes.

## Panel de administración

| Grupo | Elemento | Contenido |
|-------|----------|-----------|
| Actividades | Mesas | Formulario por pestañas (información básica, dirección, horario y ubicación, capacidad y requisitos, contenido y seguridad, inscripciones, publicación), participantes y moderación |
| Actividades | Campañas (debajo de **Mesas**) | Campañas, sus directores y publicación, y las pestañas **Plantilla** y **Solicitudes** (ver [Plantillas de campaña](#plantillas-de-campaña)) |
| Catálogos | Sistemas de juego | Sistemas con su editorial |
| Catálogos | Editoriales | Editoriales de los sistemas de juego (también se crean desde el formulario de sistemas) |
| Catálogos | Avisos de contenido | Catálogo de avisos con severidad |
| Sistema → Configuración | Mesas | Configuración del módulo (permiso `gametables.settings`) |

Los grupos son los del core (core ≥ 3.43): el módulo no crea grupos propios. **Campañas** es una entrada hija de **Mesas** y sale debajo al abrir una de las dos.

Widget del dashboard: `PendingModerationWidget` (mesas y campañas pendientes de revisión). El escritorio solo lo muestra si hay alguna. Con él ya abierto, las peticiones siguientes comprueban solo el permiso de moderar: si alguien modera lo último entretanto, la tabla queda vacía.

## Web pública

### Rutas

| Método | Ruta | Nombre | Acceso |
|--------|------|--------|--------|
| `GET` | `/mesas` | `gametables.index` | Público |
| `GET` | `/mesas/calendario` | `gametables.calendar` | Público |
| `GET` | `/mesas/{slug}` | `gametables.show` | Público |
| `POST` | `/mesas/{gameTable}/inscripcion` | `gametables.register` | Usuarios autenticados |
| `DELETE` | `/mesas/{gameTable}/inscripcion` | `gametables.cancel` | Usuarios autenticados |
| `POST` | `/mesas/{gameTable}/inscripcion-invitado` | `gametables.register-guest` | Público |
| `GET` | `/mesas/confirmar/{token}` | `gametables.confirm-guest` | Invitados con enlace |
| `POST` | `/mesas/confirmar/{token}` | `gametables.confirm-guest.store` | Invitados con enlace |
| `GET` | `/mesas/cancelar/{token}` | `gametables.cancel-confirmation` | Invitados con enlace |
| `DELETE` | `/mesas/cancelar/{token}` | `gametables.cancel-by-token` | Invitados con enlace |
| `GET` / `POST` | `/mesas/crear` | `gametables.create` / `gametables.store` | Usuarios autenticados |
| `GET` | `/mesas/mis-mesas` | `gametables.my-tables` | Usuarios autenticados |
| `GET` | `/mesas/mis-mesas/{gameTable}/editar` | `gametables.edit` | Autor |
| `PUT` / `DELETE` | `/mesas/mis-mesas/{gameTable}` | `gametables.update` / `gametables.destroy` | Autor |
| `POST` | `/mesas/mis-mesas/{gameTable}/enviar-revision` | `gametables.submit-review` | Autor |
| `GET` / `PUT` | `/mesas/mis-mesas/{gameTable}/informacion-inscritos` | `gametables.participant-information.edit` / `gametables.participant-information.update` | Autor y directores de una mesa suelta (ver [Información para los inscritos](#información-para-los-inscritos)) |
| `GET` | `/mesas/mis-mesas/{gameTable}/inscritos` | `gametables.registrations` | Directores de la mesa con la gestión delegada |
| `POST` | `/mesas/mis-mesas/{gameTable}/inscritos/{participantId}/aprobar` y `…/rechazar` | `gametables.registrations.approve` / `gametables.registrations.reject` | Igual que la anterior |
| `GET` | `/campanas` | `campaigns.index` | Público |
| `GET` | `/campanas/{slug}` | `campaigns.show` | Público |
| `GET` / `POST` | `/campanas/crear` | `campaigns.frontend-create` / `campaigns.frontend-store` | Usuarios autenticados |
| `GET` | `/campanas/mis-campanas` | `campaigns.my-campaigns` | Usuarios autenticados |
| `GET` | `/campanas/mis-campanas/{id}/editar` | `campaigns.frontend-edit` | Autor |
| `PUT` / `DELETE` | `/campanas/mis-campanas/{id}` | `campaigns.frontend-update` / `campaigns.frontend-destroy` | Autor |
| `POST` | `/campanas/mis-campanas/{id}/enviar-revision` | `campaigns.submit-review` | Autor |
| `GET` / `PUT` | `/campanas/mis-campanas/{id}/informacion-inscritos` | `campaigns.participant-information.edit` / `campaigns.participant-information.update` | Dirección |
| `GET` | `/campanas/mis-campanas/{id}/plantilla` | `campaigns.roster` | Dirección |
| `PUT` | `/campanas/mis-campanas/{id}/plantilla/ajustes` | `campaigns.roster.settings` | Dirección |
| `DELETE` | `/campanas/mis-campanas/{id}/plantilla/jugadores/{userId}` | `campaigns.roster.remove` | Dirección |
| `POST` | `/campanas/mis-campanas/{id}/plantilla/invitaciones` | `campaigns.roster.invite` | Dirección |
| `POST` / `DELETE` | `/campanas/mis-campanas/{id}/plantilla/invitaciones/{invitationId}[/reenviar]` | `campaigns.roster.invitation.resend` / `campaigns.roster.invitation.cancel` | Dirección |
| `POST` | `/campanas/mis-campanas/{id}/plantilla/solicitudes/{requestId}/aceptar` / `rechazar` | `campaigns.roster.accept` / `campaigns.roster.reject` | Dirección |
| `POST` | `/campanas/mis-campanas/{id}/plantilla/ausencias` | `campaigns.roster.absence` | Dirección |
| `POST` / `DELETE` | `/campanas/{slug}/solicitud` | `campaigns.join.request` / `campaigns.join.withdraw` | Usuarios autenticados |
| `DELETE` | `/campanas/{slug}/plantilla` | `campaigns.leave` | Plantilla |
| `GET` | `/campanas/invitaciones/{token}` | `campaigns.invitation.show` | Con el enlace |
| `GET` | `/campanas/invitaciones/{token}/iniciar-sesion` / `crear-cuenta` / `verificar` | `campaigns.invitation.login` / `campaigns.invitation.register` / `campaigns.invitation.verify` | Con el enlace |
| `POST` | `/campanas/invitaciones/{token}/aceptar` | `campaigns.invitation.accept` | La cuenta del email invitado |
| `POST` | `/campanas/invitaciones/{token}/rechazar` | `campaigns.invitation.reject` | Con el enlace |
| `POST` | `/campanas/invitaciones/perfil/{invitationId}/aceptar` / `rechazar` | `campaigns.invitation.profile-accept` / `campaigns.invitation.profile-reject` | La cuenta del email invitado, verificada |

`{gameTable}` es el slug de la mesa; en las rutas de **Mis mesas** (`/mesas/mis-mesas/…`) también vale su id, la forma que llevan los correos de rechazo enviados antes de la versión 2.8.0 (los nuevos enlazan por slug). En las rutas de **Mis campañas**, `{id}` es el id de la campaña. El módulo no tiene API: el número de mesas de un evento llega a su página como prop de Inertia (`gameTableCount`). `gametables.index`, `gametables.calendar` y `campaigns.index` aparecen entre las páginas que se pueden enlazar desde el editor de menús.

### Páginas

| Página | Ruta |
|--------|------|
| `GameTables/Index` | `/mesas` |
| `GameTables/Calendar` | `/mesas/calendario` |
| `GameTables/Show` | `/mesas/{slug}` |
| `GameTables/CancelRegistration` | `/mesas/cancelar/{token}` |
| `GameTables/Create`, `GameTables/CreateNotEligible` | `/mesas/crear` |
| `GameTables/Edit` | `/mesas/mis-mesas/{gameTable}/editar` |
| `GameTables/MyTables` | `/mesas/mis-mesas` |
| `GameTables/Registrations` | `/mesas/mis-mesas/{gameTable}/inscritos` |
| `Campaigns/Index` | `/campanas` |
| `Campaigns/Show` | `/campanas/{slug}` |
| `Campaigns/Create`, `Campaigns/CreateNotEligible` | `/campanas/crear` |
| `Campaigns/Edit` | `/campanas/mis-campanas/{id}/editar` |
| `Campaigns/MyCampaigns` | `/campanas/mis-campanas` |
| `Campaigns/Roster` | `/campanas/mis-campanas/{id}/plantilla` |
| `Campaigns/Invitation` | `/campanas/invitaciones/{token}` |

### Componentes

| Componente | Descripción |
|------------|-------------|
| `GameTableCard`, `GameTableCardSkeleton` | Tarjeta de mesa y su esqueleto de carga |
| `GameTableFilters` | Filtros del listado |
| `RegistrationButton` | Inscripción con selección de rol (slot `game-table-registration`) |
| `RegistrationStatus` | Estado de la inscripción del usuario |
| `GuestRegistrationModal` | Inscripción de invitados |
| `StatusBadge`, `FormatBadge`, `ContentWarningBadge`, `SafetyToolBadge` | Insignias |
| `GameMasterSection` | Directores de juego |
| `FormTabs` | Pestañas de los formularios de creación |
| `EventTablesLink` | Enlace a las mesas del evento (slot `event-detail-actions`) |
| `EventCreateTableButton` | Botón «crear mesa» en la página del evento (slot `event-detail-actions`) |
| `profile/*` | Pestañas de Ajustes de la cuenta: Mesas, Mis mesas, Campañas e Invitaciones (slot `profile-sections`) |
| `VerificationBlockedButton` | Acción desactivada con su motivo mientras la cuenta debe verificar su email (ver [Verificación de email](#verificación-de-email)) |

### Qué nombre se enseña

El nombre de la cuenta (`users.name`), que suele ser el nombre y los apellidos reales, es solo para el equipo (game-tables#437, que sustituye lo decidido en game-tables#283). `AccountPublicName` decide los nombres en el servidor, y quien quiere el del equipo tiene que pedirlo con `forTheTeam()`:

| Dónde | Con nombre público | Sin nombre público |
|---|---|---|
| Fichas, tarjetas, calendario e `.ics` de quien dirige | El nombre público, si eligió mostrarlo | Su título o su papel, como si lo ocultara |
| **Gestionar inscritos**, plantilla, solicitudes, conversaciones y avisos a la dirección | El nombre público | "Participante sin nombre público" |
| Invitaciones a una campaña (correo, campana, página del enlace, perfil y plantilla) | El nombre público, si no lo oculta como director | "La dirección de la campaña" |
| Panel y avisos a quien modera | El nombre de la cuenta | El nombre de la cuenta |
| Saludo de los correos a la propia persona | El nombre de la cuenta | El nombre de la cuenta |

- `gametables_game_masters` guarda en `first_name` y `last_name` una copia del nombre de la cuenta en las mesas creadas desde la web. Solo nombran a quien no tiene cuenta: con cuenta no se enseñan nunca, tampoco si está dada de baja.
- `gametables_campaign_invitations.inviter_name` guarda el nombre que se vio al invitar. Solo lo lee el panel.
- `AccountNameNeverShownTest` recorre estas salidas y falla si vuelve a salir el nombre de la cuenta.

## Correos

| Momento | Destinatarios |
|---------|---------------|
| Inscripción (usuario o invitado) | Participante; directores y email de la mesa si **Notificaciones** lo permite |
| Inscripción de invitado sin confirmar | Invitado, con el enlace para confirmar el email (y el plazo, si reserva plaza); los avisos de inscripción a la organización salen al confirmar el invitado, no al inscribirse |
| Inscripción de invitado caducada | Invitado, solo si la inscripción retenía plaza |
| Confirmación o rechazo de la inscripción | Participante (el rechazo incluye el motivo, si se escribió) |
| Cancelación de la inscripción por el participante | Participante; directores y email de la mesa si **Notificaciones** lo permite |
| Cancelación de la inscripción por la organización (panel) | Participante, con su propio correo (a un jugador de la plantilla, el de ausencia a esa sesión, igual que cuando la dirección la marca); los directores y el email de la mesa no reciben el aviso de cancelación (sí el de promoción si alguien sale de la lista de espera) |
| Promoción desde la lista de espera | Participante siempre; directores y email de la mesa si **Notificaciones** lo permite; en las mesas con confirmación manual indican que la inscripción queda pendiente (a los directores de una mesa con la gestión delegada, con un enlace a **Gestionar inscritos**) |
| Cancelación de la mesa | Participantes |
| Recordatorio antes de la mesa | Participantes confirmados (con cuenta o con el email confirmado), una vez, las horas configuradas antes del inicio; desactivado por defecto (`game-tables:send-reminders`, cada hora) |
| Sesión de campaña programada | Plantilla (ver [Correos de las plantillas](#correos-de-las-plantillas)) |
| Solicitud de entrada recibida, aceptada o rechazada | Dirección (recibida) o quien la envió (aceptada y rechazada) |
| Invitación a una campaña | El email invitado, siempre (ver [Invitaciones](#invitaciones)) |
| Invitación aceptada | Dirección |
| Añadido o quitado de la plantilla | La persona afectada |
| Salida de la plantilla, también al darse de baja de la web | Dirección |
| Alguien que dirige se da de baja de la web, o se desactiva su cuenta | Quien puede moderar mesas o campañas |
| Mesa o campaña enviada a revisión | Usuarios con rol `admin` o `editor` |
| Mesa o campaña aprobada o rechazada | Autor (el rechazo incluye el motivo y el enlace para editarla) |

Lo que escriben las personas (nombres, títulos de mesas, campañas y sesiones, ubicaciones, motivos, notas y mensajes) sale como texto en todos los correos: un `[texto](https://…)`, un `*` o un `<b>` no cambian el formato ni meten enlaces. En la parte de texto plano sale tal como se escribió, sin barras invertidas (`LiteralMailLine` del core).

### Contenido de los correos

Los correos a quien participa se cambian desde **Sistema → Configuración → Contenido de los correos** del core (core ≥ 3.111), con el permiso para editar el contenido de los correos. Un correo sin personalizar sale igual que antes. El saludo, las líneas con los datos de la mesa (título, fecha, ubicación, estado, motivo del rechazo) y el enlace de un invitado para cancelar siempre salen; el botón **Ver mesa** no cambia.

| Clave | Correo | Clases | Marcadores | Botones extra |
|-------|--------|--------|------------|---------------|
| `game-tables.registration` | Inscripción en una mesa | `RegistrationConfirmation` y `GuestRegistrationConfirmation` | `name`, `site`, `table`, `date`, `location`, `role`, `status`, `table_url` | Sí |
| `game-tables.participant_confirmed` | Inscripción confirmada | `ParticipantConfirmedNotification` | `name`, `site`, `table`, `date`, `location`, `table_url` | Sí |
| `game-tables.table_reminder` | Recordatorio de la mesa | `TableReminderNotification` | `name`, `site`, `table`, `date`, `location`, `table_url` | Sí |
| `game-tables.campaign_session_scheduled` | Nueva sesión de campaña | `CampaignSessionScheduledNotification` | `name`, `site`, `campaign`, `session`, `date`, `location`, `session_url` | Sí |
| `game-tables.waiting_list_promotion` | Plaza disponible | `WaitingListPromotionNotification` | `name`, `site`, `table`, `date`, `location`, `table_url` | Sí |
| `game-tables.table_cancelled` | Mesa cancelada | `TableCancelledNotification` | `name`, `site`, `table`, `date`, `location` | No (solo texto) |
| `game-tables.participant_rejected` | Inscripción rechazada | `ParticipantRejectedNotification` | `name`, `site`, `table`, `date`, `location`, `reason` | No (solo texto) |

- Huecos de todos: asunto, texto de la asociación y despedida. El botón principal no se puede cambiar.
- El texto de la asociación va tras los datos de la mesa (y la información para los inscritos) y antes de los botones. Solo en **Nueva sesión de campaña** sustituye a una línea del módulo, la de cómo darse de baja de una sesión; en los demás, por defecto está vacío y solo añade.
- La despedida por defecto es la última línea de cada correo («¡Nos vemos en la partida!», «Esperamos verte en futuras partidas»…); en **Inscripción en una mesa** solo sale hoy a quien tiene plaza con cuenta, y la personalizada sale a todas las versiones. Las líneas que dicen si la plaza ya está confirmada no son despedida: siempre salen.
- Una personalización vale para quien tiene cuenta y para los invitados: los dos reciben el mismo correo. `location` puede llegar vacío (mesas sin ubicación), `reason` también (rechazo sin motivo) y `name` en el recordatorio de un invitado antiguo sin nombre. `status` es «Inscripción confirmada», «En lista de espera» o «Inscripción recibida»; el asunto por defecto, `{{status}}: {{table}}`, dice lo mismo que el de siempre.
- La vista previa usa una mesa de ejemplo a una semana de hoy a las 18:00 en la zona de visualización, con una versión por cada variante (con cuenta y plaza, en lista de espera, pendiente, invitado; con plaza o en espera en las sesiones; plaza confirmada o pendiente en la plaza disponible).
- Los avisos a la dirección y los de moderación no son editables. La invitación a una campaña sigue con su aviso legal editable (`game-tables.campaign_invitation`).

### Información para los inscritos

Cada mesa suelta y cada campaña tiene un texto con enlaces, **Información para los inscritos** (columna `participant_information`, hasta 1.000 caracteres; core ≥ 3.111): qué traer, cómo llegar, el canal de voz. Una sesión de campaña no tiene el suyo: usa el de su campaña.

- **Quién lo cambia**: en el panel, quien edita la mesa o la campaña (pestañas **Inscripciones** y **Progreso**; el campo no sale en las sesiones). En la web, desde **Mis mesas**, **Mis campañas** o la ficha, en cualquier momento (borrador, en revisión o publicada): quien creó la mesa en la web (`created_by` con `frontend_creation_status`, como cuenta `CampaignDirection` en las campañas) y quien la dirige; en una campaña, su dirección. Solo se guarda ese campo, así que nunca vuelve a revisión ni toca el bloqueo de autor del resto de la ficha. El panel solo escribe el texto si se cambió en el formulario: un cambio hecho desde la web con la ficha abierta en el panel no se pisa. Cada cambio queda en el log tras el commit (`Participant information changed`, con `actor_id` y el id de la mesa o la campaña, nunca el texto), y nada mientras se impersona. Guardar solo este campo no anuncia cambios de publicación ni refresca el buscador.
- **Quién lo ve en la página** (las páginas que lo llevan se envían con `Cache-Control: no-store, private`): en una mesa, quien tiene plaza confirmada o está en lista de espera, quien la dirige y su autor; en una sesión, además, la plantilla y la dirección de la campaña; en una campaña, su plantilla y su dirección. Nadie más recibe las líneas (ni visitantes, ni otros socios, ni una inscripción pendiente, cancelada o rechazada).
- **En los correos**: inscripción (también de invitado), inscripción confirmada, recordatorio, nueva sesión de campaña y plaza disponible, como el bloque destacado del core, antes del texto de la asociación. Igual que en la página, solo a quien tiene plaza o está en lista de espera: la inscripción pendiente y la plaza disponible que queda pendiente de la dirección no lo llevan. Se lee al montar el correo en el worker, así que un recordatorio lleva el texto vigente; si no se puede leer, el correo sale sin el bloque. La cancelación y el rechazo no lo llevan.

## Eventos de dominio

| Evento | Cuándo |
|--------|--------|
| `GameTableCreated` | Se crea una mesa |
| `GameTablePublished` | Se publica una mesa |
| `GameTableCancelled` | Se cancela una mesa |
| `GameTableCompleted` | Se completa una mesa |
| `GameTableSubmittedForReview` | Una mesa creada desde la web se envía a revisión |
| `GameTableModerationApproved` | Se aprueba una mesa en moderación |
| `GameTableModerationRejected` | Se rechaza una mesa en moderación |
| `CampaignSubmittedForReview` | Una campaña creada desde la web se envía a revisión |
| `CampaignModerationApproved` | Se aprueba una campaña en moderación |
| `CampaignModerationRejected` | Se rechaza una campaña en moderación |
| `ParticipantRegistered` | Un usuario se inscribe |
| `GuestRegistered` | Un invitado se inscribe |
| `ParticipantConfirmed` | Se confirma una inscripción |
| `ParticipantRejected` | Se rechaza una inscripción |
| `ParticipantCancelled` | Se cancela una inscripción (`byOrganization` cuando la cancela la organización desde el panel, `accountGone` cuando la cuenta ya no está) |
| `ParticipantPromotedFromWaitingList` | Un participante sale de la lista de espera |
| `CampaignJoinRequested`, `CampaignJoinRequestAccepted`, `CampaignJoinRequestRejected` | Se envía, se acepta o se rechaza una solicitud de entrada |
| `CampaignRosterMemberAdded`, `CampaignRosterMemberRemoved`, `CampaignRosterMemberLeft` | Alguien entra en la plantilla, la dirección le quita o sale por su cuenta |
| `CampaignInvitationSent`, `CampaignInvitationAccepted` | Se envía (o reenvía) una invitación, o alguien la acepta |
| `RosterMemberEnrolledInSession` | Una persona de la plantilla queda inscrita en una sesión |

`CampaignCreated` y `CampaignStatusChanged` están definidos pero hoy no se emiten.

## Permisos

El módulo registra sus permisos con el prefijo `gametables:` (por ejemplo `gametables:gametables.view_any`).

| Permiso | Rol propuesto | Uso |
|---------|-----------------|-----|
| `gametables.view_any`, `gametables.view` | — | Ver mesas en el panel |
| `gametables.create`, `gametables.update` | — | Crear y editar mesas |
| `gametables.delete` | — | Eliminar mesas |
| `campaigns.view_any`, `campaigns.view` | — | Ver campañas en el panel |
| `campaigns.create`, `campaigns.update` | — | Crear y editar campañas |
| `campaigns.delete` | — | Eliminar campañas |
| `gamesystems.view_any`, `gamesystems.manage` | — | Ver y gestionar sistemas de juego y editoriales |
| `contentwarnings.view_any`, `contentwarnings.manage` | — | Ver y gestionar avisos de contenido |
| `gametables.settings` | — | Abrir y guardar la página de configuración del módulo |

El módulo no propone ningún permiso a `editor`, que es el rol de contenido: se conceden en **Roles** a los roles de función que cree la asociación (por ejemplo, gestión de partidas); habilitar el módulo no asigna ninguno. Los administradores tienen acceso completo. La dirección de una campaña gestiona su plantilla desde la web sin ningún permiso del panel. Los autores gestionan sus propias mesas y campañas desde «Mis mesas» y «Mis campañas»; solo pueden editarlas, enviarlas a revisión o borrarlas mientras no estén publicadas y estén en borrador o rechazadas.

## Datos personales

El módulo cumple el contrato de datos personales del core (`docs/modules/personal-data.md`, core ≥ 3.120) con cinco fuentes en `src/Infrastructure/PersonalData/Sources`:

| Fuente | Qué guarda | Al borrar |
|---|---|---|
| `game-tables.participants` | Inscripciones (`gametables_participants`) y su historial (`gametables_participant_status_log`) | Se conservan la plaza, el estado y el puesto en la lista. Los invitados pasan a «Invitado/a», con una marca si siguen contando en el evento por otra inscripción. Los avisos de la campana de otras personas que los nombran se borran |
| `game-tables.directors` | Fichas de dirección (`gametables_game_masters`) | La ficha sigue en sus mesas y campañas, y en las sesiones jugadas que la guardan, sin datos. Los externos pasan a «Invitado/a» |
| `game-tables.campaigns` | Plantillas y solicitudes para unirse | Se vacían el mensaje y el motivo |
| `game-tables.invitations` | Invitaciones recibidas y enviadas | Las recibidas se borran, las enviadas pierden el nombre. El registro de envíos (HMAC) sigue 30 días |
| `game-tables.creations` | Mesas y campañas creadas, notas de revisión y email de avisos | Se vacían las notas y el email. Lo que propuso desde la web, sin publicar, sin inscritos y sin otra persona con cuenta en la dirección, se borra. Lo demás se queda |

De una mesa o campaña creada por la persona, columna a columna (solo de las suyas, nunca de las de otros):

| Columnas | En su copia | Al borrar la cuenta |
|---|---|---|
| Título, estado, fechas y si está publicada | Sí | Se quedan |
| `synopsis` y `notes` de la mesa, `description` y `schedule_notes` de la campaña, `location`, `custom_warnings` | Sí | Se quedan como contenido del sitio |
| `participant_information`, `online_url` | Sí | Se vacían, también si la mesa aún no se ha jugado |
| `moderation_notes` | Sí | Se vacía |
| `notification_email` | Sí, a quien pertenece la dirección, sea o no quien creó la mesa | Se vacía |
| `created_by` | No, es la propia persona | Se queda y apunta a la cuenta anonimizada |
| Imagen, enlaces a otros registros y opciones elegidas de una lista | No | Se quedan |

Un borrador que también dirige otra persona con cuenta no se borra, porque también es suyo: se queda sin las notas de revisión y sin el email de avisos. La información para los inscritos y el enlace en línea (`PersonalDataEraser::ORGANIZER_TEXTS`) se vacían en lo que la persona creó, aunque lo dirijan otras, y en lo que dirigía sin nadie más, lo creara o no. Lo mismo pasa con un director externo, por su email o por el plazo. Si la dirección es de varios, se quedan hasta que se borra el último: una ficha ya anonimizada no cuenta como nadie. En una sesión cuenta quien la dirige o la dirigió, sin los excluidos: la dirección de la campaña o, si la sesión guarda la suya, esa. No sale ningún aviso ni cambia `updated_at`.

Una mesa o campaña en línea sin enlace se sigue editando: solo se vuelve a pedir si se cambia el formato (`TableFormat::placeAlreadyMissing()`). En la web, quien vería el enlace o la información lee "No hay información.".

Los textos que se vacían están en `ERASED_TABLE_TEXTS` y `ERASED_CAMPAIGN_TEXTS` de `CreationsPersonalDataSource`, y los que un formulario abierto no debe devolver, en `erasableTexts()` de cada página de edición. La web manda lo que cargó (`loaded_online_url`, `loaded`) y lo que no se ha tocado no se guarda. Una columna nueva hace fallar una prueba hasta que se decide si va en la copia.

Una cuenta se busca por su id y, si su email está verificado, también por él. Un email sin cuenta solo alcanza sus filas de invitado. Nada de lo exportado nombra a otras personas ni dice que un director oculta su nombre.

**Cuenta borrada del todo.** El panel no lo hace, pero si pasa, la base de datos solo vacía `user_id` en las fichas de dirección. `ForgetsDirectorsOfDeletedAccounts` las vacía en ese momento, como al anonimizar una cuenta, y les pone a todas la misma marca aleatoria (`deleted_account_key`). La marca dice que hubo una cuenta y que era una sola persona, nunca cuál. No se calcula a partir de la cuenta ni se guarda en otro sitio, y se quita si la ficha pasa a otra cuenta. Ningún formulario lo hace: quien ocupa el sitio tiene su propia ficha.

**Plazo de conservación.** `game-tables:anonymize-guests`, a diario, borra los datos de invitados y directores externos cuando pasa el plazo «Anonimizar a los invitados tras la actividad» de la página **Privacidad** del core. Con el plazo desactivado, o si no se puede leer, no borra a nadie, y si no se puede leer termina con error. El plazo cuenta así (`ActivityEnd`):

- **Mesa o sesión**: desde el final de su horario (inicio más duración), diga lo que diga su estado, o desde su cancelación (`cancelled_at`) si fue antes. Si alguien cambia el horario o quita la cancelación cuando ya había pasado, desde ese día (`rescheduled_at`).
- **Campaña**: desde que se completa o se cancela (`ended_at`), o desde el final de su última sesión si es posterior. Si nadie la cierra, un año después de lo último que pasó en ella: su última sesión o su última modificación, también reabrirla (`Campaign::YEARS_WITHOUT_ACTIVITY_UNTIL_OVER`). Su estado no cambia.
- **Invitado**: nunca antes de que pase el plazo desde que se apuntó.
- **Director externo**: desde el final de todo lo que dirige, o de lo que dirigió si una sesión jugada lo guarda, y nunca antes de que pase el plazo desde que se le añadió o se cambió su ficha. En una campaña abierta, el año también cuenta desde ese día.

Ante la duda vale la fecha más tardía: algo se puede guardar de más, nunca borrar antes de tiempo.

**No vuelven.** Una fila con `anonymized_at` no admite datos personales, la guarde quien la guarde (`StaysAnonymized`): ni un formulario que ya estaba abierto ni la sincronización de directores traen de vuelta a la persona. La fila se vuelve a leer con bloqueo antes de guardar. Los repositorios de mesas, campañas, solicitudes e invitaciones guardan solo lo que ha cambiado desde que se leyó, y nunca vuelven a crear lo que se borró entretanto. Si aun así quedara algún dato en una fila anonimizada, la tarea diaria lo quita sin cambiar su fecha, también con el plazo desactivado o si no se puede leer: solo repasa filas que ya se habían anonimizado. Borrar dos veces no cambia nada: una fila ya limpia no se escribe, ni se mueve su `anonymized_at` ni su `updated_at`.

**Orden de los bloqueos.** Un borrado bloquea primero todo lo que va a tocar (`ActivityLocks`). Dentro del módulo, el orden es este, con la excepción de eliminar una campaña (más abajo):

1. La cuenta. En un borrado la bloquea el core.
2. Las campañas, por id.
3. Las mesas, por id.
4. Las propuestas de campaña que el borrado elimina, por id.
5. Lo que cuelga de campañas y mesas: solicitudes, directores, invitaciones, inscripciones (por id) e historial.

- **Nunca hacia atrás**: quien ya tiene una fila de la lista no pide otra de un paso anterior. Quien solo necesita mirar una inscripción la bloquea a ella sola y no pide después su mesa ni su campaña.
- **Quién lo usa**: cada fuente de datos personales, al empezar (`holdFor()`), la tarea diaria con cada director externo (`holdDirectedBy()`) y todo cambio de la dirección de una campaña (`PlayedSessionDirection`), que bloquea la campaña y después sus sesiones completadas. La tarea diaria bloquea también cada mesa antes de borrar a sus invitados.
- **El formulario de una mesa en el panel** bloquea solo su mesa, antes de comparar su dirección, y nunca pide la campaña: quien cambia la campaña la bloquea primero y después sus sesiones, y pedirla desde la mesa sería el orden contrario.
- **Las sesiones que guardan a un director** entran por su fila en `gametables_table_gm`, diga lo que diga `source`: se bloquean también si la campaña ya cambió de dirección o se borró.
- **Cada fila, una vez y con la fuerza que necesita hasta el final.** Pedir después un bloqueo más fuerte sobre la misma fila espera a quien solo apunta a ella, y esa persona puede estar esperando para guardarla. Pasa al editar una mesa en el panel: primero se guardan sus advertencias de contenido, que apuntan a la mesa, y después la mesa.
- **`FOR NO KEY UPDATE`** en lo que se queda, también al inscribir y al liberar una plaza (`RegistrationLockInterface::forTable()`). No frena a quien solo apunta a la fila. Pasar una sesión a una campaña escribe la mesa y después comprueba que la campaña existe, y con `FOR UPDATE` ese sería el orden contrario. Toda alta de inscripción se hace dentro de `forTable()`, así que ninguna depende de un bloqueo más fuerte.
- **`FOR UPDATE`** en las propuestas que se eliminan (`UnapprovedProposals`), porque eliminarlas lo necesita. Las de campaña van después de las mesas, en el mismo orden que quien mete una mesa en una campaña.
- **Mientras dura el borrado**, quien se inscribe en una de esas mesas o la edita espera a que acabe. La vista previa de una baja también las bloquea y las suelta al terminar.
- **Eliminar una campaña no lo cumple.** En el panel o desde la web, primero se bloquea la campaña, después sus sesiones completadas, que guardan a sus directores, y al final la base de datos vacía `campaign_id` en todas. Si a la vez se borran los datos de quien propuso esa campaña, y la campaña tiene una sesión que también se elimina, el borrado tiene la mesa y espera a la campaña: cada operación puede quedarse esperando a la otra.
- **Los avisos quedan fuera de este orden.** Dentro del módulo se olvidan al final (`NamedParticipants`), pero en un borrado el core borra los avisos de la cuenta (`core.site-notifications`) antes de llamar a las fuentes del módulo. Si a la vez se elimina una mesa o una inscripción que uno de esos avisos nombra, cada operación puede quedarse esperando a la otra. Vale para cualquier mesa que el borrado bloquee, también las codirigidas y aquellas en las que la persona solo juega.
- **Cuenta borrada del todo**: si quien la borra usa una transacción, se bloquean antes la cuenta y las campañas y mesas que dirige. Antes se bloquean también las campañas que creó, con sus sesiones completadas, que guardan a sus directores. El resto de lo que la base de datos vacía al irse la cuenta (lo que creó, sus inscripciones, sus solicitudes) no sigue ningún orden.
- Una fuente nueva, o una columna nueva que se borre, añade a `ActivityLocks` las campañas o mesas de las que cuelga. `ErasureLocksTest` lo comprueba en PostgreSQL con dos conexiones. SQLite no tiene bloqueos de fila.

## Comandos

```bash
php artisan gametables:generate-slugs            # genera slugs de mesas y campañas que no lo tienen
php artisan gametables:generate-slugs --dry-run  # muestra qué haría sin cambiar nada
php artisan gametables:generate-slugs --force    # regenera también los existentes
php artisan game-tables:update-statuses          # inicia y completa las mesas según su hora (programado cada cinco minutos)
php artisan game-tables:expire-guest-registrations  # caduca invitados sin confirmar y borra huellas de mesas terminadas (programado cada cinco minutos)
php artisan game-tables:prune-campaign-invitations  # borra las invitaciones caducadas o de campañas que ya no están abiertas y los registros de envíos de más de 30 días (programado a diario)
php artisan game-tables:anonymize-guests         # borra los datos de invitados y directores externos pasado su plazo de conservación, y los que alguien haya vuelto a escribir en filas ya anonimizadas (programado a diario)
php artisan game-tables:prune-participant-status-log  # borra el historial de inscripciones 12 meses después del inicio de la mesa (programado a diario)
```

## Limitaciones actuales

- Las rutas de creación desde la web exigen sesión iniciada, también con el nivel de acceso «Cualquier persona».
- Las mesas «Solo por invitación» no tienen sistema de invitaciones (las invitaciones por email son de las campañas): nadie se inscribe desde la web (ni invitados ni usuarios con sesión, que ven «Esta mesa es solo por invitación: la organización inscribe a los jugadores») y la organización añade a los participantes desde el panel.

## Arquitectura

```
src/modules/game-tables/
├── config/
│   ├── module.php
│   └── settings.php           # Valores iniciales de la página de configuración
├── database/
│   ├── migrations/
│   └── seeders/               # Editoriales, sistemas de juego, avisos de contenido; DevelopmentSeeder (solo local y testing)
├── lang/
│   ├── en/                    # emails.php, messages.php
│   └── es/                    # emails.php, messages.php
├── resources/
│   ├── css/
│   ├── js/
│   │   ├── components/        # Componentes Vue (y profile/)
│   │   ├── locales/           # Textos del frontend
│   │   ├── pages/             # GameTables/, Campaigns/
│   │   └── types/
│   └── views/filament/        # Vista de la pestaña del formulario de eventos
├── routes/
│   └── web.php
├── src/
│   ├── Application/           # DTOs e interfaces de servicios
│   ├── Console/Commands/      # gametables:generate-slugs, game-tables:update-statuses
│   ├── Domain/                # Entidades, enums, eventos, excepciones, repositorios, VOs
│   ├── Filament/              # Resources, RelationManagers, Pages, Widgets, Forms
│   ├── Http/                  # Controladores, requests y resources
│   ├── Infrastructure/        # Calendario, listeners, observers, persistencia y servicios
│   ├── Listeners/             # Correos de inscripción y moderación
│   ├── Notifications/
│   ├── Policies/
│   └── GameTablesServiceProvider.php
├── tests/
│   ├── Unit/
│   ├── Integration/
│   └── Feature/
├── module.json
├── phpunit.xml
└── vite.config.ts
```

## Tests

Desde `src/` (o dentro del contenedor `guildforge_app`):

```bash
vendor/bin/phpunit -c modules/game-tables/phpunit.xml
vendor/bin/phpunit -c modules/game-tables/phpunit.xml --testsuite=Unit
```

`php artisan test` no ejecuta los tests de los módulos.

Las duraciones y plazos en horas o minutos se suman como tiempo transcurrido (`add(new DateInterval('PT…'))`), nunca con `modify('+N hours')` ni `new DateTimeImmutable('-N minutes')`, que suman hora de pared y en la hora repetida de octubre dan una hora de más. La hora actual se lee con `CarbonImmutable::now()`, que sigue a `travelTo()`. Los tests que guardan horas a minutos u horas de ahora fijan el reloj lejos de un cambio de hora, y las dos noches de cambio de hora tienen sus propios casos (`TimeSlotTest`, `GuestConfirmationPolicyTest`, `ParticipantTest`, `CampaignInvitationServiceTest`).

### Política de privacidad

Lo que la política de privacidad del sitio dice de las mesas y las campañas está en `src/Infrastructure/Legal/GameTablesPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Analítica de uso

El módulo cuenta lo que se usa de verdad desde la web con los eventos de uso del core (`registerUsageEvents()`, core#943) y los filtros de las listas (`registerUsageFilters()`, core#944). Solo salen valores cerrados, tramos y sí o no: nunca un título, un nombre, un mensaje, un motivo ni el identificador de una mesa, una campaña o una cuenta. Los servicios que la web llama los lanzan una vez hecha la acción; lo que solo ocurre en el panel ya lo cubren los eventos automáticos `panel.*` del core. El core añade `module`, `audience` y `origin` a cada uno.

| Evento | Propiedades | Qué cuenta |
|---|---|---|
| `game-tables.table.created` | `format`, `type`, `published`, `in_event` | Mesa creada desde la web (no una sesión de campaña). `published`: salió publicada sin revisión |
| `game-tables.campaign_session.created` | `format`, `published` | Sesión de campaña creada desde la web |
| `game-tables.campaign.created` | `frequency`, `format`, `published` | Campaña creada desde la web |
| `game-tables.table.joined` | `seats_bucket`, `role`, `status`, `from_roster`, `account` | Inscripción en una mesa, con cuenta o como invitado (solo la primera: reenviar el formulario no cuenta, ni la inscripción que hace la organización). `seats_bucket`: plazas de la mesa en tramos |
| `game-tables.table.left` | `seats_bucket`, `from_roster`, `account` | Baja que hace la propia persona o el enlace del invitado (no la de la organización) |
| `game-tables.campaign.request_sent` | `with_message` | Solicitud para unirse a una campaña; solo si llevaba mensaje, nunca el mensaje |
| `game-tables.campaign.request_withdrawn` | ninguna | Solicitud retirada por quien la hizo |
| `game-tables.campaign.request_answered` | `answer` (`accepted`, `rejected`) | Solicitud aceptada o rechazada, desde la web o el panel (`origin` los distingue); nunca el motivo. Añadir a alguien directamente no cuenta |
| `game-tables.campaign.invitation_answered` | `answer` (`accepted`, `declined`) | Invitación a una campaña aceptada o rechazada |
| `game-tables.campaign.left` | ninguna | Baja de la plantilla de una campaña |
| `game-tables.proposal.submitted` | `target` (`table`, `campaign`), `published` | Borrador enviado desde la web, esté pendiente de revisión o se publique al momento |

Filtros (`core.filter.applied`) en `GameTables/Index`, `GameTables/Calendar` y `Campaigns/Index`: `system` y `genre` (el slug del sistema y la clave del género activos; el navegador traduce el id de la URL a su slug antes de enviarlo), `format` (solo mesas), `status` (los estados de mesa sin `draft`, o `recruiting`, `active`, `on_hold` y `completed` en campañas) y `event` (abierto: solo se sabe que se usó). El filtro de campaña de los enlaces no se mide. Se envían desde los controles de `GameTableFilters.vue`, nunca desde lo que aplica la página al recargar.

Renombrar un evento cambia la API de los paneles que se construyan sobre él: se dice en la versión que lo hace.

## Publicar una versión

1. Sube `version` en `module.json`.
2. Crea y empuja la etiqueta `vX.Y.Z` (debe coincidir con `version`).
3. El workflow `release.yml` ejecuta los tests contra el core (`main`, o la variable `GUILDFORGE_HOST_REF`), compila los assets y publica `game-tables-X.Y.Z.zip` con su `.sha256` en la release.

## Licencia

Este módulo es parte de GuildForge y está bajo la misma licencia del proyecto principal.

## Mensajes de una solicitud

Mientras una solicitud para unirse a una campaña está pendiente, quien la pidió y la dirección de la campaña se escriben sin aceptarla ni rechazarla (game-tables#360). El módulo no guarda mensajes: usa la mensajería privada del core (`docs/modules/messaging.md` del core).

- **Contexto `game-tables.join-request`** (el id es el de la solicitud): participan la cuenta que pidió y el bando `game-tables.campaign-direction` de la campaña. Se escribe solo mientras la solicitud está pendiente, con hasta 4000 caracteres por mensaje (el máximo del core) y sin límite de mensajes por solicitud (game-tables#363; los límites por cuenta los pone el core). Quien pidió ve «Tu solicitud a «X»» con enlace a la ficha; la dirección, «Solicitud de Ana a «X»» con enlace a la plantilla.
- **Bando de la dirección**: quienes dirigen la campaña en cada momento (el creador web y los directores con cuenta). Firma «La dirección de la campaña»; la otra parte nunca ve qué cuenta escribió. El correo va a quien recibe los avisos de la dirección.
- **Avisos**: a la persona en «Mis inscripciones» (`game-tables.sign-ups`), a la dirección en «Avisos como director de juego» (`game-tables.direction`). Nunca llevan el texto del mensaje.
- **En la web**: la conversación vive en **Mensajes** del core, nunca dentro de la ficha ni de la plantilla. La caja «Solicitud enviada» de la ficha avisa de que se puede escribir a la dirección por mensaje privado y ofrece **Escribir a la dirección**; en la plantilla, cada solicitud pendiente tiene **Escribir**, con sus mensajes sin leer. Los dos llevan a la conversación; si nadie ha escrito aún, la abren con `POST /campanas/solicitudes/{id}/conversacion` (`campaigns.join.conversation`), que solo atiende a las dos partes y mientras se pueda escribir el primer mensaje (404 igual para todo lo demás).
- **Ciclo de vida**: aceptar (también al añadir a la persona directamente), rechazar o retirar la solicitud cierra la conversación, que se sigue leyendo en **Mensajes**. Borrar la campaña olvida las conversaciones de sus solicitudes, y desinstalar el módulo con sus datos, todas.
- **Privacidad**: texto plano, nada de correos de nadie, límites por cuenta, nada mientras se impersona y borrado al anonimizar los pone el core.
