/** A genre as a page draws it: its name and one of the theme's state colours */
export interface GenreBadgeData {
    key: string;
    label: string;
    color: string;
}

export interface GameSystem {
    id: string;
    name: string;
    slug: string;
    logoUrl: string | null;
}

export interface GameMaster {
    id: string;
    gameTableId: string;
    displayName: string;
    role: string;
    roleLabel: string;
    customTitle: string | null;
    isMain: boolean;
    isNamePublic: boolean;
}

/** What the public pages need to list a director, from a table or a campaign alike. */
export type ShownGameMaster = Pick<
    GameMaster,
    'id' | 'displayName' | 'customTitle' | 'isMain' | 'isNamePublic'
>;

export interface CampaignGameMaster {
    id: string;
    displayName: string;
    role: string;
    roleLabel: string;
    customTitle: string | null;
    isMain: boolean;
    isNamePublic: boolean;
}

export interface EventFilter {
    id: string;
    title: string;
    count: number;
}

export interface GameTableListItem {
    id: string;
    title: string;
    slug: string;
    gameSystemName: string;
    startsAt: string;
    durationMinutes: number;
    tableFormat: {
        value: string;
        label: string;
        color: string;
    };
    tableType: {
        value: string;
        label: string;
    };
    status: {
        value: string;
        label: string;
        color: string;
    };
    location: string | null;
    minPlayers: number;
    maxPlayers: number;
    currentPlayers: number;
    spotsAvailable: number;
    isFull: boolean;
    isPublished: boolean;
    mainGameMasterName: string;
    eventId: string | null;
    eventTitle: string | null;
    imagePublicId: string | null;
}

export interface Participant {
    id: string;
    gameTableId: string;
    userId: string;
    userName: string;
    role: string;
    roleLabel: string;
    roleColor: string;
    status: string;
    statusLabel: string;
    statusColor: string;
    waitingListPosition: number | null;
    notes: string | null;
    confirmedAt: string | null;
    createdAt: string;
}

/**
 * «Información para los inscritos» as its author or direction changes it from the site
 * (game-tables#376); sent only to them.
 */
export interface ParticipantInformationEditor {
    /** The text as written, null when there is none */
    text: string | null;
    /** Code points, a line break counting once */
    maxLength: number;
    /** Where the form is sent (PUT) */
    url: string;
}

/** The page where the author or direction changes it (game-tables#376) */
export interface ParticipantInformationPage {
    record: { kind: 'table' | 'campaign'; title: string };
    editor: ParticipantInformationEditor;
    /** The record's page when published, «Mis mesas» or «Mis campañas» otherwise */
    backUrl: string;
}

export interface GameTable {
    id: string;
    title: string;
    slug: string;
    synopsis: string | null;
    gameSystemId: string;
    gameSystemName: string;
    campaignId: string | null;
    campaignTitle: string | null;
    eventId: string | null;
    eventTitle: string | null;
    tableType: string;
    tableTypeLabel: string;
    tableFormat: string;
    tableFormatLabel: string;
    tableFormatColor: string;
    status: string;
    statusLabel: string;
    statusColor: string;
    startsAt: string;
    durationMinutes: number;
    location: string | null;
    minPlayers: number;
    maxPlayers: number;
    maxSpectators: number;
    minimumAge: number | null;
    language: string;
    languageLabel: string;
    experienceLevel: string | null;
    experienceLevelLabel: string | null;
    characterCreation: string | null;
    characterCreationLabel: string | null;
    genres: GenreBadgeData[];
    tone: string | null;
    toneLabel: string | null;
    safetyTools: string[];
    contentWarnings: string[];
    customWarnings: string[];
    registrationType: string;
    registrationTypeLabel: string;
    membersEarlyAccessDays: number;
    registrationOpensAt: string | null;
    registrationClosesAt: string | null;
    effectiveRegistrationClosesAt: string | null;
    autoConfirm: boolean;
    acceptsRegistrationsInProgress: boolean;
    isPublished: boolean;
    publishedAt: string | null;
    notes: string | null;
    imagePublicId: string | null;
    gameMasters: GameMaster[];
    mainGameMasterName: string;
    currentPlayers: number;
    currentSpectators: number;
    spotsAvailable: number;
    spectatorSpotsAvailable: number;
    waitingListCount: number;
    createdAt: string;
    updatedAt: string;
}

