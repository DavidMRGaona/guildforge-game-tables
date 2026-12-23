<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

use Modules\GameTables\Application\DTOs\CampaignResponseDTO;
use Modules\GameTables\Application\DTOs\CreationEligibilityDTO;
use Modules\GameTables\Application\DTOs\FrontendCreateCampaignDTO;
use Modules\GameTables\Application\DTOs\FrontendCreateGameTableDTO;
use Modules\GameTables\Application\DTOs\GameTableResponseDTO;
use Modules\GameTables\Application\DTOs\MyPublishedTableDTO;
use Modules\GameTables\Domain\Exceptions\CampaignNotFoundException;
use Modules\GameTables\Domain\Exceptions\GameTableNotFoundException;
use Modules\GameTables\Domain\Exceptions\InvalidStatusTransitionException;
use Modules\GameTables\Domain\Exceptions\NotEditableException;
use Modules\GameTables\Domain\Exceptions\NotEligibleToCreateException;
use Modules\GameTables\Domain\Exceptions\SessionBelowRosterException;
use Modules\GameTables\Domain\Exceptions\TimeSlotUnavailableException;

interface FrontendCreationServiceInterface
{
    /**
     * Create a new game table from the frontend.
     * The table will be created in Draft or PendingReview status depending on config.
     * A campaign session outside an event is also created for someone who directs its campaign
     * when the general creation rules refuse them.
     *
     * @throws NotEligibleToCreateException
     * @throws SessionBelowRosterException when it would be published at once
     *                                     with fewer seats than its campaign roster (nothing is saved)
     */
    public function createGameTable(FrontendCreateGameTableDTO $dto): GameTableResponseDTO;

    /**
     * Create a new campaign from the frontend.
     *
     * @throws NotEligibleToCreateException
     */
    public function createCampaign(FrontendCreateCampaignDTO $dto): CampaignResponseDTO;

    /**
     * Get data needed to render the creation form (game systems, formats, etc.). The campaigns are
     * the ones the current user may create sessions of, plus $keepCampaignId (the campaign stored on
     * a table being edited) when it is not among them. The events are the open ones, plus
     * $keepEventId (the event stored on a table being edited, which may have closed since). The
     * genres are the active ones, plus $keepGenres (the keys stored on the table or campaign being
     * edited, which may have been deactivated since).
     *
     * @param  array<mixed>  $keepGenres
     * @return array{
     *     game_systems: array<array{id: string, name: string}>,
     *     table_types: array<string, string>,
     *     table_formats: array<string, string>,
     *     experience_levels: array<string, string>,
     *     tones: array<string, string>,
     *     character_creation: array<string, string>,
     *     safety_tools: array<string, string>,
     *     content_warnings: array<array{id: string, name: string, description: string|null, severity: string}>,
     *     genres: array<string, string>,
     *     languages: array<string, string>,
     *     campaign_frequencies: array<string, string>,
     *     events: list<array{id: string, name: string, start_date: string, creation_context: array<string, mixed>}>,
     *     campaigns: list<array{id: string, name: string, game_system_id: string, max_players: int|null, roster_count: int, table_format: string|null, location: string|null, online_url: string|null}>,
     *     defaults: array{duration_minutes: int, min_players: int, max_players: int, max_spectators: int},
     *     limits: array{max_players: int, max_spectators: int, max_duration_minutes: int}
     * }
     */
    public function getCreateFormData(?string $keepCampaignId = null, ?string $keepEventId = null, array $keepGenres = []): array;

    /**
     * Ids of the events a table created or edited from the web may be linked to: the ones the
     * creation form offers (published, not ended, with tables enabled).
     *
     * @return list<string>
     */
    public function selectableEventIds(): array;

    /**
     * Whether the user may create a new table for the event, for the create page and the event
     * page: the event's creation rules, and the event must be one the form offers (published, not
     * ended); otherwise event_not_open (an event without tables keeps tables_not_enabled_for_event).
     * Editing does not use it: a table keeps an event that closed after it was linked.
     */
    public function eventCreationEligibility(string $eventId, ?string $userId): CreationEligibilityDTO;

    /**
     * Get all drafts created by a user.
     *
     * @return array<GameTableResponseDTO>
     */
    public function getUserDrafts(string $userId): array;

    /**
     * What «Mis mesas» lists: the person's drafts, and the published tables and campaign sessions
     * (from 30 days ago onwards) they created or direct, by start date.
     *
     * @return array{drafts: list<GameTableResponseDTO>, published: list<MyPublishedTableDTO>}
     */
    public function getMyTables(string $userId): array;

