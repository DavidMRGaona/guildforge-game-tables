<?php

declare(strict_types=1);

return [
    // To a guest, instead of the line that names the privacy policy while the site has none published
    'guest_data_use' => 'We use your data to manage the registrations for this table.',

    'guest_confirmation' => [
        'greeting' => 'Hello :name,',
        'intro' => 'Your registration as :role has been successfully recorded.',
        'details' => 'Session details:',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'cancel_intro' => 'If you need to cancel your registration before the table starts, use the following link:',
        'cancel_button' => 'Cancel registration',
        'gdpr_notice' => 'Your data is processed according to our privacy policy.',
        'role_player' => 'player',
        'role_spectator' => 'spectator',
    ],

    'guest_email_confirmation' => [
        'subject' => 'Confirm your registration: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'We have received your registration for the table ":tableTitle". Confirm it with the button below.',
        'deadline' => 'If you do not confirm it before :deadline, the place will be released.',
        'unguaranteed' => 'Your place is not guaranteed until you confirm it.',
        'button' => 'Confirm registration',
        'ignore' => 'If you did not register, ignore this email: the registration will not go ahead.',
    ],

    'guest_registration_expired' => [
        'subject' => 'Registration expired: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'You did not confirm your registration for the table ":tableTitle" in time and the place has been released.',
        'retry' => 'If there are still places left, you can register again.',
        'button' => 'View table',
    ],

    'registration_status' => [
        'subject_confirmed' => 'Registration confirmed: :tableTitle',
        'subject_pending' => 'Registration received: :tableTitle',
        'subject_waiting_list' => 'On the waiting list: :tableTitle',
        // The editable mail's default subject (game-tables#376): with each label it reads as the subjects above
        'subject' => ':status: :tableTitle',
        'label_confirmed' => 'Registration confirmed',
        'label_pending' => 'Registration received',
        'label_waiting_list' => 'On the waiting list',
        'confirmed' => 'Your spot is confirmed.',
        'pending' => 'Your registration is pending approval by the organizer. We will email you once it has been reviewed.',
        'waiting_list' => 'The table is full. You are number :position on the waiting list and we will let you know if a spot opens up.',
    ],

    'user_confirmation' => [
        'greeting' => 'Hello :name,',
        'intro' => 'Your registration as :role has been successfully recorded.',
        'details' => 'Session details:',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'outro' => 'See you at the session!',
    ],

    'registration' => [
        'subject' => 'New registration for table: :tableTitle',
        'greeting' => 'Hello,',
        'intro' => ':name has registered as :role for the table :tableTitle.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'manage' => 'Manage registrations',
        'pending_intro' => 'The registration is pending: you can approve or reject it from the registrations page.',
    ],

    'cancellation' => [
        'subject' => 'Cancellation for table: :tableTitle',
        'greeting' => 'Hello,',
        'intro' => ':name has cancelled their registration for the table :tableTitle.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
    ],

    'cancellation_confirmation' => [
        'subject' => 'Cancellation confirmed: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'Your registration has been successfully cancelled.',
        'details' => 'Table details:',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'outro' => 'We hope to see you at future sessions.',
        'guest_gdpr_notice' => 'Your data is processed according to our privacy policy.',
    ],

    'organization_cancellation' => [
        'subject' => 'The organizers have cancelled your registration for :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'The organizers have cancelled your registration for the table :tableTitle.',
        'details' => 'Table details:',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'outro' => 'If you think this is a mistake, please contact the organizers.',
        'guest_gdpr_notice' => 'Your data is processed according to our privacy policy.',
    ],

    'waiting_list_promotion' => [
        'subject' => 'Spot available at table: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'A spot has opened up at the table :tableTitle and you have been promoted from the waiting list.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'outro' => 'Your spot has been automatically confirmed. See you at the session!',
        'outro_pending' => 'Your registration is pending until the game master confirms it. We will let you know by email when it is reviewed.',
    ],

    'waiting_list_promotion_gm' => [
        'subject' => 'Waiting list promotion for table: :tableTitle',
        'greeting' => 'Hello,',
        'intro' => ':name has been promoted from the waiting list for the table :tableTitle.',
        'pending' => 'The table has manual confirmation: the registration is pending until you confirm or reject it in the panel.',
        'pending_manage' => 'The table has manual confirmation: the registration is pending until you approve or reject it from the registrations page.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'manage' => 'Manage registrations',
    ],

    'table_cancelled' => [
        'subject' => 'Table cancelled: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'We are sorry to tell you that the table ":tableTitle" has been cancelled.',
        'details' => 'Details of the cancelled table:',
        'table_title' => 'Table',
        'table_date' => 'Planned date',
        'table_location' => 'Location',
        'outro' => 'Sorry for the inconvenience. We hope to see you at future sessions.',
    ],

    'confirmation' => [
        'subject' => 'Registration confirmed: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'Your registration for the table ":tableTitle" has been confirmed.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'view_table' => 'View table',
        'outro' => 'See you at the session!',
    ],

    'rejection' => [
        'subject' => 'Registration rejected: :tableTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'We are sorry to tell you that your registration for the table ":tableTitle" has been rejected.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'reason' => 'Reason: :reason',
        'outro' => 'We hope to see you at future games.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Moderation Emails
    |--------------------------------------------------------------------------
    */
    'moderation_submitted' => [
        'subject' => 'New table pending moderation: :tableTitle',
        'greeting' => 'Hello,',
        'intro' => 'A new table has been submitted for review.',
        'table_title' => 'Table',
        'created_by' => 'Created by',
        'review_table' => 'Review table',
        'outro' => 'Please review the table and approve or reject it.',
    ],

    'campaign_moderation_submitted' => [
        'subject' => 'New campaign pending moderation: :campaignTitle',
        'greeting' => 'Hello,',
        'intro' => 'A new campaign has been submitted for review.',
        'campaign_title' => 'Campaign',
        'created_by' => 'Created by',
        'review_campaign' => 'Review campaign',
        'outro' => 'Please review the campaign and approve or reject it.',
    ],

    // To the staff, never saying who (game-tables#418)
    'director_gone' => [
        'subject_table' => 'A table loses someone who runs it: :title',
        'subject_campaign' => 'A campaign loses someone who runs it: :title',
        'greeting' => 'Hello,',
        'intro_table' => 'Someone running the table ":title" no longer has an active account on the website.',
        'intro_campaign' => 'Someone running the campaign ":title" no longer has an active account on the website.',
        'outro_table' => 'The table is as it was. Decide whether someone else runs it or it is cancelled.',
        'outro_campaign' => 'The campaign and its sessions are as they were. Decide whether someone else runs it or it is cancelled.',
        'view_table' => 'View table',
        'view_campaign' => 'View campaign',
    ],

    'moderation_approved' => [
        'subject' => 'Your table has been approved: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'Your table :tableTitle has been approved and is now published.',
        'table_title' => 'Table',
        'notes_label' => 'Moderator notes',
        'view_table' => 'View table',
        'outro' => 'Thank you for contributing to the community!',
    ],

    'moderation_rejected' => [
        'subject' => 'Your table was not approved: :tableTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'We regret to inform you that your table :tableTitle was not approved.',
        'table_title' => 'Table',
        'reason_label' => 'Reason',
        'edit_table' => 'Edit table',
        'outro' => 'You can modify your table and submit it again for review.',
    ],

    'campaign_moderation_approved' => [
        'subject' => 'Your campaign has been approved: :campaignTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'Your campaign :campaignTitle has been approved and is now published.',
        'notes_label' => 'Moderator notes',
        'view_campaign' => 'View campaign',
        'outro' => 'Thank you for contributing to the community!',
    ],

    'campaign_moderation_rejected' => [
        'subject' => 'Your campaign has not been approved: :campaignTitle',
        'greeting' => 'Hello :name,',
        'intro' => 'We are sorry to let you know that your campaign :campaignTitle has not been approved.',
        'reason_label' => 'Reason',
        'edit_campaign' => 'Edit campaign',
        'outro' => 'You can edit your campaign and send it for review again.',
    ],

    'table_reminder' => [
        'subject' => 'Reminder: :tableTitle, :date',
        'greeting' => 'Hello, :name!',
        'greeting_anonymous' => 'Hello!',
        'intro' => 'This is a reminder of your registration at the table ":tableTitle", which starts on :date.',
        'location' => 'Location',
        'view_table' => 'View table',
        'cancel' => 'If you can no longer come, cancel your registration from the table page to free the seat.',
        'cancel_guest' => 'If you can no longer come, cancel your registration to free the seat: :url',
    ],

    'campaign_sessions' => [
        'intro' => 'You are signed up for these sessions:',
        'waiting_suffix' => ' (on the waiting list, with priority as a roster member)',
        'no_sessions' => 'There are no sessions scheduled yet: we will let you know when the next one is published.',
        'absence_hint' => 'If you cannot make a session, withdraw from it on its page: you will stay in the campaign.',
    ],

    'campaign_session_scheduled' => [
        'subject' => 'New session of :campaignTitle: :date',
        'greeting' => 'Hello, :name!',
        'intro' => 'A new session of the campaign ":campaignTitle" has been scheduled and your seat is reserved.',
        'intro_waiting' => 'A new session of the campaign ":campaignTitle" has been scheduled. It is full: you are on the waiting list, with priority as a roster member.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'absence_hint' => 'If you cannot make a session, withdraw from it on its page: you will stay in the campaign.',
        'view_session' => 'View session',
    ],

    'campaign_session_absence' => [
        'subject' => 'Absence noted: :tableTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'We have noted that you will not attend this session of the campaign ":campaignTitle". You are still in the campaign and its other sessions.',
        'intro_no_campaign' => 'We have noted that you will not attend this session. You are still in the campaign and its other sessions.',
        'table_title' => 'Table',
        'table_date' => 'Date',
        'table_location' => 'Location',
        'rejoin_hint' => 'If you can make it after all, sign up again on the session page with "Sign me up again" while there are free seats and registrations are still open.',
        'view_session' => 'View session',
    ],

    'campaign_join_request_received' => [
        'subject' => 'Request to join :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => ':player wants to join the campaign ":campaignTitle".',
        'message' => 'Message: ":message"',
        'review_requests' => 'Review requests',
    ],

    'campaign_join_request_accepted' => [
        'subject' => 'You are now part of :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'The direction has accepted your request to join the campaign ":campaignTitle".',
        'view_campaign' => 'View campaign',
    ],

    'campaign_join_request_rejected' => [
        'subject' => 'Request for :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'The direction has not accepted your request to join the campaign ":campaignTitle".',
        'reason' => 'Reason: :reason',
        'view_campaign' => 'View campaign',
    ],

    'campaign_roster_added' => [
        'subject' => 'You have been added to :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'The direction has added you to the roster of the campaign ":campaignTitle".',
        'view_campaign' => 'View campaign',
    ],

    'campaign_roster_removed' => [
        'subject' => 'You are no longer part of :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => 'The direction has removed you from the roster of the campaign ":campaignTitle". Your seats in the upcoming sessions have been freed.',
        'view_campaign' => 'View campaign',
    ],

    'campaign_player_left' => [
        'subject' => ':player has left :campaignTitle',
        'greeting' => 'Hello, :name!',
        'intro' => ':player has left the roster of the campaign ":campaignTitle". Their seats in the upcoming sessions have been freed.',
        'view_roster' => 'View roster',
    ],

    'campaign_invitation' => [
        'subject' => ':inviter invites you to the campaign ":campaignTitle"',
        'greeting' => 'Hello!',
        'intro' => ':inviter invites you to join the campaign ":campaignTitle".',
        'view_campaign' => 'You can see the campaign page [here](:url).',
        'view_invitation' => 'View invitation',
        'reject' => 'If you do not want to join, open the invitation and press Reject: we will delete the invitation right away.',
        'expires' => 'Expires on :date.',
        'privacy_title' => '**Information about how we handle your email**',
        'privacy_controller' => 'Controller: :name.',
        'privacy_contact' => 'Contact: :email.',
        'privacy_dpo' => 'Data protection officer: :dpo.',
        'privacy_policy' => 'For your other rights, see the [privacy policy](:url).',
        // After the text of the association, whatever it says: rejecting deletes the invitation, never this
        'privacy_mail_log' => 'The log of the mails we send keeps your address, the subject and the delivery status :period.',
        'privacy_mail_log_days' => 'for :days days',
        'privacy_mail_log_unknown' => 'for a limited time',
        // Only while the site has no published policy: what art. 14 GDPR asks for and the policy would tell
        'privacy_recipients' => 'Recipients: the people who run the campaign, who can see which addresses were invited, and the providers that host the site and send its mail. Some providers may process data outside the European Economic Area, with the safeguards the GDPR requires.',
        'privacy_rights' => 'You can also ask us for a copy of your data, to correct it, to delete it or to restrict its use, and object to us using it.',
        'privacy_rights_write' => 'Write to us at the contact address above.',
        'privacy_rights_page' => '[Our page](:url) says how to contact us.',
        'privacy_complaint' => 'If you do not agree with how we handle it, you can complain to the Spanish Data Protection Agency (www.aepd.es).',
        // Inside the sentences of the legal text, for whoever invites without a name to show
        'privacy_unnamed_inviter' => 'the campaign direction',
        'privacy_default' => "Purpose: inviting you to this campaign.\n\nLegal basis: legitimate interest (art. 6.1.f GDPR) in sending you this invitation, which :inviter asked us to send you with your permission.\n\nSource: :inviter gave it to us.\n\nRetention: we keep the invitation until you accept it, reject it or it expires, at most :days days. We also keep, for 30 days, a fingerprint of the email (pseudonymised data that does not reveal it), only to limit how many invitations are sent.\n\nRights: you can reject the invitation, and we delete it at once.",
        'notice_label' => 'Campaign invitation email',
        'notice_help' => 'Data protection block of the email received by a person invited to a campaign.',
        // Added to the line above while the text of the association keeps a promise of an older template
        'notice_help_outdated' => 'Your text says that rejecting the invitation deletes the email at once, but the log of mails keeps it for a while. Change it or restore the default text.',
        'preview_campaign' => 'Sample campaign',
    ],

    'campaign_invitation_accepted' => [
        'subject' => ':player has accepted your invitation to ":campaignTitle"',
        'greeting' => 'Hello, :name!',
        'intro' => ':player has accepted your invitation and is now on the roster of the campaign ":campaignTitle".',
        'view_roster' => 'View roster',
    ],
    // Mail categories in the «Avisos» tab of the account settings
    'categories' => [
        'section' => 'Game tables',
        'sign_ups' => [
            'label' => 'My sign-ups',
            'description' => 'Confirmations of your sign-ups and cancellations in games and campaigns, seats freed up for you, absences and cancellations.',
            'reason' => 'They confirm something you did or change your plans.',
        ],
        'reminders' => [
            'label' => 'Game reminders',
            'description' => 'A notice before each game you have a seat in.',
        ],
        'campaign_news' => [
            'label' => 'News from my campaigns',
            'description' => 'Campaign invitations and new sessions of the campaigns you play in.',
        ],
        'direction' => [
            'label' => 'Notices as game master',
            'description' => 'Sign-ups, cancellations and waiting list of your games, and requests, accepted invitations and departures in your campaigns.',
        ],
        'proposals' => [
            'label' => 'Review of my proposals',
            'description' => 'Whether the table or campaign you proposed on the website is published or not.',
            'reason' => 'They tell you whether what you proposed is published.',
        ],
        'moderation' => [
            'label' => 'Tables and campaigns to review',
            'description' => 'Tables and campaigns proposed on the website that are waiting for moderation, and those that lose someone who runs them because their account is no longer active.',
        ],
    ],

    // The mails to people taking part, editable from the panel (game-tables#376)
    'editable' => [
        'registration' => [
            'label' => 'Table registration',
            'description' => 'Sent as soon as someone signs up for a table, with an account or as a guest: it tells them whether they have a spot, are on the waiting list or wait for the game master. Today the closing line only reaches people with a spot and an account. A customized one also reaches pending registrations, the waiting list and guests.',
        ],
        'participant_confirmed' => [
            'label' => 'Registration confirmed',
            'description' => 'Sent when the game master confirms a pending registration.',
        ],
        'table_reminder' => [
            'label' => 'Table reminder',
            'description' => 'Sent to everyone with a confirmed spot a few hours before the table starts.',
        ],
        'campaign_session_scheduled' => [
            'label' => 'New campaign session',
            'description' => 'Sent to the campaign roster when a session is scheduled. Your text replaces the hint on how to skip a session.',
        ],
        'waiting_list_promotion' => [
            'label' => 'Spot available',
            'description' => 'Sent to whoever was on the waiting list when a spot opens up.',
        ],
        'table_cancelled' => [
            'label' => 'Table cancelled',
            'description' => 'Sent to everyone registered when the table is cancelled.',
        ],
        'participant_rejected' => [
            'label' => 'Registration rejected',
            'description' => 'Sent when the game master rejects a registration.',
        ],
        'placeholders' => [
            'name' => 'Name of the recipient',
            'site' => 'Site name',
            'table' => 'Table title',
            'date' => 'Table date and time',
            'location' => 'Table location',
            'role' => 'Role at the table (player or spectator)',
            'status' => 'Registration status',
            'table_url' => 'Link to the table',
            'campaign' => 'Campaign title',
            'session' => 'Session title',
            'session_url' => 'Link to the session',
            'reason' => 'Reason for the rejection',
        ],
        'variants' => [
            'account_confirmed' => 'With an account, spot confirmed',
            'account_waiting_list' => 'With an account, on the waiting list',
            'account_pending' => 'With an account, pending confirmation',
            'account' => 'With an account',
            'guest' => 'Guest',
            'seat' => 'With a spot',
            'waiting_list' => 'On the waiting list',
            'promotion_confirmed' => 'Spot confirmed',
            'promotion_pending' => 'Waiting for the game master',
        ],
        'sample' => [
            'name' => 'Ana',
            'table' => 'Mystery at the manor',
            'campaign' => 'Chronicles of the valley',
            'location' => 'Main room',
            'reason' => 'The table is already full.',
            'participant_information' => "Bring your character sheet printed.\n\nThe game is in room 3: ring the bell when you arrive.",
        ],
    ],
];