export interface CampaignListItem {
    id: string;
    title: string;
    slug: string;
    gameSystemName: string;
    status: string;
    statusLabel: string;
    statusColor: string;
    frequency: string | null;
    frequencyLabel: string | null;
    maxPlayers: number | null;
    currentPlayers: number;
    isRecruiting: boolean;
    acceptsNewPlayers: boolean;
    sessionCount: number | null;
    currentSession: number;
    totalSessions: number;
    imagePublicId: string | null;
    gameMasters: CampaignGameMaster[];
    mainGameMasterName: string;
    // Null for campaigns created before it was stored
    tableFormat: string | null;
    tableFormatLabel: string | null;
    tableFormatColor: string | null;
}

export interface Campaign {
    id: string;
    title: string;
    slug: string;
    description: string | null;
    gameSystemId: string;
    gameSystemName: string;
    status: string;
    statusLabel: string;
    statusColor: string;
    frequency: string | null;
    frequencyLabel: string | null;
    expectedDurationMonths: number | null;
    startDate: string | null;
    endDate: string | null;
    maxPlayers: number | null;
    currentPlayers: number;
    spotsAvailable: number | null;
    isRecruiting: boolean;
    acceptsNewPlayers: boolean;
    sessionCount: number | null;
    currentSession: number;
    recruitmentMessage: string | null;
    settings: string | null;
    themes: string[];
    safetyTools: string[];
    contentWarnings: string[];
    customWarnings: string[];
    minimumAge: number | null;
    // Null (or empty) for campaigns created before these were stored
    minPlayers: number | null;
    tableFormat: string | null;
    tableFormatLabel: string | null;
    tableFormatColor: string | null;
    location: string | null;
    // Only for its directors and roster; null for anybody else
    onlineUrl: string | null;
    // True only for them, of a campaign played online without a link
    onlineUrlMissing: boolean;
    scheduleNotes: string | null;
    genres: GenreBadgeData[];
    tone: string | null;
    toneLabel: string | null;
    characterCreation: string | null;
    characterCreationLabel: string | null;
    language: string | null;
    languageLabel: string | null;
    experienceLevel: string | null;
    experienceLevelLabel: string | null;
    totalSessions: number;
    imagePublicId: string | null;
    gameMasters: CampaignGameMaster[];
    gameTables: GameTableListItem[];
    hasActiveOrUpcomingTables: boolean;
    mainGameMasterName: string;
    createdAt: string;
    updatedAt: string;
}

export interface FilterOption {
    value: string;
    label: string;
}

/** The campaign a tables list is narrowed to: only one with a public page, so the pill can name it. */
export interface CampaignFilter {
    id: string;
    title: string;
}

export interface GameTableFilters {
    systems?: string[];
    format?: string;
    status?: string;
    event?: string;
    campaign?: string;
    genre?: string | null;
}

export interface ProfileParticipationFilters {
    statuses: string[];
    roles: string[];
    systems: string[];
}

export interface ProfileParticipation {
    id: string;
    gameTableId: string;
    gameTableTitle: string;
    gameTableSlug: string;
    gameTableStartsAt: string | null;
    gameSystemName: string;
    role: string;
    roleKey: string;
    roleColor: string;
    status: string;
    statusKey: string;
    statusColor: string;
    waitingListPosition: number | null;
    isUpcoming: boolean;
}

export interface ProfileGameTablesData {
    upcoming: ProfileParticipation[];
    past: ProfileParticipation[];
    total: number;
}

export interface ProfileCreatedTable {
    id: string;
    title: string;
    slug: string | null;
    gameSystemName: string;
    startsAt: string | null;
    status: string;
    statusLabel: string;
    statusColor: string;
    isPublished: boolean;
    /** Whether the author may still edit it: a draft not sent to review */
    canEdit: boolean;
    /** Why the moderators rejected it, while the author may still change it */
    rejectionReason: string | null;
    tableFormat: string;
    tableFormatLabel: string;
    eventId: string | null;
    eventTitle: string | null;
    minPlayers: number;
    maxPlayers: number;
    currentPlayers: number;
}