    /**
     * Submit a draft table for review.
     *
     * @throws GameTableNotFoundException
     * @throws NotEditableException when it is not the author's draft
     * @throws InvalidStatusTransitionException
     * @throws NotEligibleToCreateException when the author may not create it any more
     * @throws SessionBelowRosterException when it would be published at once
     * @throws TimeSlotUnavailableException when a rejected table's time slot has no room left
     */
    public function submitForReview(string $tableId, string $userId): void;

    /**
     * Whether what this user creates or sends from the web is published at once instead of going
     * to review (publication mode «auto», or «role_based» with one of its roles or permissions).
     */
    public function publishesWithoutReview(string $userId): bool;

    /**
     * Update a draft table.
     *
     * @throws GameTableNotFoundException
     * @throws NotEditableException
     * @throws NotEligibleToCreateException when the author may not create the edited table
     */
    public function updateDraft(string $tableId, FrontendCreateGameTableDTO $dto): GameTableResponseDTO;

    /**
     * The directors of a draft as its author edits them on the web: the author as main director
     * (their own record on the table, or a new row from their account) and the co-directors without
     * an account, in order. Directors with another account (only staff link them) are left out and
     * kept as they are on save. `is_anonymized` marks a co-director whose data was erased: the form
     * shows them as a guest and only lets the author remove them.
     *
     * @return list<array{id: string|null, user_id: string|null, first_name: string, last_name: string, email: string, phone: string, custom_title: string, is_name_public: bool, role: string, is_anonymized: bool}>
     */
    public function getDraftGameMasters(string $tableId, string $authorId): array;

    /**
     * Ids of the table's co-directors without an account: the only rows of the web form that keep
     * their id on save. A co-director row with any other id (or none) is a new co-director.
     *
     * @return list<string>
     */
    public function editableCoDirectorIds(string $tableId): array;

    /**
     * The ones of editableCoDirectorIds() whose data was erased: a save keeps their record as it is,
     * whatever the row carries, or removes it when the row is gone.
     *
     * @return list<string>
     */
    public function anonymizedCoDirectorIds(string $tableId): array;

    /**
     * The author's own values as main director, kept on the director record every table they
     * direct shares (defaults when they have none yet): the web form pre-fills them.
     *
     * @return array{phone: string, custom_title: string, is_name_public: bool}
     */
    public function getAuthorGameMasterProfile(string $authorId): array;

    /**
     * Delete a draft table.
     *
     * @throws GameTableNotFoundException
     * @throws NotEditableException
     */
    public function deleteDraft(string $tableId, string $userId): void;

    /**
     * Approve a frontend-created table for publication.
     *
     * @throws GameTableNotFoundException
     * @throws NotEditableException when it is not waiting for review
     * @throws SessionBelowRosterException
     */
    public function approveFrontendCreation(string $tableId, ?string $notes = null): void;

    /**
     * Reject a frontend-created table.
     *
     * @throws GameTableNotFoundException
     * @throws NotEditableException when it is not waiting for review
     */
    public function rejectFrontendCreation(string $tableId, string $reason): void;

    /**
     * Get all campaign drafts created by a user.
     *
     * @return array<CampaignResponseDTO>
     */
    public function getUserCampaignDrafts(string $userId): array;

    /**
     * The campaigns shown in «Mis campañas»: the person's own web drafts plus every approved or
     * published campaign they direct (finished ones included), newest first.
     *
     * @return list<CampaignResponseDTO>
     */
    public function getMyCampaigns(string $userId): array;

    /**
     * Update a draft campaign.
     *
     * @throws CampaignNotFoundException
     * @throws NotEditableException
     */
    public function updateCampaignDraft(string $campaignId, FrontendCreateCampaignDTO $dto): CampaignResponseDTO;

    /**
     * Submit a draft campaign for review.
     *
     * @throws CampaignNotFoundException
     * @throws NotEditableException
     */
    public function submitCampaignForReview(string $campaignId, string $userId): void;

    /**
     * Approve a campaign sent for review and publish it.
     *
     * @throws CampaignNotFoundException
     * @throws NotEditableException when it is not waiting for review
     */
    public function approveCampaign(string $campaignId, ?string $notes = null): void;

    /**
     * Reject a campaign sent for review.
     *
     * @throws CampaignNotFoundException
     * @throws NotEditableException when it is not waiting for review
     */
    public function rejectCampaign(string $campaignId, string $reason): void;

    /**
     * Delete a draft campaign.
     *
     * @throws CampaignNotFoundException
     * @throws NotEditableException
     */
    public function deleteCampaignDraft(string $campaignId, string $userId): void;
}
