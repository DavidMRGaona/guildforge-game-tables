<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Entities\Event;
use App\Domain\Repositories\EventRepositoryInterface;
use App\Domain\ValueObjects\EventId;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\GameTables\Application\DTOs\CampaignResponseDTO;
use Modules\GameTables\Application\DTOs\CreationEligibilityDTO;
use Modules\GameTables\Application\DTOs\FrontendCreateCampaignDTO;
use Modules\GameTables\Application\DTOs\FrontendCreateGameTableDTO;
use Modules\GameTables\Application\DTOs\GameMasterResponseDTO;
use Modules\GameTables\Application\DTOs\GameTableResponseDTO;
use Modules\GameTables\Application\DTOs\MyPublishedTableDTO;
use Modules\GameTables\Application\DTOs\UpdateGameTableDTO;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Application\Services\CreationEligibilityServiceInterface;
use Modules\GameTables\Application\Services\EventCreationEligibilityServiceInterface;
use Modules\GameTables\Application\Services\EventGameTableConfigServiceInterface;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Application\Services\GameTableServiceInterface;
use Modules\GameTables\Application\Services\GenreCatalogInterface;
use Modules\GameTables\Application\Services\TableDirectionInterface;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Entities\GameTable;
use Modules\GameTables\Domain\Enums\CampaignFrequency;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Domain\Enums\Language;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Domain\Enums\Tone;
use Modules\GameTables\Domain\Events\CampaignModerationApproved;
use Modules\GameTables\Domain\Events\CampaignModerationRejected;
use Modules\GameTables\Domain\Events\CampaignSubmittedForReview;
use Modules\GameTables\Domain\Events\GameTableModerationApproved;
use Modules\GameTables\Domain\Events\GameTableModerationRejected;
use Modules\GameTables\Domain\Events\GameTableSubmittedForReview;
use Modules\GameTables\Domain\Exceptions\CampaignNotFoundException;
use Modules\GameTables\Domain\Exceptions\GameTableNotFoundException;
use Modules\GameTables\Domain\Exceptions\NotEditableException;
use Modules\GameTables\Domain\Exceptions\NotEligibleToCreateException;
use Modules\GameTables\Domain\Exceptions\SessionBelowRosterException;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\Repositories\ContentWarningRepositoryInterface;
use Modules\GameTables\Domain\Repositories\EventGameTableConfigRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameSystemRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\GameSystemId;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

