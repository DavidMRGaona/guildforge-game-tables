<?php

declare(strict_types=1);

return [
    // The association member role when the site has none usable (AssociationRoleNameInterface)
    'association_role_fallback' => 'member',

    // Whoever directs reads this instead of the account name, which never leaves the team
    'no_public_name' => 'Participant without a public name',

    /*
    |--------------------------------------------------------------------------
    | Navigation & UI Labels
    |--------------------------------------------------------------------------
    */
    'navigation_group' => 'Game tables',

    'navigation' => [
        'group' => 'Game tables',
        'tables' => 'Tables',
        'campaigns' => 'Campaigns',
        'game_systems' => 'Game systems',
        'publishers' => 'Publishers',
        'content_warnings' => 'Content warnings',
        'genres' => 'Genres',
        'settings' => 'Tables',
        'config' => 'Configuration',
    ],

    'routes' => [
        'tables' => 'Game tables',
        'tables_calendar' => 'Game table calendar',
        'campaigns' => 'Campaigns',
    ],

    // Panel media library (core): origin and role of the images of tables and campaigns
    'media' => [
        'sources' => [
            'tables' => 'Tables',
            'campaigns' => 'Campaigns',
        ],
        'roles' => [
            'image' => 'Image',
        ],
        // Title of a usage whose image the library hides: the record is not published yet
        'unpublished_table' => 'Unpublished table',
        'unpublished_campaign' => 'Unpublished campaign',
    ],

    // Site search (core): group, one result and the tag of results that are over
    'search' => [
        'tables' => [
            'label' => 'Tables',
            'item' => 'Table',
            'past' => 'Played',
        ],
        'campaigns' => [
            'label' => 'Campaigns',
            'item' => 'Campaign',
            'past' => 'Finished',
        ],
    ],

    'linking' => [
        'game_table' => 'Game table',
        'campaign' => 'Campaign',
    ],

    'activity' => [
        'session_label' => 'Games played',
        'campaign_label' => 'Completed campaigns',
        'game_system' => 'Game system',
    ],
    'period_activities' => [
        'table_label' => 'Games',
        'campaign_session_label' => 'Campaign sessions',
        'online' => 'Online',
    ],
    'surveys' => [
        'source_label' => 'Game table',
        'campaign_session_label' => 'Campaign session',
        'campaign_label' => 'Campaign',
        'attributes' => [
            'game_system' => 'Game system',
            'table_format' => 'Format',
            'table_type' => 'Table type',
            'campaign' => 'Campaign',
            'frequency' => 'Frequency',
        ],
    ],

    'calendar' => [
        'source_label' => 'Game tables',
        'children' => '1 game|:count games',
        'meta' => [
            'game_system' => 'Game system',
            'game_master' => 'Game master',
            'players' => 'Players',
            'format' => 'Format',
        ],
    ],

    'model' => [
        'game_table' => [
            'singular' => 'Table',
            'plural' => 'Tables',
        ],
        'campaign' => [
            'singular' => 'Campaign',
            'plural' => 'Campaigns',
        ],
        'game_system' => [
            'singular' => 'Game system',
            'plural' => 'Game systems',
        ],
        'publisher' => [
            'singular' => 'Publisher',
            'plural' => 'Publishers',
        ],
        'content_warning' => [
            'singular' => 'Content warning',
            'plural' => 'Content warnings',
        ],
        'genre' => [
            'singular' => 'Genre',
            'plural' => 'Genres',
        ],
        'participant' => [
            'singular' => 'Participant',
            'plural' => 'Participants',
        ],
    ],

    'pages' => [
        'create_table' => 'Create table',
        'edit_table' => 'Edit table',
        'create_campaign' => 'Create campaign',
        'edit_campaign' => 'Edit campaign',
        'create_game_system' => 'Create game system',
        'edit_game_system' => 'Edit game system',
        'create_publisher' => 'Create publisher',
        'edit_publisher' => 'Edit publisher',
        'create_content_warning' => 'Create content warning',
        'edit_content_warning' => 'Edit content warning',
        'create_genre' => 'Create genre',
        'edit_genre' => 'Edit genre',
    ],

    /*
    |--------------------------------------------------------------------------
    | Publication lock
    |--------------------------------------------------------------------------
    */
    'publication_lock' => [
        'heading' => 'It cannot be published yet',
        'table_not_submitted' => 'This table was created on the website and its author has not sent it to review yet. It is published once they send it from "My tables" and it is approved. Until then nobody can publish it from the panel, whatever their role.',
        'table_returned' => 'This table was returned to its author to be corrected. It is published once they send it again from "My tables" and it is approved. Until then nobody can publish it from the panel, whatever their role.',
        'campaign_not_submitted' => 'This campaign was created on the website and its author has not sent it to review yet. It is published once they send it from "My campaigns" and it is approved. Until then nobody can publish it from the panel, whatever their role.',
        'campaign_returned' => 'This campaign was returned to its author to be corrected. It is published once they send it again from "My campaigns" and it is approved. Until then nobody can publish it from the panel, whatever their role.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tabs
    |--------------------------------------------------------------------------
    */
    'tabs' => [
        'basic_info' => 'Basic information',
        'direction' => 'Direction',
        'schedule' => 'Schedule and location',
        'capacity' => 'Capacity and requirements',
        'content' => 'Content and safety',
        'registration' => 'Registration',
        'publication' => 'Publication',
        'progress' => 'Progress',
    ],

    /*
    |--------------------------------------------------------------------------
    | Form Fields
    |--------------------------------------------------------------------------
    */
    'fields' => [
        'participant_information' => 'Information for participants',
        'participant_information_help' => 'What people signing up for this table should know: what to bring, how to get there, a link to the voice channel. Only people with a spot or on the waiting list and the game master see it, on the table page and in their emails. Text with links, no formatting. Whoever created the table on the site and its game masters can also change it from the site, without review.',
        'campaign_participant_information_help' => 'What the players of the campaign should know: what to bring, how to get there, a link to the voice channel. Only the roster and the direction see it, on the campaign page, on its sessions and in the session emails. Text with links, no formatting. The direction can also change it from the site, without review.',
        'genre' => 'Genre',
        'key' => 'Key',
        'color' => 'Colour',
        'usage' => 'Uses',
        'created_at' => 'Created',
        // GameSystem fields
        'name' => 'Name',
        'slug' => 'Slug',
        'description' => 'Description',
        'publisher' => 'Publisher',
        'edition' => 'Edition',
        'year' => 'Year',
        'logo_url' => 'Logo',
        'website_url' => 'Website',
        'is_active' => 'Active',

        // Publisher fields
        'country' => 'Country',
        'game_systems_count' => 'Systems',

        // ContentWarning fields
        'label' => 'Label',
        'severity' => 'Severity',
        'icon' => 'Icon',

        // GameTable fields
        'title' => 'Title',
        'game_system' => 'Game system',
        'campaign' => 'Campaign',
        'event' => 'Event',
        'game_master' => 'Game master',
        'synopsis' => 'Synopsis',
        'start_time' => 'Start date and time',
        'duration_minutes' => 'Duration (minutes)',
        'location' => 'Location',
        'online_url' => 'Online URL',
        'min_players' => 'Minimum players',
        'max_players' => 'Maximum players',
        'max_spectators' => 'Maximum spectators',
        'minimum_age' => 'Minimum age',
        'language' => 'Language',
        'table_type' => 'Table type',
        'table_type_from_campaign' => 'With a campaign, it is a campaign session. Remove the campaign to choose another type.',
        'table_format' => 'Format',
        'table_status' => 'Status',
        'genres' => 'Genres',
        'tone' => 'Tone',
        'experience_level' => 'Experience level',
        'character_creation' => 'Character creation',
        'safety_tools' => 'Safety tools',
        'content_warnings' => 'Content warnings',
        'custom_warnings' => 'Custom warnings',
        'registration_type' => 'Registration type',
        'members_early_access_days' => 'Early access days for the :role role',
        'registration_opens_at' => 'Registration opens',
        'registration_closes_at' => 'Registration closes',
        'registration_closes_at_help' => 'At the latest, the start of the table (or its end, if it admits registrations in play). Participants can always cancel only until the start.',
        'auto_confirm' => 'Auto confirm',
        'accepts_registrations_in_progress' => 'Allow registrations during the session',
        'accepts_registrations_in_progress_help' => 'Admits registrations from the start to the end of the session, even if "Start" was not pressed, only with free seats: no waiting list and no cancellations',
        'delegates_registrations' => 'The director manages registrations',
        'delegates_registrations_help' => 'Directors with an account can see who registered and approve or reject pending requests on the website. Staff keep all their permissions.',
        'notification_email' => 'Notification email',
        'notification_email_help' => 'Email address that gets the notices of registrations and cancellations',
        'is_published' => 'Published',
        'is_published_help' => 'Controls the public visibility of the table. Registrations open automatically based on configured dates.',
        'is_published_campaign_help' => 'Controls the public visibility of the campaign.',
        'is_published_not_submitted' => 'The author has not sent it to review yet.',
        'is_published_pending_review' => 'It is awaiting review: approve or reject it with "Approve" or "Reject".',
        'is_published_returned' => 'It was returned to its author, who has not sent it to review again yet.',
        'published_at' => 'Published date',
        'notes' => 'Notes',

        // Campaign fields
        'schedule_notes' => 'Schedule notes',
        'session_count' => 'Session count',
        'session_count_help' => 'Total number of planned sessions. Leave empty if not defined.',
        'current_session' => 'Current session',
        'current_session_help' => 'Use 0 for campaigns that have not started yet.',
        'frequency' => 'Frequency',
        'campaign_status' => 'Campaign status',
        'accepts_new_players' => 'Accepts new players',
        'accepts_new_players_help' => 'Indicates if the campaign is actively looking for new players.',
        'roster_access' => 'Who can request',
        'roster_access_help' => 'Who can ask to join the roster from the website.',

        // Participant fields
        'user' => 'User',
        'participant_role' => 'Role',
        'participant_status' => 'Status',
        'registered_at' => 'Registered at',
        'confirmed_at' => 'Confirmed at',
        'cancelled_at' => 'Cancelled at',
        'waiting_list_position' => 'Place on the waiting list',
        'player_notes' => 'Player notes',
        'gm_notes' => 'GM notes',

        // External person fields
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'phone' => 'Phone',

        // Game master fields
        'gm_type' => 'Type',
        'gm_type_user' => 'Platform user',
        'gm_type_external' => 'External person',
        'gm_role' => 'Role',
        'custom_title' => 'Custom title',
        'custom_title_placeholder' => 'E.g.: Dungeon Master, Narrator...',
        'custom_title_help' => 'Left empty, the main game master uses the game system title and a co-GM, "Co-GM"',
        'notify_by_email' => 'Notify by email',
        'is_name_public' => 'Name publicly visible',
        'is_name_public_help' => 'A registered user is shown by their public name, never by their account name. Without a public name, their title or role is shown until they choose one in their account settings.',
        'game_master_title' => 'Game master title',
        'game_master_title_help' => 'Shown for the main game master of its tables and campaigns when they have no title of their own. E.g.: Dungeon Master, Keeper, Narrator, Referee...',
        'publisher_is_active_help' => 'Only active publishers are offered when choosing the publisher of a game system. Systems that already have it keep it',

        // Participant type fields
        'participant_type' => 'Type',
        'participant_type_user' => 'Platform user',
        'participant_type_external' => 'External person',

        // Custom warnings
        'custom_warnings_placeholder' => 'Add custom warning',

        // Game masters
        'game_masters' => 'Game masters',
        'inherited_badge' => '(inherited)',
        'excluded_badge' => '(excluded)',
        'inherited_from_campaign' => 'Inherited from the campaign',
        'exclude_from_table' => 'Exclude from this table',
        'exclude_from_table_help' => 'The game master stays in the campaign but will not appear at this table',
        'kept_badge' => '(directed the campaign)',
        'kept_from_campaign' => 'Directed the campaign when this session was played',
        'exclude_kept_help' => 'They stay written here, but will not appear as game master of this session nor count in the activity report',
        'correct_played_sessions' => 'Change the sessions already played too',
        'correct_played_sessions_help' => 'Tick it only if the direction was wrong. Otherwise the completed sessions keep whoever directed them until now, and the new direction is for the ones still to be played. The ones that kept theirs in an earlier change stay the same: correct them in each session.',

        // Image
        'image' => 'Image',

        // Moderation fields
        'frontend_creation_status' => 'Moderation status',
        'moderation_notes' => 'Moderation notes',
        'created_from_web' => 'Created from the website',
        'rejection_reason' => 'Reason for the rejection',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sections
    |--------------------------------------------------------------------------
    */
    'sections' => [
        'basic_info' => 'Basic information',
        'game_details' => 'Game details',
        'schedule' => 'Schedule and location',
        'capacity' => 'Capacity',
        'requirements' => 'Requirements',
        'content' => 'Content',
        'safety' => 'Safety and warnings',
        'registration' => 'Registration',
        'publication' => 'Publication',
        'participants' => 'Participants',
        'campaign_info' => 'Campaign information',
        'game_masters' => 'Game masters',
    ],

    /*
    |--------------------------------------------------------------------------
    | Enums
    |--------------------------------------------------------------------------
    */
    'enums' => [
        'table_type' => [
            'one_shot' => 'One-shot',
            'adventure' => 'Adventure',
            'campaign_session' => 'Campaign session',
            'demo' => 'Demo',
            'tutorial' => 'Tutorial',
        ],
        'table_format' => [
            'in_person' => 'In person',
            'online' => 'Online',
            'hybrid' => 'Hybrid',
        ],
        'table_status' => [
            'draft' => 'Draft',
            'scheduled' => 'Scheduled',
            'full' => 'Full',
            'in_progress' => 'In progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ],
        'genre' => [
            'fantasy' => 'Fantasy',
            'horror' => 'Horror',
            'sci_fi' => 'Science fiction',
            'post_apocalyptic' => 'Post-apocalyptic',
            'cyberpunk' => 'Cyberpunk',
            'steampunk' => 'Steampunk',
            'historical' => 'Historical',
            'modern' => 'Modern',
            'superhero' => 'Superhero',
            'mystery' => 'Mystery',
            'western' => 'Western',
            'comedy' => 'Comedy',
            'other' => 'Other',
        ],
        'tone' => [
            'serious' => 'Serious',
            'light' => 'Light',
            'mixed' => 'Mixed',
            'dark' => 'Dark',
        ],
        'experience_level' => [
            'none' => 'No experience required',
            'beginner' => 'Beginner',
            'intermediate' => 'Intermediate',
            'advanced' => 'Advanced',
        ],
        'character_creation' => [
            'pre_generated' => 'Pre-generated characters',
            'bring_own' => 'Bring your own character',
            'create_at_table' => 'Create at table',
            'any' => 'Any',
        ],
        'safety_tool' => [
            'x_card' => 'X-Card',
            'lines_and_veils' => 'Lines and veils',
            'open_door' => 'Open door',
            'stars' => 'Stars and wishes',
            'support_flower' => 'Support flower',
            'script' => 'Script change',
            'roses' => 'Roses and thorns',
            'other' => 'Other',
        ],
        'registration_type' => [
            'everyone' => 'Open to everyone',
            'members_only' => 'Only the :role role',
            'invite' => 'Invite only',
        ],
        'participant_role' => [
            'game_master' => 'Game master',
            'co_gm' => 'Co-GM',
            'player' => 'Player',
            'spectator' => 'Spectator',
        ],
        'gm_role' => [
            'main' => 'Main game master',
            'co_gm' => 'Co-GM',
        ],
        'participant_status' => [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'waiting_list' => 'Waiting list',
            'cancelled' => 'Cancelled',
            'rejected' => 'Rejected',
            'no_show' => 'No show',
            'expired' => 'Expired',
        ],
        'campaign_status' => [
            'recruiting' => 'Recruiting',
            'active' => 'Active',
            'on_hold' => 'On hold',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ],
        'roster_access' => [
            'anyone' => 'Any account',
            'members_only' => 'Only the :role role',
        ],
        'join_request_status' => [
            'pending' => 'Pending',
            'accepted' => 'Accepted',
            'rejected' => 'Rejected',
            'withdrawn' => 'Withdrawn',
        ],
        'campaign_frequency' => [
            'weekly' => 'Weekly',
            'biweekly' => 'Biweekly',
            'monthly' => 'Monthly',
            'irregular' => 'Irregular',
        ],
        'warning_severity' => [
            'mild' => 'Mild',
            'moderate' => 'Moderate',
            'severe' => 'Severe',
        ],
        'creation_access_level' => [
            'registered' => 'Registered users',
            'role' => 'Users with a specific role',
            'permission' => 'Users with a permission',
        ],
        'frontend_creation_status' => [
            'draft' => 'Draft not sent',
            'pending_review' => 'Pending review',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ],
        'language' => [
            'es' => 'Spanish',
            'en' => 'English',
            'ca' => 'Catalan',
            'eu' => 'Basque',
            'gl' => 'Galician',
        ],
        'scheduling_mode' => [
            'free' => 'Free schedule',
            'free_description' => 'Tables can be scheduled at any time during the event',
            'slots' => 'Slot-based',
            'slots_description' => 'Tables are assigned to predefined time slots',
        ],
        'location_mode' => [
            'free' => 'Free choice',
            'free_description' => 'The table creator chooses the location',
            'fixed' => 'Fixed location',
            'fixed_description' => 'All tables use a predefined location',
            'event' => 'Event location',
            'event_description' => 'Tables use the event location',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Widgets
    |--------------------------------------------------------------------------
    */
    'widgets' => [
        'upcoming_tables' => [
            'title' => 'Upcoming tables',
            'no_tables' => 'No scheduled tables',
        ],
        'table_stats' => [
            'title' => 'Statistics',
            'total_tables' => 'Total tables',
            'upcoming_tables' => 'Upcoming tables',
            'active_campaigns' => 'Active campaigns',
            'total_participants' => 'Total participants',
        ],
        'popular_systems' => [
            'title' => 'Popular systems',
            'no_data' => 'No data available',
        ],
        'pending_moderation' => [
            'title' => 'Pending moderation',
            'type' => 'Type',
            'count' => ':count table(s) pending',
            'no_pending' => 'No tables or campaigns pending review',
            'view_all' => 'View all',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */
    'settings' => [
        'title' => 'Module settings',
        'sections' => [
            'membership' => 'Early access for the :role role',
            'registration' => 'Registrations',
            'guest_registrations' => 'Guest registrations',
            'automation' => 'Automation',
            'defaults' => 'Default values',
            'notifications' => 'Notifications',
            'campaign_notifications' => 'Campaign notifications',
            'campaign_notifications_description' => 'Emails about campaign rosters. Rosters start empty: nothing is sent until someone uses them.',
            'limits' => 'Limits',
            'frontend_creation' => 'Creation from the website',
            'frontend_creation_description' => 'Lets users create tables and campaigns from the public website',
        ],
        'fields' => [
            'membership_enabled' => 'Early access for the :role role',
            'membership_enabled_help' => 'Holders of the association member role chosen in the site settings can register before opening, by the early access days of each table. It does not depend on the memberships module',
            'waiting_list_enabled' => 'Waiting list',
            'waiting_list_enabled_help' => 'When the player seats are taken, players can join the waiting list. Each freed seat goes automatically to the first in the list until the table starts (or until registrations close, if that comes first). After that, automatic promotion stops and the game master can promote by hand. On tables with manual confirmation pending players hold seats and the promoted player waits for the game master to confirm them. Spectators have no waiting list',
            'auto_status_enabled' => 'Update the status of tables automatically',
            'auto_status_enabled_help' => 'Every five minutes, scheduled or full tables move to "In progress" at their start time and tables in progress move to "Completed" when they end (start plus duration). No emails are sent. Drafts and cancelled tables never change. When off, the status only changes with the Start and Complete actions of the panel',
            'early_access_days' => 'Early access days',
            'early_access_days_help' => 'Initial early access days of the :role role in each new table',
            'default_duration' => 'Default duration (minutes)',
            'default_min_players' => 'Default minimum players',
            'default_max_players' => 'Default maximum players',
            'default_max_spectators' => 'Default maximum spectators',
            'auto_confirm' => 'Auto confirm registrations',
            'auto_confirm_help' => 'Registrations are confirmed without GM intervention',
            'default_registration_type' => 'Default registration type',
            'notify_on_registration' => 'Notify on registration',
            'notify_on_cancellation' => 'Notify on cancellation',
            'notify_waiting_list' => 'Notify waiting list promotion',
            'notify_waiting_list_help' => 'Tells the directors and the table email. The person moved up from the waiting list always gets their own email.',
            'send_reminder' => 'Send a reminder before the table',
            'send_reminder_help' => 'An email to every confirmed participant (account or confirmed email) the given hours before the start. Off by default.',
            'reminder_hours_before' => 'Reminder lead time (hours)',
            'campaign_notify_session_scheduled' => 'Session scheduled (to the roster)',
            'campaign_notify_join_request_received' => 'Request received (to the direction)',
            'campaign_notify_join_request_accepted' => 'Request accepted',
            'campaign_notify_join_request_rejected' => 'Request rejected',
            'campaign_notify_roster_added' => 'Added to the roster',
            'campaign_notify_invitation_accepted' => 'Invitation accepted (to the direction)',
            'campaign_notify_roster_removed' => 'Removed from the roster',
            'campaign_notify_player_left' => 'Left the roster (to the direction)',
            'max_players_limit' => 'Maximum players limit',
            'max_spectators_limit' => 'Maximum spectators limit',
            'max_duration' => 'Maximum duration (minutes)',
            'guest_confirmation_mode' => 'Seat while not confirmed',
            'guest_hold_hours' => 'Confirmation deadline (hours)',
            'guest_max_unconfirmed_held' => 'Maximum unconfirmed seats per table',
            'guest_max_unconfirmed_held_help' => 'Unconfirmed guest registrations beyond this number wait without taking a seat.',
            'guest_accounts_mode' => 'Email with a registered account',
            'guest_rate_per_minute' => 'Guest registrations per minute and connection',
            'guest_rate_per_hour' => 'Guest registrations per hour and connection',
            'duplicate_window_hours' => '"Possible duplicate" window (hours)',
            // Frontend creation fields
            'frontend_creation_enabled' => 'Allow creation from the website',
            'frontend_creation_enabled_help' => 'Lets users create tables from the public website',
            'allowed_content' => 'Allowed content',
            'access_level' => 'Access level',
            'access_level_help' => 'Who can create content from the website',
            'allowed_roles' => 'Allowed roles',
            'allowed_roles_help' => 'Only people with one of these roles can create from the website',
            'required_permission' => 'Required permission',
            'required_permission_help' => 'Only people with this permission can create from the website',
            'publication_mode' => 'Publication mode',
            'publication_mode_help' => 'How the tables created by users are published',
            'auto_publish_roles' => 'Roles that publish without review',
            'auto_publish_roles_help' => 'What people with any of these roles create on the site is published when they send it. Everybody else\'s goes to review.',
            'auto_publish_permissions' => 'Permissions that publish without review',
            'auto_publish_permissions_help' => 'What people with any of these permissions create is published without review too.',
        ],
        'validation' => [
            'auto_publish_needs_one' => 'Choose at least one role or permission that publishes without review.',
            'above_players_limit' => 'It cannot exceed the maximum players limit (:limit)',
            'above_spectators_limit' => 'It cannot exceed the maximum spectators limit (:limit)',
            'above_duration_limit' => 'It cannot exceed the maximum duration (:limit minutes)',
            'min_above_max_players' => 'It cannot exceed the default maximum players (:limit)',
        ],
        'guest_confirmation_mode' => [
            'hold' => 'Holds the seat with a deadline',
            'wait' => 'Takes no seat until confirmed',
        ],
        'guest_accounts_mode' => [
            'require_login' => 'Ask them to sign in',
            'allow_guest' => 'Allow as a guest unless that account is already registered',
        ],
        'allowed_content' => [
            'tables' => 'Tables only',
            'campaigns' => 'Campaigns only',
            'both' => 'Tables and campaigns',
        ],
        'access_level' => [
            'registered' => 'Registered users',
            'role' => 'Users with a specific role',
            'permission' => 'Users with a specific permission',
        ],
        'publication_mode' => [
            'auto' => 'Automatic publication',
            'approval' => 'Needs approval',
            'role_based' => 'Depending on the user\'s role',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    */
    'permissions' => [
        'gametables' => [
            'view_any' => 'View table list',
            'view' => 'View table',
            'create' => 'Create table',
            'update' => 'Edit table',
            'delete' => 'Delete table',
        ],
        'campaigns' => [
            'view_any' => 'View campaign list',
            'view' => 'View campaign',
            'create' => 'Create campaign',
            'update' => 'Edit campaign',
            'delete' => 'Delete campaign',
        ],
        'gamesystems' => [
            'view_any' => 'View game systems',
            'manage' => 'Manage game systems',
        ],
        'contentwarnings' => [
            'view_any' => 'View content warnings',
            'manage' => 'Manage content warnings',
        ],
        'genres' => [
            'view_any' => 'View genres',
            'manage' => 'Manage genres',
        ],
        'settings' => 'Configure table module',
    ],

    /*
    |--------------------------------------------------------------------------
    | Actions
    |--------------------------------------------------------------------------
    */
    'actions' => [
        'publish' => 'Publish',
        'unpublish' => 'Unpublish',
        'start' => 'Start',
        'start_confirmation_title' => 'Start this table?',
        'start_confirmation_description' => 'The table will be "In progress". Afterwards it can only be completed or cancelled.',
        'start_confirmation_check' => 'I understand the table cannot go back to "Scheduled"',
        'start_confirm' => 'Yes, start table',
        'complete' => 'Complete',
        'complete_confirmation_title' => 'Complete this table?',
        'complete_confirmation_description' => 'The table will be completed and its status will not change again.',
        'complete_confirmation_check' => 'I understand this cannot be undone',
        'complete_confirm' => 'Yes, complete table',
        'cancel' => 'Cancel table',
        'cancel_confirmation_title' => 'Cancel this table?',
        'cancel_confirmation_description' => 'This will cancel the table and notify every registered participant. This cannot be undone.',
        'cancel_confirmation_check' => 'I understand every registration will be cancelled, participants will be emailed and this cannot be undone',
        'cancel_confirm' => 'Yes, cancel table',
        'delete_confirmation_check' => 'I understand the table will be deleted for good and this cannot be undone',
        'create_publisher' => 'Create publisher',
        'add_game_master' => 'Add game master',
        'view' => 'View',
    ],

    'bulk_actions' => [
        'approve' => 'Approve',
        'reject' => 'Reject',
        'approved_count' => ':count table(s) approved',
        'rejected_count' => ':count table(s) rejected',
        'campaigns_approved_count' => ':count campaign(s) approved',
        'campaigns_rejected_count' => ':count campaign(s) rejected',
    ],

    'table_tabs' => [
        'all' => 'All',
        'pending_moderation' => 'Pending moderation',
    ],

    'moderation' => [
        'approve' => 'Approve',
        'reject' => 'Reject',
        'approve_confirmation' => 'Approve this table?',
        'approve_description' => 'The table will be published and visible to all users.',
        'reject_confirmation' => 'Reject this table?',
        'reject_description' => 'The creator will be notified of the rejection with the reason provided.',
        'rejection_reason' => 'Rejection reason',
        'rejection_reason_placeholder' => 'Explain why this table is being rejected...',
        'campaign_approve_confirmation' => 'Approve this campaign?',
        'campaign_approve_description' => 'The campaign will be published and visible to all users.',
        'campaign_reject_confirmation' => 'Reject this campaign?',
        'campaign_reject_description' => 'The campaign will not be published. Its creator will see the reason in their campaigns.',
        'campaign_rejection_reason_placeholder' => 'Explain why this campaign is rejected...',
    ],

    /*
    |--------------------------------------------------------------------------
    | Messages
    |--------------------------------------------------------------------------
    */
    'cookies' => [
        'guest_registrations' => [
            'purpose' => 'Remembers which tables have a guest registration from this browser, to warn if someone tries to repeat it.',
            'duration' => '90 days',
        ],
    ],

    'messages' => [
        'registration' => [
            'success' => 'Registration successful',
            'cancelled' => 'Registration cancelled',
            'waiting_list' => 'Added to waiting list',
            'promoted' => 'Promoted from waiting list',
            'already_registered' => 'You are already registered for this table',
            'table_full' => 'The table is full',
            'registration_closed' => 'Registration is closed',
            'members_only' => 'This table is only for the :role role',
            'minimum_age' => 'You do not meet the minimum age requirement',
        ],
        'table' => [
            'published' => 'Table published successfully',
            'unpublished' => 'Table unpublished',
            'started' => 'Table started',
            'completed' => 'Table marked as completed',
            'cancelled' => 'Table cancelled',
        ],
        'registration_status' => [
            'opens_in' => 'Opens in :days days',
            'open_until' => 'Open until :date',
            'closed' => 'Closed',
            'member_early_access' => 'Early access active for the :role role',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | «Mis mesas» and «Mis campañas»: outcome of the author's changes
    |--------------------------------------------------------------------------
    */
    'frontend' => [
        'table_created' => 'Table created successfully',
        'table_created_published' => 'Table created and published: it is already visible.',
        'table_updated' => 'Table updated successfully',
        'table_deleted' => 'Table deleted successfully',
        'submitted_for_review' => 'Table sent for review',
        'table_published' => 'Table published successfully',
        'campaign_created' => 'Campaign created successfully',
        'campaign_created_published' => 'Campaign created and published: it is already visible.',
        'campaign_updated' => 'Campaign updated successfully',
        'campaign_deleted' => 'Campaign deleted successfully',
        'campaign_submitted_for_review' => 'Campaign sent for review',
        'campaign_published' => 'Campaign published successfully',
    ],

    /*
    |--------------------------------------------------------------------------
    | API Errors & Success Messages
    |--------------------------------------------------------------------------
    */
    'errors' => [
        'account_unavailable' => 'This account is no longer active',
        'not_pending' => 'This registration is no longer pending.',
        'table_locked_published' => 'This table is already published and can no longer be changed.',
        'table_locked_in_review' => 'This table has already been sent for review and can no longer be changed.',
        'table_locked' => 'This table has already been sent for review or published and can no longer be changed.',
        'campaign_locked_published' => 'This campaign is already published and can no longer be changed.',
        'campaign_locked_in_review' => 'This campaign has already been sent for review and can no longer be changed.',
        'campaign_locked' => 'This campaign has already been sent for review or published and can no longer be changed.',
        'unauthenticated' => 'You must be logged in to perform this action',
        'registration_closed' => 'Registration is closed',
        'registration_not_open' => 'Registration is not open yet',
        'table_started' => 'The session has already started',
        'table_ended' => 'The session has already ended',
        'table_full' => 'The table is full',
        'spectators_full' => 'No spectator seats are left',
        'already_registered' => 'You are already registered for this table',
        'user_already_registered' => 'This person is already registered for the table',
        'guest_already_registered' => 'This email is already registered for this table',
        'email_registered_as_guest' => 'There is already a registration with your email.',
        'email_has_account' => 'This email belongs to an account. Sign in to register.',
        'members_only' => 'This table is only for the :role role',
        'invitation_only' => 'This table is by invitation only: the organisation registers the players',
        'campaign_roster_only' => 'Only for the campaign roster',
        'guests_not_allowed' => 'This table does not allow guest registrations',
        'minimum_age' => 'You do not meet the minimum age requirement',
        'not_found' => 'Registration not found',
        'cannot_cancel' => 'Unable to cancel registration at this time',
        'cannot_cancel_started' => 'The session has already started: you can no longer cancel your registration',
        'cannot_mark_no_show' => 'Only a confirmed participant can be marked as a no-show, once the table has started',
        'table_not_found' => 'Table not found',
        'campaign_not_found' => 'Campaign not found',
        'invalid_token' => 'The cancellation link is invalid or has expired',
        'invalid_confirmation' => 'This link is no longer valid. If there are seats left, you can register again.',
        'confirmation_closed' => 'Registrations have already closed.',
        'confirmation_filled_up' => 'The table filled up while you were confirming.',
        'too_many_confirmation_attempts' => 'Too many attempts with this link. Wait a moment and try again.',
        'guest_rate_limited' => 'You have made too many registrations in a row. Wait a few minutes and try again.',
        'session_below_roster' => 'This session has fewer seats (:max) than the campaign roster (:count). Raise the maximum number of players before publishing it.',
    ],

    'success' => [
        'registered' => 'You have successfully registered',
        'waiting_list' => 'You have joined the waiting list (position :position). If a seat is freed before the table starts (or before registrations close, if that comes first), you will take it automatically and we will let you know by email.',
        'waiting_list_manual' => 'You have joined the waiting list (position :position). If a seat is freed before the table starts (or before registrations close, if that comes first), you will take it pending confirmation by the game master and we will let you know by email.',
        'cancelled' => 'Registration cancelled successfully',
        'guest_email_confirmed' => 'Your registration is confirmed. We have sent you an email with the details.',
        'guest_email_already_confirmed' => 'Your registration was already confirmed.',
        'guest_email_confirmed_pending' => 'You have confirmed your email. Your registration is pending approval by the organisation: we will let you know by email.',
        'guest_email_confirmed_waiting_list' => 'You have confirmed your email. You are on the waiting list (position :position): if a seat is freed, we will let you know by email.',
        'registration_linked' => 'You already had a guest registration. It is now on your account.',
        'registration_linked_waiting_list' => 'You already had a guest registration. It is now on your account. You are on the waiting list (position :position).',
        'guest_confirmation_pending' => 'You already have a pending registration: check your email.',
        'guest_confirmation_sent' => 'We have sent you an email to confirm the registration. Confirm it before :deadline or the seat will be released.',
        'guest_confirmation_sent_waiting_list' => 'We have sent you an email to confirm the registration. Confirm it before :deadline to keep your place :position on the waiting list.',
        'guest_confirmation_sent_unguaranteed' => 'We have sent you an email to confirm the registration. Your seat is not guaranteed until you confirm it.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament Notifications
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        'table_cancelled' => 'Table cancelled successfully',
        'table_approved' => 'Table approved successfully',
        'table_rejected' => 'Table rejected successfully',
        'campaign_approved' => 'Campaign approved successfully',
        'campaign_rejected' => 'Campaign rejected successfully',
        'status_already_changed' => 'The table is no longer in a status that allows this change',
        'campaign_status_already_changed' => 'The campaign is no longer in a status that allows this change',
        'campaign_direction_changed_elsewhere' => "The campaign's directors have changed",
        'table_direction_changed_elsewhere' => "The table's directors have changed",
        'direction_changed_elsewhere_help' => 'They have changed since you opened this page, so nothing has been saved. Reload the page to see who directs it now and make your changes again.',
    ],

    'game_system_deletion' => [
        'tables' => '1 table|:count tables',
        'campaigns' => '1 campaign|:count campaigns',
        'and' => ':first and :second',
        'in_use' => 'It is used by :usage, so it cannot be deleted. Deactivate it so it is no longer offered for new tables and campaigns. Those already using it do not change.',
        'in_use_inactive' => 'It is used by :usage, so it cannot be deleted. It is already deactivated: it is not offered for new tables and campaigns.',
        'deactivate' => 'Deactivate',
        'deactivated' => 'Game system deactivated',
        'not_deleted' => 'Not deleted: tables or campaigns use it',
        'bulk_not_deleted' => ':count system was not deleted because tables or campaigns use it. Deactivate it instead.|:count systems were not deleted because tables or campaigns use them. Deactivate them instead.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Genres (catalog)
    |--------------------------------------------------------------------------
    */
    'genres' => [
        'key_help_create' => 'Tables and campaigns store it, and it cannot change later. It is suggested from the name: lower case without accents, digits and underscores, starting with a letter.',
        'key_help_edit' => 'Tables and campaigns store this key, so it cannot change.',
        'active_help' => 'A deactivated genre is no longer offered on forms. Tables and campaigns that have it keep it.',
        'name_taken' => 'There is already a genre with that name.',
        'colors' => [
            'primary' => 'Main colour',
            'info' => 'Blue',
            'success' => 'Green',
            'warning' => 'Yellow',
            'danger' => 'Red',
            'gray' => 'Grey',
        ],
    ],

    'genre_deletion' => [
        'tables' => '1 table|:count tables',
        'campaigns' => '1 campaign|:count campaigns',
        'and' => ':first and :second',
        'in_use' => 'It is on :usage, so it cannot be deleted. Deactivate it so it is no longer offered on forms. Those that have it keep it.',
        'in_use_inactive' => 'It is on :usage, so it cannot be deleted. It is already deactivated: it is not offered on forms.',
        'deactivate' => 'Deactivate',
        'deactivated' => 'Genre deactivated',
        'not_deleted' => 'Not deleted: tables or campaigns have it',
        'bulk_not_deleted' => ':count genre was not deleted because tables or campaigns have it. Deactivate it instead.|:count genres were not deleted because tables or campaigns have them. Deactivate them instead.',
        'confirmation_check' => 'I understand the genre will be deleted and that this cannot be undone',
    ],

    /*
    |--------------------------------------------------------------------------
    | Event proposal request (core#581)
    |--------------------------------------------------------------------------
    */
    'proposal_request' => [
        'label' => 'Tabletop role-playing tables',
        'question' => 'Will there be tabletop role-playing tables?',
        'note' => 'Note for the administration',
        'note_help' => 'For example, the time slots or the space you would need.',
        'with_note' => 'Tabletop role-playing tables: :note',
        'already_configured' => 'The event already has its tables configured.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation Messages
    |--------------------------------------------------------------------------
    */
    'validation' => [
        'invalid_role' => 'The selected role is not valid',
        'notes_max' => 'The notes cannot be longer than 500 characters',
        'first_name_required' => 'The name is required',
        'first_name_max' => 'The name cannot be longer than 100 characters',
        'email_required' => 'The email is required.',
        'email_invalid' => 'The email is not valid.',
        'invitation_consent_required' => 'Confirm that this person has given you permission to invite them.',
        'phone_max' => 'The phone cannot be longer than 20 characters',
        'gdpr_consent_required' => 'You must accept the privacy policy to continue',
        'data_consent_required' => 'You must accept the processing of your data to continue',
        'title_required' => 'Title is required',
        'title_min' => 'Title must be at least 5 characters',
        'starts_at_future' => 'Start date must be in the future',
        'starts_at_not_a_slot' => 'Choose one of the event time slots',
        'time_slot_full' => 'The ":slot" time slot takes no more tables',
        'min_players_lte_max' => 'Minimum players cannot be greater than maximum',
        'max_players_gte_min' => 'Maximum players must be greater than or equal to minimum',
        'language_required' => 'Language is required',
        'experience_level_required' => 'Experience level is required',
        'character_creation_required' => 'Character creation type is required',
        'campaign_required' => 'Choose the campaign of the session.',
        'location_or_online_url_required' => 'Give the location or the online session link.',
        'co_director_first_name_required' => 'The co-GM first name is required.',
        'co_director_email_required' => 'The co-GM email is required.',
        'co_directors_consent_required' => 'Confirm that the co-GMs have given you permission to give their details.',
        'campaign_not_owned' => 'You can only link the table to a campaign you direct.',
        'max_players_below_roster' => 'The maximum number of players cannot be lower than the campaign roster (:count).',
        'join_message_max' => 'The message may not be longer than 500 characters.',
        'rejection_reason_max' => 'The reason may not be longer than 500 characters.',
        'delegated_directors_need_accounts' => 'For the director to manage registrations, every director must be linked to an account on the site. Choose :name\'s account.',
        'event_not_open' => 'You can only link the table to an event open to new tables',
        'registration_closes_after_start' => 'Registrations cannot close after the table starts (:date)',
        'registration_closes_after_end' => 'Registrations cannot close after the session ends (:date)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Relation Managers
    |--------------------------------------------------------------------------
    */
    'relation_managers' => [
        'roster' => [
            'title' => 'Roster',
            'name' => 'Name',
            'email' => 'Email',
            'since' => 'In the roster since',
            'remove' => 'Remove',
            'remove_description' => 'They will lose their seats in the upcoming sessions and will receive an email.',
        ],
        'invitations' => [
            'title' => 'Invitations',
            'email' => 'Email',
            'invited_by' => 'Invited by',
            'send_count' => 'Sends',
            'expires_at' => 'Expires',
            'invite' => 'Invite player',
            'consent' => 'I confirm that this person has given me permission to use their email to invite them to the campaign.',
            'resend' => 'Resend',
            'cancel' => 'Cancel',
            'cancel_description' => 'The invitation will no longer be valid.',
            'more_than_seats' => 'There are more pending invitations than free seats. Whoever accepts first gets in.',
        ],
        'join_requests' => [
            'title' => 'Requests',
            'player' => 'Player',
            'message' => 'Message',
            'status' => 'Status',
            'requested_at' => 'Requested on',
            'accept' => 'Accept',
            'reject' => 'Reject',
            'reason' => 'Reason (optional)',
        ],
        'participants' => [
            'title' => 'Participants',
            'add' => 'Add participant',
            'confirm' => 'Confirm',
            'reject' => 'Reject',
            'reject_reason' => 'Reason (optional)',
            'promote' => 'Promote',
            'cancel_registration' => 'Cancel registration',
            'cancel_registration_description' => 'Their seat is freed (and, where it applies, the first person on the waiting list takes it). They will be told by email that the organizers have cancelled their registration.',
            'no_show' => 'No-show',
            'no_show_description' => 'They are marked as a no-show. No email is sent and nobody is promoted from the waiting list.',
            'move_to_waiting' => 'Move to waiting list',
            'confirm_email' => 'Mark email as confirmed',
            'confirm_email_description' => 'The guest\'s email will be taken as confirmed, as if they had followed the link, and they will get the registration email.',
            'flags' => [
                'label' => 'Flags',
                'email_unconfirmed' => 'Email not confirmed',
                'expires_at' => 'Expires on :date',
                'possible_duplicate' => 'Possible duplicate',
                'possible_duplicate_tooltip' => 'Another registration at this table was made from the same connection and browser :hours h apart or less',
            ],
            'delete_not_allowed' => 'Not deleted: the registration is no longer cancelled, rejected or expired',
            'bulk_delete' => [
                'deleted' => '{1} 1 registration deleted|[2,*] :count registrations deleted',
                'none_deleted' => 'No registration deleted',
                'skipped' => '{1} 1 registration was not deleted: only cancelled, rejected or expired ones can be deleted. Cancel it first with "Cancel registration".|[2,*] :count registrations were not deleted: only cancelled, rejected or expired ones can be deleted. Cancel them first with "Cancel registration".',
                'failed' => '{1} 1 registration could not be deleted because of an error.|[2,*] :count registrations could not be deleted because of an error.',
            ],
        ],
        'sessions' => [
            'title' => 'Sessions',
        ],
        'status_log' => [
            'title' => 'Registration history',
            'when' => 'Date',
            'participant' => 'Participant',
            'change' => 'Change',
            'actor' => 'Done by',
            'reason' => 'Reason',
            'system' => 'System',
            'by_participant' => 'The participant themselves',
            'deleted_account' => 'Deleted account',
            'registered' => 'Registration',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Registration Types
    |--------------------------------------------------------------------------
    */
    'registration_types' => [
        'everyone' => 'Open to everyone',
        'members_only' => 'Only the :role role',
    ],

    /*
    |--------------------------------------------------------------------------
    | Event Game Table Configuration
    |--------------------------------------------------------------------------
    */
    'event_config' => [
        'title' => 'Game tables configuration',
        'general' => 'General',
        'tables_enabled' => 'Enable tables for this event',
        'tables_enabled_help' => 'Allows game tables to be created within this event',

        // Scheduling
        'scheduling' => 'Scheduling',
        'scheduling_mode' => 'Scheduling mode',
        'time_slots' => 'Time slots',
        'time_slot_label' => 'Slot name',
        'time_slot_day' => 'Day',
        'start_time' => 'Start time',
        'end_time' => 'End time',
        'max_tables' => 'Maximum tables',

        // Location
        'location' => 'Location',
        'location_mode' => 'Location mode',
        'fixed_location' => 'Fixed location',
        'fixed_location_help' => 'All tables will be located here',

        // Eligibility override
        'eligibility_override' => 'Override eligibility',
        'eligibility_override_description' => 'Override the global configuration for who can create tables',
        'eligibility_override_enabled' => 'Use event configuration',
        'eligibility_override_enabled_help' => 'Ignores global settings for this event',
        'eligibility_access_level' => 'Access level',
        'eligibility_allowed_roles' => 'Allowed roles',
        'eligibility_required_permission' => 'Required permission',
        'eligibility_required_permission_help' => 'Only people holding this permission can create tables in this event',

        // Table creation
        'table_creation' => 'Table creation',

        // Early access
        'early_access' => 'Early access',
        'early_access_description' => 'Allows certain users to create tables before the general opening date',
        'early_access_enabled' => 'Enable early access',
        'early_access_enabled_help' => 'Users with special roles/permissions can create tables before others',
        'creation_opens_at' => 'General opening date',
        'creation_opens_at_help' => 'Date from which all eligible users can create tables',
        'early_access_type' => 'Early access type',
        'early_access_roles' => 'Roles with early access',
        'early_access_roles_help' => 'Users with these roles can create tables earlier',
        'early_access_permission' => 'Early access permission',
        'early_access_permission_help' => 'Users with this permission can create tables earlier',
        'early_access_days_before' => 'Days advantage',
        'early_access_days_before_help' => 'Number of days before general opening they can create tables',

        // Actions
        'save' => 'Save configuration',
        'saved' => 'Configuration saved',
    ],

    /*
    |--------------------------------------------------------------------------
    | Guest confirmation page
    |--------------------------------------------------------------------------
    */
    'confirm_registration' => [
        // The state shown until the guest follows the emailed link
        'awaiting_email' => 'Awaiting confirmation',
    ],

    'join_conversation' => [
        'label' => 'Request to join a campaign',
        'title_requester' => 'Your request to ":title"',
        'title_direction' => 'Request from :name to ":title"',
        'someone' => 'Someone',
        'direction' => 'The campaign’s direction',
        'closed' => [
            'accepted' => 'The request was accepted',
            'rejected' => 'The request was rejected',
            'withdrawn' => 'The request was withdrawn',
        ],
    ],
    'roster' => [
        'errors' => [
            'unavailable' => 'This campaign is not published.',
            'finished' => 'The campaign has ended: its roster no longer changes.',
            'not_accepting' => 'This campaign is not accepting new players.',
            'roster_full' => 'The roster is full.',
            'members_only' => 'This campaign only accepts requests from the :role role.',
            'invite_not_accepting' => 'This campaign is not accepting new players: no invitations can be sent while that holds.',
            'invite_members_only' => 'This campaign only admits the :role role, and that account does not have it.',
            'invitee_not_accepting' => 'This campaign is not accepting new players right now, so you cannot accept the invitation. It stays available until it expires.',
            'invitee_members_only' => 'This campaign only admits the :role role, so you cannot accept the invitation until you have it. It stays available until it expires.',
            'accept_not_accepting' => 'This campaign is not accepting new players right now, so the request cannot be accepted. It stays pending until the campaign accepts them again.',
            'accept_members_only' => 'This campaign only admits the :role role, and that account does not have it, so the request cannot be accepted. It stays pending.',
            'already_member' => 'You are already part of the roster.',
            'account_already_member' => 'That account is already part of the roster.',
            'request_pending' => 'You already have a pending request.',
            'invitation_pending' => 'There is already a pending invitation for that email.',
            'invitation_limit' => 'No more invitations can be sent to this email for this campaign for now.',
            'invitation_too_soon' => 'At least 24 hours must pass since the last send before sending it again.',
            'invitation_not_found' => 'This invitation is no longer available: it may have expired, been rejected or been accepted.',
            'invitation_other_account' => 'This invitation is for another email.',
            'email_not_verified' => 'Verify your email to see and accept your invitations.',
            'is_director' => 'Whoever runs the campaign cannot join the roster as a player.',
            'account_not_found' => 'That account could not be added. Check the email.',
            'not_pending' => 'This request is no longer pending.',
            'not_member' => 'That person is not part of the roster.',
            'max_below_roster' => 'The maximum number of players cannot be lower than the current roster (:count).',
            'session_not_in_campaign' => 'That session does not belong to this campaign.',
            'session_started' => 'The session has already started.',
            'nothing_to_change' => 'There is nothing to change in that session.',
            'not_member_self' => 'You are not part of the roster of this campaign.',
            'too_many_requests' => 'You have sent too many requests in a row. Wait a few minutes and try again.',
            'too_many_additions' => 'You have sent too many invitations in a row. Wait a minute and try again.',
        ],
        'success' => [
            'requested' => 'Request sent. The direction will let you know by email.',
            'withdrawn' => 'Request withdrawn.',
            'accepted' => 'Request accepted.',
            'rejected' => 'Request rejected.',
            'added' => 'Player added to the roster.',
            'removed' => 'Player removed from the roster.',
            'left' => 'You have left the campaign.',
            'settings_saved' => 'Settings saved.',
            'invited' => 'Invitation sent to :email.',
            'invitation_resent' => 'Invitation resent.',
            'invitation_cancelled' => 'Invitation cancelled.',
            'invitation_accepted' => 'You are now part of the campaign.',
            'invitation_rejected' => 'Invitation declined. We have deleted your email from this invitation.',
            'absence_marked' => 'Absence marked.',
            'absence_cleared' => 'Absence cleared.',
            'rejoined' => 'You are registered for this session again.',
            'session_absence' => 'You have dropped out of this session. You are still in the campaign.',
        ],
    ],

    // The «Gestionar inscritos» page of a table's directors (errors.not_pending is the general one)
    'registrations' => [
        'errors' => [
            'awaiting_email' => 'This person has not confirmed their email yet. You can approve them once they do.',
            'too_many_actions' => 'You made too many changes in a row. Wait a minute and try again.',
            'table_closed' => 'This table has already ended or been cancelled.',
        ],
        'success' => [
            'approved' => 'You approved :name\'s registration.',
            'rejected' => 'You rejected :name\'s request.',
        ],
    ],

    // The sections and counters of the members' public profiles
    'profile_sections' => [
        'tables' => [
            'label' => 'Tables',
            'description' => 'The next tables you run and play in.',
        ],
        'played_tables' => [
            'label' => 'Latest games',
            'description' => 'The latest tables you played in. Only you and whoever manages those tables or campaigns see them.',
        ],
        'campaigns' => [
            'label' => 'Campaigns',
            'description' => 'The ongoing campaigns you run or play in.',
        ],
        'tables_run' => 'Tables run',
        'tables_played' => [
            'label' => 'Tables played',
            'description' => 'The tables and campaign sessions you have already played.',
        ],
        'campaign_count' => 'Campaigns',
    ],

    // Server-rendered page metadata (link previews and search engines)
    'seo' => [
        'tables_title' => 'Game tables',
        'tables_description' => 'Find and join role-playing sessions',
        'calendar_title' => 'Game table calendar',
        'campaigns_title' => 'Campaigns',
        'campaigns_description' => 'Explore the ongoing role-playing campaigns',
        'create_table_title' => 'Create table',
        'edit_table_title' => 'Edit table',
        'my_tables_title' => 'My game tables',
        'cancel_registration_title' => 'Cancel registration',
        'confirm_registration_title' => 'Confirm registration',
        'campaign_invitation_title' => 'Campaign invitation',
        'create_campaign_title' => 'Create campaign',
        'edit_campaign_title' => 'Edit campaign',
        'my_campaigns_title' => 'My campaigns',
        'roster_title' => 'Roster · :title',
        'registrations_title' => 'Registrations for :title',
    ],

    /*
    |--------------------------------------------------------------------------
    | Web form fields in validation messages (lowercase: they go inside a sentence)
    |--------------------------------------------------------------------------
    */
    'form_attributes' => [
        'game_system_id' => 'game system',
        'title' => 'title',
        'starts_at' => 'start date and time',
        'duration_minutes' => 'duration',
        'table_type' => 'game type',
        'table_format' => 'format',
        'min_players' => 'minimum players',
        'max_players' => 'maximum players',
        'max_spectators' => 'maximum spectators',
        'event_id' => 'event',
        'campaign_id' => 'campaign',
        'synopsis' => 'synopsis',
        'location' => 'location',
        'online_url' => 'online session link',
        'minimum_age' => 'minimum age',
        'language' => 'language',
        'genres' => 'genres',
        'genres_item' => 'genre',
        'tone' => 'tone of the game',
        'experience_level' => 'experience level',
        'character_creation' => 'character creation',
        'safety_tools' => 'safety tools',
        'safety_tools_item' => 'safety tool',
        'content_warning_ids' => 'content warnings',
        'content_warning_ids_item' => 'content warning',
        'custom_warnings' => 'custom warnings',
        'custom_warnings_item' => 'custom warning',
        'game_masters' => 'game masters',
        'game_masters_id' => 'co-GM identifier',
        'game_masters_user_id' => 'game master account',
        'game_masters_first_name' => 'co-GM first name',
        'game_masters_last_name' => 'co-GM last name',
        'game_masters_email' => 'co-GM email',
        'game_masters_phone' => 'game master phone',
        'game_masters_custom_title' => 'game master custom title',
        'game_masters_is_name_public' => 'show name publicly',
        'game_masters_role' => 'game master role',
        'gm_gdpr_consent' => 'co-GMs permission',
        'notes' => 'additional notes',
        'frequency' => 'session frequency',
        'schedule_notes' => 'schedule notes',
    ],

    // «Información para los inscritos» changed from the site (game-tables#376)
    'participant_information' => [
        'page_title' => 'Information for participants: :title',
        'saved' => 'Information for participants saved.',
        'too_many_changes' => 'You made too many changes in a row. Wait a moment and try again.',
    ],

    // The places left by an account that is gone (game-tables#418)
    'gone_account' => [
        // Why, in the registration history of the panel
        'reason' => 'The account is no longer active',
    ],
];
