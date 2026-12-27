<?php

declare(strict_types=1);

return [
    // To a guest, instead of the line that names the privacy policy while the site has none published
    'guest_data_use' => 'Usamos tus datos para gestionar las inscripciones de esta mesa.',

    'guest_confirmation' => [
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu inscripción como :role ha sido registrada correctamente.',
        'details' => 'Detalles de la partida:',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'cancel_intro' => 'Si necesitas cancelar tu inscripción antes del inicio de la partida, usa el siguiente enlace:',
        'cancel_button' => 'Cancelar inscripción',
        'gdpr_notice' => 'Tus datos se tratan conforme a nuestra política de privacidad.',
        'role_player' => 'jugador',
        'role_spectator' => 'espectador',
    ],

    'guest_email_confirmation' => [
        'subject' => 'Confirma tu inscripción: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Hemos recibido tu inscripción en la mesa ":tableTitle". Confírmala con el botón de abajo.',
        'deadline' => 'Si no la confirmas antes del :deadline, la plaza se liberará.',
        'unguaranteed' => 'Tu plaza no está garantizada hasta que la confirmes.',
        'button' => 'Confirmar inscripción',
        'ignore' => 'Si no te has inscrito tú, ignora este email: la inscripción no seguirá adelante.',
    ],

    'guest_registration_expired' => [
        'subject' => 'Inscripción caducada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'No confirmaste a tiempo tu inscripción en la mesa ":tableTitle" y la plaza se ha liberado.',
        'retry' => 'Si siguen quedando plazas, puedes volver a apuntarte.',
        'button' => 'Ver mesa',
    ],

    'registration_status' => [
        'subject_confirmed' => 'Inscripción confirmada: :tableTitle',
        'subject_pending' => 'Inscripción recibida: :tableTitle',
        'subject_waiting_list' => 'En lista de espera: :tableTitle',
        // The editable mail's default subject (game-tables#376): with each label it reads as the subjects above
        'subject' => ':status: :tableTitle',
        'label_confirmed' => 'Inscripción confirmada',
        'label_pending' => 'Inscripción recibida',
        'label_waiting_list' => 'En lista de espera',
        'confirmed' => 'Tu plaza está confirmada.',
        'pending' => 'Tu inscripción está pendiente de confirmación por parte del organizador. Te avisaremos por correo cuando se revise.',
        'waiting_list' => 'La mesa está completa. Estás en la posición :position de la lista de espera y te avisaremos si se libera una plaza.',
    ],

    'user_confirmation' => [
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu inscripción como :role ha sido registrada correctamente.',
        'details' => 'Detalles de la partida:',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'outro' => '¡Nos vemos en la partida!',
    ],

    'registration' => [
        'subject' => 'Nueva inscripción en mesa: :tableTitle',
        'greeting' => '¡Hola!',
        'intro' => ':name se ha inscrito como :role en la mesa ":tableTitle".',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'manage' => 'Gestionar inscritos',
        'pending_intro' => 'La inscripción está pendiente: puedes aprobarla o rechazarla desde la página de inscritos.',
    ],

    'cancellation' => [
        'subject' => 'Baja en mesa: :tableTitle',
        'greeting' => '¡Hola!',
        'intro' => ':name ha cancelado su inscripción en la mesa ":tableTitle".',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
    ],

    'cancellation_confirmation' => [
        'subject' => 'Cancelación confirmada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu inscripción ha sido cancelada correctamente.',
        'details' => 'Detalles de la mesa:',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'outro' => 'Esperamos verte en futuras partidas.',
        'guest_gdpr_notice' => 'Tus datos se tratan conforme a nuestra política de privacidad.',
    ],

    'organization_cancellation' => [
        'subject' => 'La organización ha cancelado tu inscripción en :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'La organización ha cancelado tu inscripción en la mesa ":tableTitle".',
        'details' => 'Detalles de la mesa:',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'outro' => 'Si crees que se trata de un error, ponte en contacto con la organización.',
        'guest_gdpr_notice' => 'Tus datos se tratan conforme a nuestra política de privacidad.',
    ],

    'waiting_list_promotion' => [
        'subject' => 'Plaza disponible en mesa: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Se ha liberado una plaza en la mesa ":tableTitle" y has sido promovido/a desde la lista de espera.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'outro' => 'Tu plaza ha sido confirmada automáticamente. ¡Nos vemos en la partida!',
        'outro_pending' => 'Tu inscripción queda pendiente de que el director de juego la confirme. Te avisaremos por correo cuando se revise.',
    ],

    'waiting_list_promotion_gm' => [
        'subject' => 'Promoción de lista de espera en mesa: :tableTitle',
        'greeting' => '¡Hola!',
        'intro' => ':name ha sido promovido/a desde la lista de espera en la mesa ":tableTitle".',
        'pending' => 'La mesa tiene confirmación manual: la inscripción queda pendiente hasta que la confirmes o la rechaces en el panel.',
        'pending_manage' => 'La mesa tiene confirmación manual: la inscripción queda pendiente hasta que la apruebes o la rechaces desde la página de inscritos.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'manage' => 'Gestionar inscritos',
    ],

    'table_cancelled' => [
        'subject' => 'Mesa cancelada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Lamentamos informarte de que la mesa ":tableTitle" ha sido cancelada.',
        'details' => 'Detalles de la mesa cancelada:',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha prevista',
        'table_location' => 'Ubicación',
        'outro' => 'Disculpa las molestias. Esperamos verte en futuras partidas.',
    ],

    'confirmation' => [
        'subject' => 'Inscripción confirmada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu inscripción en la mesa ":tableTitle" ha sido confirmada.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'outro' => '¡Nos vemos en la partida!',
    ],

    'rejection' => [
        'subject' => 'Inscripción rechazada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Lamentamos informarte de que tu inscripción en la mesa ":tableTitle" ha sido rechazada.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'reason' => 'Motivo: :reason',
        'outro' => 'Esperamos verte en futuras partidas.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Moderation Emails
    |--------------------------------------------------------------------------
    */
    'moderation_submitted' => [
        'subject' => 'Nueva mesa pendiente de moderación: :tableTitle',
        'greeting' => '¡Hola!',
        'intro' => 'Se ha enviado una nueva mesa para revisión.',
        'table_title' => 'Mesa',
        'created_by' => 'Creada por',
        'review_table' => 'Revisar mesa',
        'outro' => 'Por favor, revisa la mesa y apruébala o recházala.',
    ],

    'campaign_moderation_submitted' => [
        'subject' => 'Nueva campaña pendiente de moderación: :campaignTitle',
        'greeting' => '¡Hola!',
        'intro' => 'Se ha enviado una nueva campaña para revisión.',
        'campaign_title' => 'Campaña',
        'created_by' => 'Creada por',
        'review_campaign' => 'Revisar campaña',
        'outro' => 'Por favor, revisa la campaña y apruébala o recházala.',
    ],

    // To the staff, never saying who (game-tables#418)
    'director_gone' => [
        'subject_table' => 'Falta alguien que dirige la mesa: :title',
        'subject_campaign' => 'Falta alguien que dirige la campaña: :title',
        'greeting' => '¡Hola!',
        'intro_table' => 'Alguien que dirige la mesa ":title" ya no tiene cuenta activa en la web.',
        'intro_campaign' => 'Alguien que dirige la campaña ":title" ya no tiene cuenta activa en la web.',
        'outro_table' => 'La mesa sigue como estaba. Decide si la dirige otra persona o si se cancela.',
        'outro_campaign' => 'La campaña y sus sesiones siguen como estaban. Decide si la dirige otra persona o si se cancela.',
        'view_table' => 'Ver mesa',
        'view_campaign' => 'Ver campaña',
    ],

    'moderation_approved' => [
        'subject' => 'Tu mesa ha sido aprobada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu mesa ":tableTitle" ha sido aprobada y ya está publicada.',
        'table_title' => 'Mesa',
        'notes_label' => 'Notas del moderador',
        'view_table' => 'Ver mesa',
        'outro' => '¡Gracias por contribuir a la comunidad!',
    ],

    'moderation_rejected' => [
        'subject' => 'Tu mesa no ha sido aprobada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Lamentamos informarte de que tu mesa ":tableTitle" no ha sido aprobada.',
        'table_title' => 'Mesa',
        'reason_label' => 'Motivo',
        'edit_table' => 'Editar mesa',
        'outro' => 'Puedes modificar tu mesa y volver a enviarla para revisión.',
    ],

    'campaign_moderation_approved' => [
        'subject' => 'Tu campaña ha sido aprobada: :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Tu campaña ":campaignTitle" ha sido aprobada y ya está publicada.',
        'notes_label' => 'Notas del moderador',
        'view_campaign' => 'Ver campaña',
        'outro' => '¡Gracias por contribuir a la comunidad!',
    ],

    'campaign_moderation_rejected' => [
        'subject' => 'Tu campaña no ha sido aprobada: :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Lamentamos informarte de que tu campaña ":campaignTitle" no ha sido aprobada.',
        'reason_label' => 'Motivo',
        'edit_campaign' => 'Editar campaña',
        'outro' => 'Puedes modificar tu campaña y volver a enviarla para revisión.',
    ],

    'table_reminder' => [
        'subject' => 'Recordatorio: :tableTitle, :date',
        'greeting' => '¡Hola, :name!',
        'greeting_anonymous' => '¡Hola!',
        'intro' => 'Te recordamos tu inscripción en la mesa ":tableTitle", que empieza el :date.',
        'location' => 'Ubicación',
        'view_table' => 'Ver mesa',
        'cancel' => 'Si al final no puedes venir, cancela tu inscripción desde la página de la mesa para dejar la plaza libre.',
        'cancel_guest' => 'Si al final no puedes venir, cancela tu inscripción para dejar la plaza libre: :url',
    ],

    'campaign_sessions' => [
        'intro' => 'Quedas inscrito en estas sesiones:',
        'waiting_suffix' => ' (en lista de espera, con prioridad por ser de la plantilla)',
        'no_sessions' => 'Todavía no hay sesiones programadas: te avisaremos cuando se publique la próxima.',
        'absence_hint' => 'Si no puedes ir a una sesión, date de baja desde su ficha: seguirás en la campaña.',
    ],

    'campaign_session_scheduled' => [
        'subject' => 'Nueva sesión de :campaignTitle: :date',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Se ha programado una nueva sesión de la campaña ":campaignTitle" y ya tienes tu plaza.',
        'intro_waiting' => 'Se ha programado una nueva sesión de la campaña ":campaignTitle". Está completa: estás en la lista de espera, con prioridad por ser de la plantilla.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'absence_hint' => 'Si no puedes ir a una sesión, date de baja desde su ficha: seguirás en la campaña.',
        'view_session' => 'Ver sesión',
    ],

    'campaign_session_absence' => [
        'subject' => 'Ausencia anotada: :tableTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Hemos anotado que no vas a ir a esta sesión de la campaña ":campaignTitle". Sigues en la campaña y en las demás sesiones.',
        'intro_no_campaign' => 'Hemos anotado que no vas a ir a esta sesión. Sigues en la campaña y en las demás sesiones.',
        'table_title' => 'Mesa',
        'table_date' => 'Fecha',
        'table_location' => 'Ubicación',
        'rejoin_hint' => 'Si al final puedes ir, vuelve a apuntarte desde la página de la sesión con "Volver a apuntarme" mientras queden plazas libres y las inscripciones sigan abiertas.',
        'view_session' => 'Ver sesión',
    ],

    'campaign_join_request_received' => [
        'subject' => 'Solicitud para unirse a :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => ':player quiere unirse a la campaña ":campaignTitle".',
        'message' => 'Mensaje: ":message"',
        'review_requests' => 'Revisar solicitudes',
    ],

    'campaign_join_request_accepted' => [
        'subject' => 'Ya formas parte de :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'La dirección ha aceptado tu solicitud para unirte a la campaña ":campaignTitle".',
        'view_campaign' => 'Ver campaña',
    ],

    'campaign_join_request_rejected' => [
        'subject' => 'Solicitud para :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'La dirección no ha aceptado tu solicitud para unirte a la campaña ":campaignTitle".',
        'reason' => 'Motivo: :reason',
        'view_campaign' => 'Ver campaña',
    ],

    'campaign_roster_added' => [
        'subject' => 'Te han añadido a :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'La dirección te ha añadido a la plantilla de la campaña ":campaignTitle".',
        'view_campaign' => 'Ver campaña',
    ],

    'campaign_roster_removed' => [
        'subject' => 'Ya no formas parte de :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => 'La dirección te ha quitado de la plantilla de la campaña ":campaignTitle". Tus plazas en las próximas sesiones se han liberado.',
        'view_campaign' => 'Ver campaña',
    ],

    'campaign_player_left' => [
        'subject' => ':player ha salido de :campaignTitle',
        'greeting' => '¡Hola, :name!',
        'intro' => ':player ha salido de la plantilla de la campaña ":campaignTitle". Sus plazas en las próximas sesiones se han liberado.',
        'view_roster' => 'Ver plantilla',
    ],

    'campaign_invitation' => [
        'subject' => ':inviter te invita a la campaña ":campaignTitle"',
        'greeting' => '¡Hola!',
        'intro' => ':inviter te invita a unirte a la campaña ":campaignTitle".',
        'view_campaign' => 'Puedes ver la ficha de la campaña [aquí](:url).',
        'view_invitation' => 'Ver invitación',
        'reject' => 'Si no quieres unirte, abre la invitación y pulsa Rechazar: borraremos la invitación al momento.',
        'expires' => 'Caduca el :date.',
        'privacy_title' => '**Información sobre el tratamiento de tu email**',
        'privacy_controller' => 'Responsable: :name.',
        'privacy_contact' => 'Contacto: :email.',
        'privacy_dpo' => 'Delegado de protección de datos: :dpo.',
        'privacy_policy' => 'El resto de tus derechos, en la [política de privacidad](:url).',
        // After the text of the association, whatever it says: rejecting deletes the invitation, never this
        'privacy_mail_log' => 'El registro de los correos que enviamos guarda tu dirección, el asunto y el estado del envío :period.',
        'privacy_mail_log_days' => 'durante :days días',
        'privacy_mail_log_unknown' => 'durante un tiempo limitado',
        // Only while the site has no published policy: what art. 14 GDPR asks for and the policy would tell
        'privacy_recipients' => 'Destinatarios: quienes dirigen la campaña, que ven a qué direcciones se ha invitado, y los proveedores que nos prestan el alojamiento de la web y el envío de correo. Algunos proveedores pueden tratar datos fuera del Espacio Económico Europeo, con las garantías que exige el RGPD.',
        'privacy_rights' => 'También puedes pedirnos una copia de tus datos, que los corrijamos, que los borremos o que limitemos su uso, y oponerte a que los usemos.',
        'privacy_rights_write' => 'Escríbenos a la dirección de contacto de arriba.',
        'privacy_rights_page' => 'En [nuestra página](:url) verás cómo contactar con nosotros.',
        'privacy_complaint' => 'Si no estás de acuerdo con cómo los tratamos, puedes reclamar ante la Agencia Española de Protección de Datos (www.aepd.es).',
        // Inside the sentences of the legal text, for whoever invites without a name to show
        'privacy_unnamed_inviter' => 'la dirección de la campaña',
        'privacy_default' => "Finalidad: invitarte a esta campaña.\n\nLegitimación: interés legítimo (art. 6.1.f RGPD) para enviarte esta invitación, que :inviter nos ha pedido enviarte con tu permiso.\n\nOrigen: tu email nos lo ha facilitado :inviter.\n\nConservación: guardamos la invitación hasta que la aceptes, la rechaces o caduque, como máximo :days días. Además guardamos durante 30 días una huella del email, un dato seudonimizado que no permite leerlo, solo para limitar los envíos.\n\nDerechos: puedes rechazar la invitación, y la borramos al instante.",
        'notice_label' => 'Correo de invitación a una campaña',
        'notice_help' => 'Bloque de protección de datos del correo que recibe una persona invitada a una campaña.',
        // Added to the line above while the text of the association keeps a promise of an older template
        'notice_help_outdated' => 'Tu texto dice que rechazar la invitación borra el email al instante, pero el registro de correos lo guarda un tiempo. Cámbialo o restaura el texto por defecto.',
        'preview_campaign' => 'Campaña de ejemplo',
    ],

    'campaign_invitation_accepted' => [
        'subject' => ':player ha aceptado tu invitación a ":campaignTitle"',
        'greeting' => '¡Hola, :name!',
        'intro' => ':player ha aceptado tu invitación y ya forma parte de la plantilla de la campaña ":campaignTitle".',
        'view_roster' => 'Ver plantilla',
    ],
    // Mail categories in the «Avisos» tab of the account settings
    'categories' => [
        'section' => 'Mesas de rol',
        'sign_ups' => [
            'label' => 'Mis inscripciones',
            'description' => 'Confirmaciones de tus inscripciones y bajas en partidas y campañas, plazas que se liberan para ti, ausencias y cancelaciones.',
            'reason' => 'Confirman algo que has hecho o te cambian los planes.',
        ],
        'reminders' => [
            'label' => 'Recordatorios de partidas',
            'description' => 'Un aviso antes de cada partida en la que tienes plaza.',
        ],
        'campaign_news' => [
            'label' => 'Novedades de mis campañas',
            'description' => 'Invitaciones a campañas y nuevas sesiones de las campañas en las que juegas.',
        ],
        'direction' => [
            'label' => 'Avisos como director de juego',
            'description' => 'Inscripciones, bajas y lista de espera de tus partidas, y solicitudes, invitaciones aceptadas y salidas de tus campañas.',
        ],
        'proposals' => [
            'label' => 'Revisión de mis propuestas',
            'description' => 'Si la mesa o la campaña que has propuesto en la web se publica o no.',
            'reason' => 'Te dicen si lo que has propuesto se publica.',
        ],
        'moderation' => [
            'label' => 'Mesas y campañas por revisar',
            'description' => 'Las mesas y campañas propuestas en la web que esperan moderación, y las que pierden a alguien que las dirige porque su cuenta ya no está activa.',
        ],
    ],

    // The mails to people taking part, editable from the panel (game-tables#376)
    'editable' => [
        'registration' => [
            'label' => 'Inscripción en una mesa',
            'description' => 'Se envía en cuanto alguien se inscribe en una mesa, con cuenta o como invitado: le dice si tiene plaza, si está en lista de espera o si la dirección tiene que confirmarla. Hoy la despedida solo llega a quien tiene plaza con cuenta. Una personalizada llega también a las inscripciones pendientes, a la lista de espera y a los invitados.',
        ],
        'participant_confirmed' => [
            'label' => 'Inscripción confirmada',
            'description' => 'Se envía cuando la dirección de la mesa confirma una inscripción que estaba pendiente.',
        ],
        'table_reminder' => [
            'label' => 'Recordatorio de la mesa',
            'description' => 'Se envía a quien tiene plaza confirmada unas horas antes de que empiece la mesa.',
        ],
        'campaign_session_scheduled' => [
            'label' => 'Nueva sesión de campaña',
            'description' => 'Se envía a quien forma parte de la plantilla de una campaña cuando se programa una sesión. Tu texto sustituye al aviso de cómo darse de baja de una sesión.',
        ],
        'waiting_list_promotion' => [
            'label' => 'Plaza disponible',
            'description' => 'Se envía a quien estaba en lista de espera cuando se libera una plaza.',
        ],
        'table_cancelled' => [
            'label' => 'Mesa cancelada',
            'description' => 'Se envía a quien estaba inscrito cuando se cancela la mesa.',
        ],
        'participant_rejected' => [
            'label' => 'Inscripción rechazada',
            'description' => 'Se envía cuando la dirección de la mesa rechaza una inscripción.',
        ],
        'placeholders' => [
            'name' => 'Nombre de quien recibe el correo',
            'site' => 'Nombre del sitio',
            'table' => 'Título de la mesa',
            'date' => 'Fecha y hora de la mesa',
            'location' => 'Ubicación de la mesa',
            'role' => 'Papel en la mesa (jugador o espectador)',
            'status' => 'Estado de la inscripción',
            'table_url' => 'Enlace a la mesa',
            'campaign' => 'Título de la campaña',
            'session' => 'Título de la sesión',
            'session_url' => 'Enlace a la sesión',
            'reason' => 'Motivo del rechazo',
        ],
        'variants' => [
            'account_confirmed' => 'Con cuenta, plaza confirmada',
            'account_waiting_list' => 'Con cuenta, en lista de espera',
            'account_pending' => 'Con cuenta, pendiente de confirmar',
            'account' => 'Con cuenta',
            'guest' => 'Invitado',
            'seat' => 'Con plaza',
            'waiting_list' => 'En lista de espera',
            'promotion_confirmed' => 'Plaza confirmada',
            'promotion_pending' => 'Pendiente de que la dirección confirme',
        ],
        'sample' => [
            'name' => 'Ana',
            'table' => 'Misterio en la mansión',
            'campaign' => 'Crónicas del valle',
            'location' => 'Sala principal',
            'reason' => 'La mesa ya está completa.',
            'participant_information' => "Trae tu hoja de personaje impresa.\n\nLa partida es en la sala 3: llama al timbre al llegar.",
        ],
    ],
];
