<?php

declare(strict_types=1);

// What the module keeps about people, as they read it when they download their data (core#1055)
return [
    // Stored where the name of a guest or an external director was
    'guest' => 'Guest',
    // Stored as who sent an invitation once their account is gone
    'former_inviter' => 'The campaign direction',

    'values' => [
        'yes' => 'Yes',
        'no' => 'No',
        'none' => '—',
    ],

    'changed_by' => [
        'account' => 'The organisation',
        'participant' => 'You',
        'system' => 'The site, automatically',
    ],

    'sources' => [
        'participants' => [
            'label' => 'Table registrations',
            'registrations' => 'Name, email, phone and notes of whoever signs up for a table, with their seat and its status',
            'registrations_purpose' => 'Manage the seat at the table and tell about changes',
            'history' => 'History of the changes to each registration and their reason',
            'history_purpose' => 'Know what happened to a registration if in doubt. Deleted 12 months after the table',
            'device' => 'Encrypted fingerprint of the device the registration was made from',
            'device_purpose' => 'Warn about duplicate registrations. Deleted when the table ends',
        ],
        'directors' => [
            'label' => 'Running tables and campaigns',
            'records' => 'Name, email, phone, title and notes of whoever runs a table or a campaign with their account',
            'external_records' => 'Name, email, phone, title and notes of whoever runs a table or a campaign without an account',
            'records_purpose' => 'Show who runs it and tell them what happens at their table or campaign',
        ],
        'campaigns' => [
            'label' => 'Taking part in campaigns',
            'rosters' => 'Campaigns whose roster the person is in',
            'rosters_purpose' => 'Hold their seat in the sessions of the campaign',
            'requests' => 'Requests to join a campaign, with their message and the answer',
            'requests_purpose' => 'Let the direction of the campaign decide whether to admit the person',
        ],
        'invitations' => [
            'label' => 'Campaign invitations',
            'invitations' => 'Email an invitation is sent to and name of who invites',
            'invitations_purpose' => 'Invite somebody to a campaign. They expire after 14 days',
            'send_log' => 'Encrypted fingerprint of the invited email, without the email',
            'send_log_purpose' => 'Limit how many invitations the same person gets. Deleted after 30 days',
        ],
        'creations' => [
            'label' => 'Tables and campaigns created',
            'creations' => 'Tables and campaigns the person created, with the texts they wrote and the notes of their review',
            'creations_purpose' => 'Publish the table or campaign and let its author correct it',
            'notices_address' => 'Email that gets the notices of a table',
            'notices_address_purpose' => 'Tell about sign-ups and cancellations at the table',
        ],
    ],

    'records' => [
        'registration' => 'Table registration',
        'status_change' => 'Change to a registration',
        'director' => 'Game master record',
        'roster' => 'Place in a campaign',
        'join_request' => 'Request to join a campaign',
        'invitation_received' => 'Invitation received',
        'invitation_sent' => 'Invitation sent',
        'table_created' => 'Table created',
        'campaign_created' => 'Campaign created',
        'notices_address' => 'Notices of a table',
    ],

    'fields' => [
        'table' => 'Table',
        'tables' => 'Tables they run',
        'campaign' => 'Campaign',
        'campaigns' => 'Campaigns they run',
        'title' => 'Title',
        'starts_at' => 'Date of the table',
        'role' => 'Role',
        'status' => 'Status',
        'published' => 'Published',
        'name' => 'Name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'phone' => 'Phone',
        'notes' => 'Notes',
        'custom_title' => 'Title as game master',
        'notify_by_email' => 'Gets notices by email',
        'is_name_public' => 'Shows their name',
        'device_fingerprint' => 'Device fingerprint kept',
        'message' => 'Message',
        'reason' => 'Reason',
        'changed_by' => 'Who made the change',
        'synopsis' => 'Synopsis',
        'description' => 'Description',
        'location' => 'Location',
        'online_url' => 'Link to play online',
        'participant_information' => 'Information for participants',
        'schedule_notes' => 'Notes about the schedule',
        'custom_warnings' => 'Content warnings of their own',
        'moderation_notes' => 'Review notes',
        'registered_at' => 'Registration date',
        'confirmed_at' => 'Confirmation date',
        'cancelled_at' => 'Cancellation date',
        'changed_at' => 'Date of the change',
        'joined_at' => 'In the campaign since',
        'requested_at' => 'Request date',
        'decided_at' => 'Answer date',
        'last_sent_at' => 'Last sent',
        'expires_at' => 'Expires on',
        'created_at' => 'Creation date',
    ],

    // Panel: a guest or an external director whose data was erased
    'panel' => [
        'participant_not_editable' => 'The data of this person is no longer kept',
        'participant_not_editable_body' => 'The registration is anonymous and cannot be edited. The seat and its status stay.',
        'director_notice' => 'The data of this person is no longer kept and cannot be written again. To put somebody in their place, remove this row and add another.',
    ],
];