export interface ProfileCreatedTablesData {
    tables: ProfileCreatedTable[];
    drafts: ProfileCreatedTable[];
    total: number;
    canCreate: boolean;
    /** Sending a draft publishes it at once instead of sending it to review */
    publishesWithoutReview: boolean;
}

/**
 * A director of a draft as its author edits it (FrontendCreationService::getDraftGameMasters()):
 * the author's own table, so the email and phone are included. `id` is null for an author who has
 * no director record on the table yet.
 */
export interface EditableGameMaster {
    id: string | null;
    user_id: string | null;
    first_name: string;
    last_name: string;
    email: string;
    phone: string;
    custom_title: string;
    is_name_public: boolean;
    role: 'main' | 'co_gm';
    /** Their data was erased: the form shows a guest and only lets the author remove them */
    is_anonymized: boolean;
}

/**
 * GameTable data as returned by GameTableResponseDTO::toArray() (snake_case keys).
 * Used for Edit form pre-population where data comes directly from DTO.
 */
export interface GameTableEditData {
    id: string;
    title: string;
    slug: string | null;
    synopsis: string | null;
    game_system_id: string;
    game_system_name: string;
    campaign_id: string | null;
    campaign_title: string | null;
    event_id: string | null;
    event_title: string | null;
    created_by: string;
    table_type: string;
    table_type_label: string;
    table_format: string;
    table_format_label: string;
    table_format_color: string;
    status: string;
    status_label: string;
    status_color: string;
    starts_at: string | null;
    duration_minutes: number;
    location: string | null;
    online_url: string | null;
    min_players: number;
    max_players: number;
    max_spectators: number;
    minimum_age: number | null;
    language: string;
    experience_level: string | null;
    experience_level_label: string | null;
    character_creation: string | null;
    character_creation_label: string | null;
    genres: Array<{ value: string; label: string }>;
    tone: string | null;
    tone_label: string | null;
    safety_tools: Array<{ value: string; label: string }>;
    content_warnings: string[];
    custom_warnings: string[];
    registration_type: string;
    registration_type_label: string;
    members_early_access_days: number;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    auto_confirm: boolean;
    accepts_registrations_in_progress: boolean;
    is_published: boolean;
    published_at: string | null;
    notes: string | null;
    image_public_id: string | null;
    game_masters: Array<{
        id: string;
        game_table_id: string;
        display_name: string;
        role: string;
        role_label: string;
        custom_title: string | null;
        is_main: boolean;
        is_name_public: boolean;
    }>;
    created_at: string | null;
    updated_at: string | null;
}

export interface ProfileCreatedCampaign {
    id: string;
    title: string;
    slug: string | null;
    gameSystemName: string;
    status: string;
    statusLabel: string;
    statusColor: string;
    frequency: string | null;
    frequencyLabel: string | null;
    isPublished: boolean;
    /** Whether the author may still edit it: a draft not sent to review */
    canEdit: boolean;
    /** Why the moderators rejected it, while the author may still change it */
    rejectionReason: string | null;
    /** The roster page, on a published campaign the user directs; null otherwise */
    rosterUrl: string | null;
    /** Requests awaiting an answer, with a rosterUrl (0 otherwise) */
    pendingRequests: number;
    isRecruiting: boolean;
    maxPlayers: number | null;
    currentPlayers: number;
}

export interface ProfileCreatedCampaignsData {
    campaigns: ProfileCreatedCampaign[];
    drafts: ProfileCreatedCampaign[];
    total: number;
    canCreate: boolean;
    /** Sending a draft publishes it at once instead of sending it to review */
    publishesWithoutReview: boolean;
}

/** A pending invitation in the profile: only what the section shows */
export interface ProfileCampaignInvitation {
    id: string;
    campaign_title: string;
    campaign_slug: string;
    inviter_name: string;
    // ISO 8601
    expires_at: string;
    // False while the campaign's rules turn the account away; the invitation stays
    can_accept: boolean;
    accept_refusal: string | null;
}

export interface ProfileCampaignInvitationsData {
    invitations: ProfileCampaignInvitation[];
    total: number;
}

// Re-export registration types for convenience
export type { EligibilityResponse, ParticipantData } from './registration';