final readonly class FrontendCreationService implements FrontendCreationServiceInterface
{
    public function __construct(
        private CreationEligibilityServiceInterface $eligibilityService,
        private EventCreationEligibilityServiceInterface $eventEligibilityService,
        private GameTableServiceInterface $gameTableService,
        private GameTableSettingsReader $settingsReader,
        private GameTableRepositoryInterface $gameTableRepository,
        private CampaignRepositoryInterface $campaignRepository,
        private GameSystemRepositoryInterface $gameSystemRepository,
        private ContentWarningRepositoryInterface $contentWarningRepository,
        private AuthorizationServiceInterface $authorizationService,
        private EventRepositoryInterface $eventRepository,
        private GameMasterServiceInterface $gameMasterService,
        private EventGameTableConfigRepositoryInterface $configRepository,
        private CampaignSessionCreationGate $sessionGate,
        private CampaignRosterRepositoryInterface $roster,
        private CampaignDirectionInterface $direction,
        private CampaignJoinRequestRepositoryInterface $joinRequests,
        private TableDirectionInterface $tableDirection,
        private EventGameTableConfigServiceInterface $eventConfigService,
        private GameTablesUsage $usage = new GameTablesUsage,
    ) {}

    /**
     * A table on the event's first day (in the site's calendar) closes its registrations when the
     * event starts; one on a later day of a multi-day event, when it starts itself.
     */
    private function defaultClosingDate(Event $event, \DateTimeImmutable $tableStart): \DateTimeImmutable
    {
        $timezone = app(TimezoneServiceInterface::class);
        $onFirstDay = $timezone->toDisplayWallTime($event->startDate(), 'Y-m-d') === $timezone->toDisplayWallTime($tableStart, 'Y-m-d');

        return $onFirstDay ? $this->cappedToTableStart($event->startDate(), $tableStart) : $tableStart;
    }

    /**
     * Registrations close at the start of the table at the latest (the panel refuses a later date),
     * so the event start is only a valid default when the table does not start before it.
     */
    private function cappedToTableStart(\DateTimeImmutable $eventStart, \DateTimeImmutable $tableStart): \DateTimeImmutable
    {
        return $eventStart < $tableStart ? $eventStart : $tableStart;
    }

    public function createGameTable(FrontendCreateGameTableDTO $dto): GameTableResponseDTO
    {
        // 1. Check eligibility - use event-specific if event ID provided
        $this->ensureMayCreate($dto->createdBy, $dto->eventId, $dto->tableType, $dto->campaignId);

        // A table that would be published at once is refused before anything is saved when it has
        // fewer seats than its campaign roster; the transaction below covers a roster that grows
        // meanwhile (publish() checks again and nothing is kept)
        $creationStatus = $this->determineInitialStatus($dto->createdBy);

        if ($creationStatus === FrontendCreationStatus::Approved) {
            $this->ensureFitsRoster($dto);
        }

        $created = DB::transaction(fn (): GameTableResponseDTO => $this->persistNewTable($dto, $creationStatus));

        $this->usage->tableCreated($dto->tableType, $dto->tableFormat, $creationStatus === FrontendCreationStatus::Approved, $dto->eventId !== null);

        return $created;
    }

    /**
     * @throws SessionBelowRosterException when it is published at once with fewer seats than the roster
     */
    private function persistNewTable(FrontendCreateGameTableDTO $dto, FrontendCreationStatus $creationStatus): GameTableResponseDTO
    {
        // 2. Default registration close for a table of an event
        $registrationClosesAt = null;
        if ($dto->eventId !== null) {
            $event = $this->eventRepository->findById(new EventId($dto->eventId));
            if ($event instanceof Event) {
                $registrationClosesAt = $this->defaultClosingDate($event, $dto->startsAt);
            }
        }

        // 3. Convert to CreateGameTableDTO
        $createDto = $dto->toCreateGameTableDTO(
            $registrationClosesAt,
            $this->settingsReader->defaultRegistrationType(),
            $this->settingsReader->defaultAutoConfirm(),
            $this->settingsReader->defaultMembersEarlyAccessDays(),
        );

        // 4. Create the table (GameTableService handles the creation)
        $gameTable = $this->gameTableService->create($createDto);

        // 5. Retrieve the entity to update frontend creation status
        $tableEntity = $this->gameTableRepository->find(new GameTableId($gameTable->id));
        if ($tableEntity instanceof GameTable) {
            $tableEntity->setFrontendCreationStatus($creationStatus);
            $this->gameTableRepository->save($tableEntity);
        }

        // 6. Sync game masters
        if ($dto->gameMasters !== null && count($dto->gameMasters) > 0) {
            $this->syncAuthorDirectors($gameTable->id, $dto->gameMasters, $dto->createdBy, edited: false);
        }

        // 7. Auto-publish for approved status
        if ($creationStatus === FrontendCreationStatus::Approved) {
            return $this->gameTableService->publish($gameTable->id);
        }

        return $gameTable;
    }

    /**
     * Creating, editing and sending to review a table follow the usual creation rules (the event's
     * when it belongs to one), with one exception: directing an approved campaign is enough to
     * create its sessions outside an event (only the main creation switch applies).
     *
     * @throws NotEligibleToCreateException
     */
    private function ensureMayCreate(string $userId, ?string $eventId, TableType $tableType, ?string $campaignId): void
    {
        $eligibility = $eventId !== null
            ? $this->eventEligibilityService->canCreateTableForEvent($eventId, $userId)
            : $this->eligibilityService->canCreateTable($userId);

        if ($eligibility->eligible || $this->isSessionOfDirectedCampaign($userId, $eventId, $tableType, $campaignId)) {
            return;
        }

        throw NotEligibleToCreateException::withReason($eligibility->reason ?? 'unknown');
    }

    private function isSessionOfDirectedCampaign(string $userId, ?string $eventId, TableType $tableType, ?string $campaignId): bool
    {
        return $eventId === null
            && $tableType === TableType::CampaignSession
            && $campaignId !== null
            && $this->sessionGate->allows($userId, $campaignId);
    }

    /**
     * @throws SessionBelowRosterException
     */
    private function ensureFitsRoster(FrontendCreateGameTableDTO $dto): void
    {
        if ($dto->campaignId === null) {
            return;
        }

        $rosterSize = $this->roster->count(new CampaignId($dto->campaignId));

        if ($dto->maxPlayers < $rosterSize) {
            throw SessionBelowRosterException::forNewSession($dto->maxPlayers, $rosterSize);
        }
    }

    public function createCampaign(FrontendCreateCampaignDTO $dto): CampaignResponseDTO
    {
        // 1. Check eligibility
        $eligibility = $this->eligibilityService->canCreateCampaign($dto->createdBy);
        if (! $eligibility->eligible) {
            throw NotEligibleToCreateException::withReason($eligibility->reason ?? 'unknown');
        }

        // 2. Determine initial status based on publication mode
        $creationStatus = $this->determineInitialStatus($dto->createdBy);

        // 3. Create the campaign entity
        $campaignId = new CampaignId((string) Str::uuid());
        $campaign = new Campaign(
            id: $campaignId,
            gameSystemId: new GameSystemId($dto->gameSystemId),
            createdBy: $dto->createdBy,
            title: $dto->title,
            // Same unique slug as a campaign created from the panel (title plus the start of the id)
            slug: (new CampaignModel)->generateUniqueSlug($dto->title, $campaignId->value),
            status: CampaignStatus::Recruiting,
            description: $dto->synopsis,
            frequency: $dto->frequency,
            maxPlayers: $dto->maxPlayers,
            isPublished: $creationStatus === FrontendCreationStatus::Approved,
            frontendCreationStatus: $creationStatus,
            language: $dto->language,
            experienceLevel: $dto->experienceLevel,
            minPlayers: $dto->minPlayers,
            tableFormat: $dto->tableFormat,
            location: $dto->location,
            onlineUrl: $dto->onlineUrl,
            scheduleNotes: $dto->scheduleNotes,
            genres: $dto->genres,
            tone: $dto->tone,
            characterCreation: $dto->characterCreation,
            safetyTools: $dto->safetyTools,
            contentWarningIds: $dto->contentWarningIds ?? [],
            customWarnings: $dto->customWarnings,
        );

        // 4. Persist the campaign
        $this->campaignRepository->save($campaign);

        // 5. Get game system name for response
        $gameSystem = $this->gameSystemRepository->find(new GameSystemId($dto->gameSystemId));
        $gameSystemName = $gameSystem->name ?? '';

        $this->usage->campaignCreated($dto->frequency, $dto->tableFormat, $campaign->isPublished);

        return CampaignResponseDTO::fromEntity($campaign, $gameSystemName);
    }

    /**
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
    public function getCreateFormData(?string $keepCampaignId = null, ?string $keepEventId = null, array $keepGenres = []): array
    {
        $timezone = app(TimezoneServiceInterface::class);

        // Get game systems
        $gameSystems = $this->gameSystemRepository->getActive();

        // Get content warnings
        $contentWarnings = $this->contentWarningRepository->getActive();

        // Open events, plus the one an edited table keeps: the server accepts it on save even
        // once it has closed, so the selector must not come up empty
        $events = $this->selectableEvents();

        if ($keepEventId !== null && ! $events->contains(static fn (Event $event): bool => $event->id()->value === $keepEventId)) {
            $kept = $this->eventRepository->findById(new EventId($keepEventId));

            if ($kept instanceof Event) {
                $events->push($kept);
            }
        }

        // Campaigns the current user may create sessions of, plus the one an edited table keeps
        $userId = auth()->id();
        $campaigns = $userId !== null
            ? $this->sessionGate->sessionCampaigns((string) $userId)
            : [];

        if ($keepCampaignId !== null && ! in_array($keepCampaignId, array_column($campaigns, 'id'), true)) {
            $kept = $this->sessionGate->describe($keepCampaignId);

            if ($kept !== null) {
                $campaigns[] = $kept;
            }
        }

        return [
            'game_systems' => array_map(
                static fn ($gs): array => ['id' => $gs->id->value, 'name' => $gs->name],
                $gameSystems,
            ),
            'table_types' => TableType::options(),
            'table_formats' => TableFormat::options(),
            'experience_levels' => ExperienceLevel::options(),
            'tones' => Tone::options(),
            'character_creation' => CharacterCreation::options(),
            'safety_tools' => SafetyTool::options(),
            'content_warnings' => array_map(
                static fn ($cw): array => [
                    'id' => $cw->id->value,
                    'name' => $cw->name,
                    'description' => $cw->description,
                    'severity' => $cw->severity->value,
                ],
                $contentWarnings,
            ),
            'genres' => app(GenreCatalogInterface::class)->options($keepGenres),
            'languages' => Language::options(),
            'campaign_frequencies' => CampaignFrequency::options(),
            'events' => array_values($events->map(
                fn ($event): array => [
                    'id' => $event->id()->value,
                    'name' => $event->title(),
                    // The value of the start fields (day and time): the site's wall time
                    'start_date' => $timezone->toDisplayWallTime($event->startDate()),
                    // Its slots and fixed location, so choosing it in the form offers them as «Crear partida» does
                    'creation_context' => $this->eventConfigService->getCreationContext($event->id()->value)->toArray(),
                ],
            )->all()),
            'campaigns' => $campaigns,
            'defaults' => [
                'duration_minutes' => $this->settingsReader->defaultDurationMinutes(),
                'min_players' => $this->settingsReader->defaultMinPlayers(),
                'max_players' => $this->settingsReader->defaultMaxPlayers(),
                'max_spectators' => $this->settingsReader->defaultMaxSpectators(),
            ],
            'limits' => [
                'max_players' => $this->settingsReader->maxPlayersLimit(),
                'max_spectators' => $this->settingsReader->maxSpectatorsLimit(),
                'max_duration_minutes' => $this->settingsReader->maxDurationMinutes(),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function selectableEventIds(): array
    {
        return array_values($this->selectableEvents()
            ->map(static fn (Event $event): string => $event->id()->value)
            ->all());
    }

    public function eventCreationEligibility(string $eventId, ?string $userId): CreationEligibilityDTO
    {
        $eligibility = $this->eventEligibilityService->canCreateTableForEvent($eventId, $userId);

        if ($eligibility->reason !== 'tables_not_enabled_for_event'
            && ! in_array($eventId, $this->selectableEventIds(), true)) {
            return CreationEligibilityDTO::notEligible('event_not_open');
        }

        return $eligibility;
    }

    /**
     * Current or future published events that have tables enabled, by start date: the events the
     * creation form offers and the only ones the server accepts for a new link.
     *
     * @return Collection<int, Event>
     */
    private function selectableEvents(): Collection
    {
        $now = new \DateTimeImmutable;
        $enabledEventIds = $this->configRepository->getEnabledEventIds();

        return $this->eventRepository->findPublished()
            ->filter(static fn (Event $event): bool => $event->endDate() >= $now)
            ->filter(static fn (Event $event): bool => in_array($event->id()->value, $enabledEventIds, true))
            ->sortBy(static fn (Event $event): \DateTimeImmutable => $event->startDate());
    }

    /**
     * @return array<GameTableResponseDTO>
     */
    public function getUserDrafts(string $userId): array
    {
        // Get all tables created by user in draft status, with game masters loaded
        $tables = GameTableModel::query()
            ->with(['gameSystem', 'localGameMasters.user'])
            ->where('created_by', $userId)
            ->where('is_published', false)
            ->orderBy('created_at', 'desc')
            ->get();

        return $tables->map(function ($model): GameTableResponseDTO {
            $gameMasters = array_map(
                static fn (GameMasterModel $gm): GameMasterResponseDTO => GameMasterResponseDTO::fromModel($gm, $model->id),
                DirectorsByPerson::of($model->localGameMasters),
            );

            $table = $this->gameTableRepository->find(new GameTableId($model->id));
            if (! $table instanceof GameTable) {
                throw GameTableNotFoundException::withId($model->id);
            }

            return GameTableResponseDTO::fromEntity($table, gameMasters: $gameMasters);
        })->all();
    }

    public function getMyTables(string $userId): array
    {
        $timezone = app(TimezoneServiceInterface::class);
        $directed = $this->tableDirection->tableIdsDirectedBy($userId);

        // Single tables and campaign sessions alike: published, a session leaves the drafts
        $models = GameTableModel::query()
            ->with('campaign:id,title,slug')
            ->where('is_published', true)
            // Thirty days back on the site's calendar, bound in the storage zone
            ->where('starts_at', '>=', $timezone->toStorage($timezone->toDisplay(now())->modify('-30 days')))
            ->where(static function ($query) use ($userId, $directed): void {
                $query->where('created_by', $userId)->orWhereIn('id', $directed);
            })
            ->orderedByStart()
            ->get();

        // Only the tables whose registrations the person manages need a count: one grouped query
        $managed = $models
            ->filter(static fn (GameTableModel $model): bool => $model->delegates_registrations && in_array($model->id, $directed, true))
            ->pluck('id')
            ->all();
        $pending = $managed === [] ? [] : ParticipantModel::query()
            ->whereIn('game_table_id', $managed)
            ->where('status', ParticipantStatus::Pending->value)
            ->selectRaw('game_table_id, count(*) as total')
            ->groupBy('game_table_id')
            ->pluck('total', 'game_table_id')
            ->all();

        $published = $models->map(static function (GameTableModel $model) use ($managed, $pending, $timezone, $directed, $userId): MyPublishedTableDTO {
            $manages = in_array($model->id, $managed, true);
            // The rule of ParticipantInformationServiceInterface::mayEditTable(), without a query per row
            $editsInformation = $model->campaign_id === null
                && (in_array($model->id, $directed, true) || ($model->created_by === $userId && $model->frontend_creation_status !== null));

            return new MyPublishedTableDTO(
                id: $model->id,
                title: $model->title,
                slug: (string) $model->slug,
                startsAt: (string) $timezone->iso($model->starts_at),
                status: $model->status->value,
                statusLabel: $model->status->label(),
                statusColor: $model->status->color(),
                managesRegistrations: $manages,
                pendingRegistrations: $manages ? (int) ($pending[$model->id] ?? 0) : null,
                campaignTitle: $model->campaign?->title,
                campaignSlug: $model->campaign?->slug,
                editsParticipantInformation: $editsInformation,
            );
        })->values()->all();

        return ['drafts' => array_values($this->getUserDrafts($userId)), 'published' => array_values($published)];
    }

    public function submitForReview(string $tableId, string $userId): void
    {
        $table = $this->gameTableRepository->find(new GameTableId($tableId));

        if (! $table instanceof GameTable) {
            throw GameTableNotFoundException::withId($tableId);
        }

        if ($table->createdBy !== $userId) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected tables) go to review: a repeated request sends nothing
        if (! $table->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($table->isPublished, $table->frontendCreationStatus);
        }

        // The same rules as creating it
        $this->ensureMayCreate($userId, $table->eventId, $table->tableType, $table->campaignId?->value);

        // A rejected table gave up its place in the event's time slot: it takes one again only
        // while the slot has room (the form says so, but it may have filled up meanwhile)
        if ($table->eventId !== null && ! $table->takesTimeSlotPlace()) {
            $this->eventConfigService->ensureSlotTakes($table->eventId, $table->timeSlot->startsAt, $table->id->value);
        }

        // Sent to review: clears the reason of an earlier rejection
        $table->submitForModeration();

        // For a user who may publish without review it is approved and published at once, as a
        // campaign is
        if ($this->publishesWithoutReview($userId)) {
            // Refused before anything is saved: the table stays a draft
            $this->gameTableService->ensureFitsRoster($tableId);

            $table->approveFrontendCreation();
            $this->gameTableRepository->save($table);
            $this->gameTableService->publish($tableId);
            $this->usage->proposalSubmitted('table', published: true);
        } else {
            $this->gameTableRepository->save($table);

            GameTableSubmittedForReview::dispatch(
                $table->id->value,
                $table->title,
                $table->createdBy,
            );
            $this->usage->proposalSubmitted('table', published: false);
        }
    }

    public function updateDraft(string $tableId, FrontendCreateGameTableDTO $dto): GameTableResponseDTO
    {
        $table = $this->gameTableRepository->find(new GameTableId($tableId));

        if (! $table instanceof GameTable) {
            throw GameTableNotFoundException::withId($tableId);
        }

        if ($table->createdBy !== $dto->createdBy) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected tables) are edited by their author
        if (! $table->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($table->isPublished, $table->frontendCreationStatus);
        }

        // The same rules as creating it, for the table as it will be saved
        $this->ensureMayCreate($dto->createdBy, $dto->eventId, $dto->tableType, $dto->campaignId);

        // Default registration close for a table of an event, when it has none yet
        $registrationClosesAt = $table->registrationClosesAt;
        if ($dto->eventId !== null && ! $registrationClosesAt instanceof \DateTimeImmutable) {
            $event = $this->eventRepository->findById(new EventId($dto->eventId));
            if ($event instanceof Event) {
                $registrationClosesAt = $this->defaultClosingDate($event, $dto->startsAt);
            }
        }

        // A kept date must not end up after the (possibly earlier) start of the table
        if ($registrationClosesAt instanceof \DateTimeImmutable) {
            $registrationClosesAt = $this->cappedToTableStart(
                \DateTimeImmutable::createFromInterface($registrationClosesAt),
                $dto->startsAt,
            );
        }

        // Refused before anything is saved
        if ($table->delegatesRegistrations && $dto->gameMasters !== null && count($dto->gameMasters) > 0) {
            $this->ensureNoNewDirectorsWithoutAccount($tableId, $dto->gameMasters, $dto->createdBy);
        }

        // Update the table via the service
        $updateDto = new UpdateGameTableDTO(
            id: $tableId,
            title: $dto->title,
            startsAt: $dto->startsAt,
            durationMinutes: $dto->durationMinutes,
            tableType: $dto->tableType,
            tableFormat: $dto->tableFormat,
            minPlayers: $dto->minPlayers,
            maxPlayers: $dto->maxPlayers,
            campaignId: $dto->campaignId,
            eventId: $dto->eventId,
            maxSpectators: $dto->maxSpectators,
            synopsis: $dto->synopsis,
            location: $dto->location,
            onlineUrl: $dto->onlineUrl,
            minimumAge: $dto->minimumAge,
            language: $dto->language,
            genres: $dto->genres,
            tone: $dto->tone,
            experienceLevel: $dto->experienceLevel,
            characterCreation: $dto->characterCreation,
            safetyTools: $dto->safetyTools,
            contentWarningIds: $dto->contentWarningIds,
            customWarnings: $dto->customWarnings,
            // Registration settings belong to the staff: a web save keeps what the table has
            registrationType: $table->registrationType,
            membersEarlyAccessDays: $table->membersEarlyAccessDays,
            registrationOpensAt: $table->registrationOpensAt,
            registrationClosesAt: $registrationClosesAt,
            autoConfirm: $table->autoConfirm,
            acceptsRegistrationsInProgress: $table->acceptsRegistrationsInProgress,
            notes: $dto->notes,
        );

        $result = $this->gameTableService->update($updateDto);

        // Sync game masters
        if ($dto->gameMasters !== null && count($dto->gameMasters) > 0) {
            $this->syncAuthorDirectors($tableId, $dto->gameMasters, $dto->createdBy, edited: true);
        }

        return $result;
    }

    public function getDraftGameMasters(string $tableId, string $authorId): array
    {
        $local = $this->localGameMasters($tableId);
        $authorRecord = $local->first(fn (GameMasterModel $gm): bool => $this->isAuthorsMainRecord($gm, $authorId));

        $rows = [$authorRecord !== null ? $this->editableRow($authorRecord) : $this->newAuthorRow($authorId)];

        foreach ($local as $gm) {
            if ($this->isEditableCoDirector($gm)) {
                $rows[] = $this->editableRow($gm);
            }
        }

        return $rows;
    }

    public function editableCoDirectorIds(string $tableId): array
    {
        return array_values($this->localGameMasters($tableId)
            ->filter(fn (GameMasterModel $gm): bool => $this->isEditableCoDirector($gm))
            ->map(fn (GameMasterModel $gm): string => (string) $gm->id)
            ->all());
    }

    public function anonymizedCoDirectorIds(string $tableId): array
    {
        return array_values($this->localGameMasters($tableId)
            ->filter(fn (GameMasterModel $gm): bool => $this->isEditableCoDirector($gm) && $gm->isAnonymized())
            ->map(fn (GameMasterModel $gm): string => (string) $gm->id)
            ->all());
    }

    public function getAuthorGameMasterProfile(string $authorId): array
    {
        $record = $this->authorsSharedRecord($authorId);

        return [
            'phone' => $record->phone ?? '',
            'custom_title' => $record->custom_title ?? '',
            'is_name_public' => $record instanceof GameMasterModel ? (bool) $record->is_name_public : true,
        ];
    }

    public function deleteDraft(string $tableId, string $userId): void
    {
        $table = $this->gameTableRepository->find(new GameTableId($tableId));

        if (! $table instanceof GameTable) {
            throw GameTableNotFoundException::withId($tableId);
        }

        if ($table->createdBy !== $userId) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected tables) are deleted by their author
        if (! $table->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($table->isPublished, $table->frontendCreationStatus);
        }

        $this->gameTableService->delete($tableId);
    }

    public function approveFrontendCreation(string $tableId, ?string $notes = null): void
    {
        $table = $this->gameTableRepository->find(new GameTableId($tableId));

        if (! $table instanceof GameTable) {
            throw GameTableNotFoundException::withId($tableId);
        }

        // Only what the author sent to review is approved (and so published)
        $this->assertInReview($table->frontendCreationStatus);

        // Cancelled while in review: publishing it would reopen it
        if (! $table->status->allowsPublishing()) {
            throw NotEditableException::forStatus($table->status->value);
        }

        // Refused before anything is saved: the table stays in review
        $this->gameTableService->ensureFitsRoster($tableId);

        $table->approveFrontendCreation($notes);
        $this->gameTableRepository->save($table);

        // Publish the table when approved
        $this->gameTableService->publish($tableId);

        // Dispatch event to notify the creator
        GameTableModerationApproved::dispatch(
            $table->id->value,
            $table->title,
            $table->createdBy,
            $notes,
        );
    }

    public function rejectFrontendCreation(string $tableId, string $reason): void
    {
        $table = $this->gameTableRepository->find(new GameTableId($tableId));

        if (! $table instanceof GameTable) {
            throw GameTableNotFoundException::withId($tableId);
        }

        $this->assertInReview($table->frontendCreationStatus);

        // Back to the author as a draft that keeps the reason
        $table->rejectFrontendCreation($reason);
        $this->gameTableRepository->save($table);

        // Dispatch event to notify the creator
        GameTableModerationRejected::dispatch(
            $table->id->value,
            $table->title,
            $table->createdBy,
            $reason,
        );
    }

    /**
     * @return array<CampaignResponseDTO>
     */
    public function getUserCampaignDrafts(string $userId): array
    {
        // Get all campaigns created by user
        $campaigns = $this->campaignRepository->getByCreator($userId);

        // Filter to only include drafts (frontend-created, unpublished campaigns)
        $draftCampaigns = array_filter(
            $campaigns,
            fn (Campaign $campaign): bool => $campaign->frontendCreationStatus instanceof FrontendCreationStatus && ! $campaign->isPublished,
        );

        return array_map(
            function (Campaign $campaign): CampaignResponseDTO {
                $gameSystem = $this->gameSystemRepository->find($campaign->gameSystemId);

                return CampaignResponseDTO::fromEntity($campaign, $gameSystem->name ?? '');
            },
            array_values($draftCampaigns),
        );
    }

    /**
     * @return list<CampaignResponseDTO>
     */
    public function getMyCampaigns(string $userId): array
    {
        /** @var array<string, Campaign> $own */
        $own = [];
        foreach ($this->campaignRepository->getByCreator($userId) as $campaign) {
            if ($campaign->frontendCreationStatus !== null && ! $campaign->isPublished) {
                $own[$campaign->id->value] = $campaign;
            }
        }

        /** @var array<string, Campaign> $directed */
        $directed = [];
        foreach ($this->direction->campaignIdsDirectedBy($userId) as $campaignId) {
            $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

            if ($campaign instanceof Campaign && $campaign->isApprovedOrPublished()) {
                $directed[$campaign->id->value] = $campaign;
            }
        }

        $ids = array_map(static fn (string $id): CampaignId => new CampaignId($id), array_keys($directed));
        $players = $this->roster->countsFor($ids);
        $pending = $this->joinRequests->pendingCountsFor($ids);
        $creationEnabled = $this->settingsReader->isFrontendCreationEnabled();

        $dtos = [];
        foreach ($own + $directed as $id => $campaign) {
            $gameSystem = $this->gameSystemRepository->find($campaign->gameSystemId);
            $isDirected = isset($directed[$id]);

            $dtos[] = [
                $campaign->createdAt,
                CampaignResponseDTO::fromEntity(
                    $campaign,
                    $gameSystem->name ?? '',
                    currentPlayers: $isDirected ? ($players[$id] ?? 0) : 0,
                    pendingRequests: $isDirected ? ($pending[$id] ?? 0) : 0,
                    directedByViewer: $isDirected,
                    acceptsSessions: $isDirected && $campaign->isAvailableForSessions() && $creationEnabled,
                    // Moderator feedback is addressed to the author, not to co-directors
                    showModeratorFeedback: $campaign->createdBy === $userId,
                ),
            ];
        }

        usort(
            $dtos,
            static fn (array $a, array $b): int => ($b[0]?->getTimestamp() ?? 0) <=> ($a[0]?->getTimestamp() ?? 0),
        );

        return array_map(static fn (array $pair): CampaignResponseDTO => $pair[1], $dtos);
    }

    public function updateCampaignDraft(string $campaignId, FrontendCreateCampaignDTO $dto): CampaignResponseDTO
    {
        $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($campaignId);
        }

        if ($campaign->createdBy !== $dto->createdBy) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected campaigns) are edited by their author
        if (! $campaign->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($campaign->isPublished, $campaign->frontendCreationStatus);
        }

        // Update the campaign
        // The slug is left as it is: the model renews it when the title changes and keeps the old one redirecting
        $campaign->title = $dto->title;
        $campaign->description = $dto->synopsis;
        $campaign->frequency = $dto->frequency;
        $campaign->maxPlayers = $dto->maxPlayers;
        $campaign->language = $dto->language;
        $campaign->experienceLevel = $dto->experienceLevel;
        $campaign->minPlayers = $dto->minPlayers;
        $campaign->tableFormat = $dto->tableFormat;
        $campaign->location = $dto->location;
        $campaign->onlineUrl = $dto->onlineUrl;
        $campaign->scheduleNotes = $dto->scheduleNotes;
        $campaign->genres = $dto->genres;
        $campaign->tone = $dto->tone;
        $campaign->characterCreation = $dto->characterCreation;
        $campaign->safetyTools = $dto->safetyTools;
        // The form sends every warning it keeps: none chosen removes the stored ones
        $campaign->contentWarningIds = $dto->contentWarningIds ?? [];
        $campaign->customWarnings = $dto->customWarnings;

        // A campaign rejected before 2.10.0 (legacy status) becomes a draft on edit, keeping the reason
        if ($campaign->frontendCreationStatus === FrontendCreationStatus::Rejected) {
            $campaign->setFrontendCreationStatus(FrontendCreationStatus::Draft);
        }

        $this->campaignRepository->save($campaign);

        $gameSystem = $this->gameSystemRepository->find($campaign->gameSystemId);

        return CampaignResponseDTO::fromEntity($campaign, $gameSystem->name ?? '');
    }

    public function submitCampaignForReview(string $campaignId, string $userId): void
    {
        $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($campaignId);
        }

        if ($campaign->createdBy !== $userId) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected campaigns) go to review: a repeated request sends nothing
        if (! $campaign->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($campaign->isPublished, $campaign->frontendCreationStatus);
        }

        // Submit for moderation
        $campaign->submitForModeration();

        $autoPublish = $this->publishesWithoutReview($userId);

        if ($autoPublish) {
            $campaign->approveFrontendCreation();
            $campaign->publish();
        }

        $this->campaignRepository->save($campaign);

        if (! $autoPublish) {
            CampaignSubmittedForReview::dispatch(
                $campaign->id->value,
                $campaign->title,
                $campaign->createdBy,
            );
        }

        $this->usage->proposalSubmitted('campaign', published: $autoPublish);
    }

    public function approveCampaign(string $campaignId, ?string $notes = null): void
    {
        $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($campaignId);
        }

        $this->assertInReview($campaign->frontendCreationStatus);

        $campaign->approveFrontendCreation($notes);
        $campaign->publish();
        $this->campaignRepository->save($campaign);

        // Dispatch event to notify the creator
        CampaignModerationApproved::dispatch(
            $campaign->id->value,
            $campaign->title,
            $campaign->createdBy,
            $campaign->slug,
            $notes,
        );
    }

    public function rejectCampaign(string $campaignId, string $reason): void
    {
        $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($campaignId);
        }

        $this->assertInReview($campaign->frontendCreationStatus);

        // Back to the author as a draft that keeps the reason
        $campaign->rejectFrontendCreation($reason);
        $this->campaignRepository->save($campaign);

        // Dispatch event to notify the creator
        CampaignModerationRejected::dispatch(
            $campaign->id->value,
            $campaign->title,
            $campaign->createdBy,
            $reason,
        );
    }

    public function deleteCampaignDraft(string $campaignId, string $userId): void
    {
        $campaign = $this->campaignRepository->find(new CampaignId($campaignId));

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($campaignId);
        }

        if ($campaign->createdBy !== $userId) {
            throw NotEditableException::forStatus('not_owner');
        }

        // Only unpublished drafts (and legacy rejected campaigns) are deleted by their author
        if (! $campaign->canBeChangedByAuthor()) {
            throw $this->notChangeableByAuthor($campaign->isPublished, $campaign->frontendCreationStatus);
        }

        $this->campaignRepository->delete($campaign->id);
    }

    /**
     * The directors of a web save: the rows made safe (authorOwnedRows), synced to the table, and
     * the author's own values (custom title, phone, «Mostrar nombre públicamente») written to their
     * director record, which every table they direct shares.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncAuthorDirectors(string $tableId, array $rows, string $authorId, bool $edited): void
    {
        $safeRows = $this->authorOwnedRows($rows, $authorId, $edited ? $tableId : null);

        $this->gameMasterService->syncTableGameMasters($tableId, $safeRows);

        $this->saveAuthorProfile($tableId, $safeRows[0], $authorId);
    }

    /**
     * A table whose directors manage its registrations needs them linked to an account, which only
     * staff can do: the author may keep the co-directors already on it but not add another.
     *
     * @param  array<int, array<string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    private function ensureNoNewDirectorsWithoutAccount(string $tableId, array $rows, string $authorId): void
    {
        $safeRows = $this->authorOwnedRows($rows, $authorId, $tableId);

        // Rows kept or added back carry their id; a row without one would create a director
        foreach (array_slice($safeRows, 1) as $row) {
            if (! isset($row['id'])) {
                $name = trim((($row['first_name'] ?? '')).' '.(($row['last_name'] ?? '')));

                throw ValidationException::withMessages([
                    'game_masters' => __('game-tables::messages.validation.delegated_directors_need_accounts', [
                        'name' => $name !== '' ? $name : (string) ($row['email'] ?? ''),
                    ]),
                ]);
            }
        }
    }

    /**
     * Only the author's own record, and only the values the row carries: a blank one clears it,
     * a missing one changes nothing. The form pre-fills them from the record (create and edit).
     *
     * @param  array<string, mixed>  $authorRow
     */
    private function saveAuthorProfile(string $tableId, array $authorRow, string $authorId): void
    {
        $record = $this->localGameMasters($tableId)
            ->first(fn (GameMasterModel $gm): bool => $this->isAuthorsMainRecord($gm, $authorId));

        if ($record === null) {
            return;
        }

        $values = [];
        foreach (['custom_title', 'phone'] as $field) {
            if (array_key_exists($field, $authorRow)) {
                $value = $authorRow[$field];
                $values[$field] = is_string($value) && trim($value) !== '' ? $value : null;
            }
        }
        if (array_key_exists('is_name_public', $authorRow)) {
            $values['is_name_public'] = (bool) $authorRow['is_name_public'];
        }

        if ($values !== []) {
            $record->update($values);
        }
    }

    /**
     * The directors' rows of the web form may only link the author's own account: exactly one main
     * row, the author's (prepended when the payload has none), and every other row is a director
     * without an account (its name and email apply). A row can never reach, nor change, another
     * person's director record.
     *
     * On an edit ($tableId given) a row keeps its `id` only when it names a co-director without an
     * account already on this table, so the same record is updated; any other id is dropped and the
     * row becomes a new director. The row of a co-director whose data was erased only keeps their
     * record in its place: nothing it carries is read. The table's directors the form does not show
     * (another account, or a main director other than the author, both linked by staff) are added
     * back unchanged.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return non-empty-list<array<string, mixed>> the author's main row first
     */
    private function authorOwnedRows(array $rows, string $authorId, ?string $tableId = null): array
    {
        $local = $tableId !== null ? $this->localGameMasters($tableId) : null;
        $editable = $local?->filter(fn (GameMasterModel $gm): bool => $this->isEditableCoDirector($gm))->keyBy('id');
        $authorRow = null;
        $coRows = [];

        foreach ($rows as $row) {
            unset($row['user_id'], $row['excluded']);

            if ($authorRow === null && ($row['role'] ?? null) === GameMasterRole::Main->value) {
                // The author's own record is found by their account, never by an id
                unset($row['id']);
                $row['user_id'] = $authorId;
                $authorRow = $row;

                continue;
            }

            $record = isset($row['id']) ? $editable?->get($row['id']) : null;
            if ($record instanceof GameMasterModel && $record->isAnonymized()) {
                $coRows[] = $this->unchangedRow($record);

                continue;
            }
            if ($record === null) {
                unset($row['id']);
            }
            // A second main row is a co-director like any other
            $row['role'] = GameMasterRole::CoGm->value;
            $coRows[] = $row;
        }

        // No main row: the author stays the main director, their record's values untouched
        $authorRow ??= array_intersect_key(
            $this->newAuthorRow($authorId),
            array_flip(['user_id', 'first_name', 'last_name', 'email', 'role']),
        );

        $result = [$authorRow, ...$coRows];

        foreach ($local ?? [] as $gm) {
            if (! $this->isEditableCoDirector($gm) && ! $this->isAuthorsMainRecord($gm, $authorId)) {
                $result[] = $this->unchangedRow($gm);
            }
        }

        return $result;
    }

    /**
     * The same values: the record is kept linked and left as it is.
     *
     * @return array{id: string, user_id: string|null, first_name: string|null, email: string|null}
     */
    private function unchangedRow(GameMasterModel $gm): array
    {
        return ['id' => $gm->id, 'user_id' => $gm->user_id, 'first_name' => $gm->first_name, 'email' => $gm->email];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, GameMasterModel>
     */
    private function localGameMasters(string $tableId): \Illuminate\Database\Eloquent\Collection
    {
        return GameTableModel::query()->findOrFail($tableId)->localGameMasters()->get();
    }

    /**
     * A co-director without an account: the only record a web row may update through its id.
     */
    private function isEditableCoDirector(GameMasterModel $gm): bool
    {
        return $gm->user_id === null && $gm->role === GameMasterRole::CoGm;
    }

    private function isAuthorsMainRecord(GameMasterModel $gm, string $authorId): bool
    {
        return $gm->user_id === $authorId && $gm->role === GameMasterRole::Main;
    }

    /**
     * @return array{id: string|null, user_id: string|null, first_name: string, last_name: string, email: string, phone: string, custom_title: string, is_name_public: bool, role: string, is_anonymized: bool}
     */
    private function editableRow(GameMasterModel $gm): array
    {
        return [
            'id' => $gm->id,
            'user_id' => $gm->user_id,
            'first_name' => $gm->first_name ?? '',
            'last_name' => $gm->last_name ?? '',
            'email' => $gm->email ?? '',
            'phone' => $gm->phone ?? '',
            'custom_title' => $gm->custom_title ?? '',
            'is_name_public' => (bool) $gm->is_name_public,
            'role' => $gm->role->value,
            'is_anonymized' => $gm->isAnonymized(),
        ];
    }

    /**
     * The author as main director of a table that has no record of theirs yet (named as on the
     * create form: the first word of the account name, then the rest; custom title, phone and name
     * visibility from their shared record).
     *
     * @return array{id: string|null, user_id: string|null, first_name: string, last_name: string, email: string, phone: string, custom_title: string, is_name_public: bool, role: string, is_anonymized: bool}
     */
    private function newAuthorRow(string $authorId): array
    {
        $author = UserModel::query()->findOrFail($authorId);
        $name = explode(' ', (string) $author->name, 2);

        return [
            'id' => null,
            'user_id' => $authorId,
            'first_name' => $name[0],
            'last_name' => $name[1] ?? '',
            'email' => (string) $author->email,
            // Saving writes them to the author's shared record: they start from it
            ...$this->getAuthorGameMasterProfile($authorId),
            'role' => GameMasterRole::Main->value,
            'is_anonymized' => false,
        ];
    }

    /**
     * The author's main director record, the one their tables share (found as
     * GameMasterService::findOrCreateGameMaster finds it).
     */
    private function authorsSharedRecord(string $authorId): ?GameMasterModel
    {
        return GameMasterModel::query()
            ->where('user_id', $authorId)
            ->where('role', GameMasterRole::Main->value)
            ->first();
    }

    /**
     * Approving or rejecting is only for an item its author sent to review.
     */
    private function assertInReview(?FrontendCreationStatus $status): void
    {
        if ($status !== FrontendCreationStatus::PendingReview) {
            throw NotEditableException::forStatus($status->value ?? 'not_frontend');
        }
    }

    /**
     * Refusal for an author changing a table or campaign outside an unpublished draft (or legacy rejected item).
     */
    private function notChangeableByAuthor(bool $isPublished, ?FrontendCreationStatus $status): NotEditableException
    {
        return NotEditableException::forStatus($isPublished ? 'published' : ($status->value ?? 'not_frontend'));
    }

    private function determineInitialStatus(string $userId): FrontendCreationStatus
    {
        return $this->publishesWithoutReview($userId)
            ? FrontendCreationStatus::Approved
            : FrontendCreationStatus::Draft;
    }

    /**
     * The roles and permissions chosen for the 'role_based' mode stay stored when the mode
     * changes, so they count in that mode only.
     */
    public function publishesWithoutReview(string $userId): bool
    {
        return match ($this->settingsReader->getPublicationMode()) {
            'auto' => true,
            'role_based' => $this->checkAutoPublishEligibility($userId),
            default => false,
        };
    }

    private function checkAutoPublishEligibility(string $userId): bool
    {
        $user = UserModel::find($userId);
        if ($user === null) {
            return false;
        }

        // Check if user has any of the auto-publish roles
        $roles = $this->settingsReader->getAutoPublishRoles();
        if ($roles !== [] && $this->authorizationService->hasAnyRole($user, $roles)) {
            return true;
        }

        // Check if user has any of the auto-publish permissions
        $permissions = $this->settingsReader->getAutoPublishPermissions();

        return $permissions !== [] && $this->authorizationService->canAny($user, $permissions);
    }
}
