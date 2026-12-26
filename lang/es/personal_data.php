<?php

declare(strict_types=1);

// What the module keeps about people, as they read it when they download their data (core#1055)
return [
    // Stored where the name of a guest or an external director was
    'guest' => 'Invitado/a',
    // Stored as who sent an invitation once their account is gone
    'former_inviter' => 'La dirección de la campaña',

    'values' => [
        'yes' => 'Sí',
        'no' => 'No',
        'none' => '—',
    ],

    'changed_by' => [
        'account' => 'La organización',
        'participant' => 'Tú',
        'system' => 'El sitio, de forma automática',
    ],

    'sources' => [
        'participants' => [
            'label' => 'Inscripciones en mesas',
            'registrations' => 'Nombre, email, teléfono y notas de quien se apunta a una mesa, con su plaza y su estado',
            'registrations_purpose' => 'Gestionar la plaza en la mesa y avisar de los cambios',
            'history' => 'Historial de cambios de cada inscripción y su motivo',
            'history_purpose' => 'Saber qué pasó con una inscripción si hay dudas. Se borra 12 meses después de la mesa',
            'device' => 'Huella cifrada del dispositivo desde el que se hizo la inscripción',
            'device_purpose' => 'Avisar de inscripciones duplicadas. Se borra al terminar la mesa',
        ],
        'directors' => [
            'label' => 'Dirección de mesas y campañas',
            'records' => 'Nombre, email, teléfono, título y notas de quien dirige una mesa o una campaña con su cuenta',
            'external_records' => 'Nombre, email, teléfono, título y notas de quien dirige una mesa o una campaña sin tener cuenta',
            'records_purpose' => 'Mostrar quién dirige y avisar de lo que pasa en su mesa o campaña',
        ],
        'campaigns' => [
            'label' => 'Participación en campañas',
            'rosters' => 'Campañas en cuya plantilla está la persona',
            'rosters_purpose' => 'Reservar su plaza en las sesiones de la campaña',
            'requests' => 'Solicitudes para unirse a una campaña, con su mensaje y la respuesta',
            'requests_purpose' => 'Que la dirección de la campaña decida si admite a la persona',
        ],
        'invitations' => [
            'label' => 'Invitaciones a campañas',
            'invitations' => 'Email al que se envía una invitación y nombre de quien invita',
            'invitations_purpose' => 'Invitar a alguien a una campaña. Caducan a los 14 días',
            'send_log' => 'Huella cifrada del email invitado, sin el email',
            'send_log_purpose' => 'Limitar cuántas invitaciones recibe una misma persona. Se borra a los 30 días',
        ],
        'creations' => [
            'label' => 'Mesas y campañas creadas',
            'creations' => 'Mesas y campañas que ha creado la persona, con los textos que escribió en ellas y las notas de su revisión',
            'creations_purpose' => 'Publicar la mesa o la campaña y que su autor pueda corregirla',
            'notices_address' => 'Email que recibe los avisos de una mesa',
            'notices_address_purpose' => 'Avisar de las inscripciones y bajas de la mesa',
        ],
    ],

    'records' => [
        'registration' => 'Inscripción en una mesa',
        'status_change' => 'Cambio en una inscripción',
        'director' => 'Ficha de dirección',
        'roster' => 'Plaza en una campaña',
        'join_request' => 'Solicitud para unirse a una campaña',
        'invitation_received' => 'Invitación recibida',
        'invitation_sent' => 'Invitación enviada',
        'table_created' => 'Mesa creada',
        'campaign_created' => 'Campaña creada',
        'notices_address' => 'Avisos de una mesa',
    ],

    'fields' => [
        'table' => 'Mesa',
        'tables' => 'Mesas que dirige',
        'campaign' => 'Campaña',
        'campaigns' => 'Campañas que dirige',
        'title' => 'Título',
        'starts_at' => 'Fecha de la mesa',
        'role' => 'Papel',
        'status' => 'Estado',
        'published' => 'Publicada',
        'name' => 'Nombre',
        'first_name' => 'Nombre',
        'last_name' => 'Apellidos',
        'email' => 'Email',
        'phone' => 'Teléfono',
        'notes' => 'Notas',
        'custom_title' => 'Título como director',
        'notify_by_email' => 'Recibe avisos por email',
        'is_name_public' => 'Muestra su nombre',
        'device_fingerprint' => 'Se guarda la huella del dispositivo',
        'message' => 'Mensaje',
        'reason' => 'Motivo',
        'changed_by' => 'Quién hizo el cambio',
        'synopsis' => 'Sinopsis',
        'description' => 'Descripción',
        'location' => 'Ubicación',
        'online_url' => 'Enlace para jugar en línea',
        'participant_information' => 'Información para los inscritos',
        'schedule_notes' => 'Notas sobre el horario',
        'custom_warnings' => 'Avisos de contenido propios',
        'moderation_notes' => 'Notas de la revisión',
        'registered_at' => 'Fecha de inscripción',
        'confirmed_at' => 'Fecha de confirmación',
        'cancelled_at' => 'Fecha de cancelación',
        'changed_at' => 'Fecha del cambio',
        'joined_at' => 'En la campaña desde',
        'requested_at' => 'Fecha de la solicitud',
        'decided_at' => 'Fecha de la respuesta',
        'last_sent_at' => 'Último envío',
        'expires_at' => 'Caduca el',
        'created_at' => 'Fecha de creación',
    ],

    // Panel: a guest or an external director whose data was erased
    'panel' => [
        'participant_not_editable' => 'Los datos de esta persona ya no se guardan',
        'participant_not_editable_body' => 'La inscripción es anónima y no se puede editar. Se conservan la plaza y su estado.',
        'director_notice' => 'Los datos de esta persona ya no se guardan y no se pueden volver a escribir. Para poner a alguien en su lugar, quita esta fila y añade otra.',
    ],
];