/**
 * Props for the GameTables/Show page.
 */
export interface GameTableShowProps {
    table: GameTable;
    eligibility: import('./registration').EligibilityResponse | null;
    userRegistration: import('./registration').ParticipantData | null;
}

/**
 * Default values of the public table form (panel settings: Valores por defecto).
 */
export interface TableFormDefaults {
    duration_minutes: number;
    min_players: number;
    max_players: number;
    max_spectators: number;
}

/**
 * Upper bounds of the public table form (panel settings: Límites).
 */
export interface TableFormLimits {
    max_players: number;
    max_spectators: number;
    max_duration_minutes: number;
}

/**
 * A campaign the author may create sessions of (FrontendCreationService::getCreateFormData()):
 * the campaigns they direct that admit sessions, plus the one stored on an edited table.
 */
export interface SessionCampaignOption {
    id: string;
    name: string;
    game_system_id: string;
    max_players: number | null;
    roster_count: number;
    // Where the campaign is played, proposed to its new sessions; null when it has none
    table_format: string | null;
    location: string | null;
    online_url: string | null;
}

/** What choosing the campaign of a session fills in the table form; null leaves the field as it is. */
export interface SessionCampaignFill {
    gameSystemId: string;
    maxPlayers: number;
    tableFormat: string | null;
    location: string | null;
    onlineUrl: string | null;
}

/** What «Añadir sesión» (`/mesas/crear?campaign={id}`) fills in the table form. */
export interface TableFormPrefill {
    table_type: 'campaign_session';
    campaign_id: string;
}

/** Who may ask to join a campaign's roster (RosterAccess enum). */
export type RosterAccessValue = 'anyone' | 'members_only';

/**
 * A campaign of «Mis campañas», as returned by CampaignResponseDTO::toArray() (snake_case keys).
 * Only the keys the page reads.
 */
export interface CampaignResponseDTO {
    id: string;
    title: string;
    slug: string | null;
    game_system_name: string;
    frequency: string | null;
    frequency_label: string | null;
    max_players: number | null;
    current_players: number;
    status: string;
    status_label: string;
    status_color: string;
    frontend_creation_status: string | null;
    frontend_creation_status_label: string | null;
    is_published: boolean;
    is_recruiting: boolean;
    accepts_new_players: boolean;
    moderation_notes: string | null;
    // Why it was rejected, while the author may still change it
    rejection_reason: string | null;
    can_edit: boolean;
    // Roster: always sent, meaningful only when directed_by_viewer
    pending_requests: number;
    directed_by_viewer: boolean;
    can_add_session: boolean;
    roster_access: RosterAccessValue;
    roster_access_label: string;
    created_at: string | null;
}

/** A player's place in one upcoming session of the roster page. */
export type RosterSessionState = 'going' | 'absent' | 'waiting' | 'none';

export interface RosterCampaign {
    id: string;
    title: string;
    slug: string | null;
    status_label: string;
    is_finished: boolean;
    accepts_new_players: boolean;
    roster_access: RosterAccessValue;
    max_players: number | null;
    roster_count: number;
    // Where the campaign is played, proposed to its new sessions; null when it has none
    table_format: string | null;
    location: string | null;
    online_url: string | null;
}

export interface RosterRequest {
    id: string;
    user_name: string;
    // The public profile the viewer may open (/miembros/<handle>), from the server (game-tables#366)
    profile_path: string | null;
    message: string | null;
    // d/m/Y
    created_at: string | null;
    // Where the direction talks with the person (game-tables#360); null while impersonating
    conversation?: JoinConversationLink | null;
}

export interface RosterInvitation {
    id: string;
    email: string;
    inviter_name: string;
    send_count: number;
    // ISO 8601
    expires_at: string;
    can_resend: boolean;
}

export interface RosterSession {
    game_table_id: string;
    title: string;
    slug: string;
    // d/m
    date_short: string;
    // d/m/Y H:i
    date: string;
    // ISO 8601, for the weekday
    starts_at: string;
    seats_taken: number;
    max_players: number;
    // Whether an absence can be cleared (a seat is free)
    has_room: boolean;
}

export interface RosterPlayerSession {
    game_table_id: string;
    state: RosterSessionState;
    can_toggle: boolean;
}

export interface RosterPlayer {
    user_id: string;
    name: string;
    // d/m/Y
    joined_at: string | null;
    // The public profile the viewer may open (/miembros/<handle>), from the server (game-tables#366)
    profile_path: string | null;
    // One per upcoming session, in the order of RosterPage.sessions
    sessions: RosterPlayerSession[];
}

/** Props of the Campaigns/Roster page (RosterPageDTO::toArray()). */
export interface RosterPage {
    campaign: RosterCampaign;
    roster_access_options: Record<RosterAccessValue, string>;
    max_players_limit: number;
    requests: RosterRequest[];
    sessions: RosterSession[];
    players: RosterPlayer[];
    can_add: boolean;
    // Why nobody can be invited now (the campaign takes no new players); null otherwise
    invite_refusal: string | null;
    // Whether removing a player emails them
    removal_notice: boolean;
    invitations: RosterInvitation[];
    // More invitations pending than free seats
    more_invitations_than_seats: boolean;
}

/** What the viewer of a campaign page can do with its roster (JoinBoxDTO). */
export type JoinBoxState =
    | 'director'
    | 'member'
    | 'pending'
    | 'finished'
    | 'not_accepting'
    | 'full'
    | 'guest'
    | 'members_only'
    | 'can_request';

export interface JoinBox {
    state: JoinBoxState;
    // d/m/Y, with a pending request
    requested_at: string | null;
    // For the direction, the roster page
    roster_url: string | null;
    // For the direction, the requests awaiting an answer (0 for anyone else)
    pending_requests: number;
    // With a pending request, where to talk with the direction (game-tables#360)
    conversation?: JoinConversationLink | null;
}

// A pending request's conversation lives in the private messages (game-tables#360)
export interface JoinConversationLink {
    // `/mensajes/<id>` once somebody wrote
    url: string | null;
    // POST: opens it there
    start_url: string;
    unread: number;
}

export type CampaignInvitationState =
    'invalid' | 'rejected' | 'guest' | 'match' | 'mismatch' | 'must_verify';

/** What the invitation page gets: the invited email and the expiry only when the state needs them */
export interface CampaignInvitationView {
    campaign_title: string;
    campaign_slug: string;
    inviter_name: string;
    email?: string;
    // ISO 8601
    expires_at?: string;
    // State match only: false, with the reason, while the campaign's rules turn the account away
    can_accept?: boolean;
    accept_refusal?: string | null;
}

export type TableRegistrationStatus =
    'pending' | 'confirmed' | 'waiting_list' | 'cancelled' | 'rejected' | 'no_show' | 'expired';

/** One registration on the «Gestionar inscritos» page (TableRegistrationRowDTO): no contact details. */
export interface TableRegistrationRow {
    id: string;
    // The account's public name (or that it has none), or a guest's first and last name
    name: string;
    is_guest: boolean;
    role: 'player' | 'spectator';
    role_label: string;
    status: TableRegistrationStatus;
    status_label: string;
    // ISO 8601
    requested_at: string | null;
    // A guest who has not confirmed their email yet: only the organisation may approve them
    awaiting_email_confirmation: boolean;
    can_approve: boolean;
    can_reject: boolean;
}

export interface TableRegistrationsTable {
    title: string;
    slug: string;
    // ISO 8601
    starts_at: string;
    auto_confirm: boolean;
    max_players: number;
    confirmed_players: number;
}

/** Props of the GameTables/Registrations page (TableRegistrationsPageDTO::toArray()). */
export interface TableRegistrationsPage {
    table: TableRegistrationsTable;
    // Pending first (oldest first), then confirmed, the waiting list in order, then the rest
    rows: TableRegistrationRow[];
    pending_count: number;
}

/** A survey of a table, session or campaign one person can reach, through the core's survey links contract */
export interface SubjectSurveyLink {
    title: string;
    url: string;
    action: 'respond' | 'view_results';
}

/** The subject's surveys for the person viewing it: null without a surveys module or nothing to link */
export interface SubjectSurveyLinks {
    /** The subject's surveys page, for its directors */
    manageUrl: string | null;
    surveys: SubjectSurveyLink[];
    /** The help guide on these surveys for this person, from the surveys module */
    guideId: string | null;
}
