<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\GameMasterResponseDTO;
use Modules\GameTables\Application\DTOs\GameTableListDTO;
use Modules\GameTables\Application\DTOs\GameTableResponseDTO;
use Modules\GameTables\Application\DTOs\ParticipantResponseDTO;
use Modules\GameTables\Application\Services\EventWithTablesQueryInterface;
use Modules\GameTables\Application\Services\GameTableQueryServiceInterface;
use Modules\GameTables\Domain\Entities\GameTable;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Repositories\GameSystemRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GenreKey;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

final readonly class GameTableQueryService implements GameTableQueryServiceInterface
{
    public function __construct(
        private GameTableRepositoryInterface $gameTableRepository,
        private GameSystemRepositoryInterface $gameSystemRepository,
        private EventWithTablesQueryInterface $eventWithTablesQuery,
        private SeatCounter $seatCounter,
    ) {}

    public function getPublishedTablesPaginated(
        int $page,
        int $perPage,
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): array {
        $query = $this->buildPublishedQuery($gameSystemIds, $format, $status, $eventId, $campaignId, $genre);

        $tables = $query
            ->orderedByStart()
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return $tables->map(fn (GameTableModel $table) => $this->toListDTO($table))->all();
    }

    public function getPublishedTablesTotal(
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): int {
        return $this->buildPublishedQuery($gameSystemIds, $format, $status, $eventId, $campaignId, $genre)->count();
    }

    public function getGenreKeysInList(?string $eventId = null, ?string $campaignId = null): array
    {
        $query = $this->listed(GameTableModel::query(), $eventId, $campaignId)->whereNotNull('genres');

        return GenreKey::valuesInLists($query->pluck('genres')->all());
    }

    public function getUpcomingTables(
        \DateTimeInterface $from,
        \DateTimeInterface $to,
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): array {
        $timezone = app(TimezoneServiceInterface::class);

        // Everything the calendar cards read, loaded with the list (no query per table)
        $query = $this->inEventOrCampaign(
            SeatCounter::withPlayerSeatCounts(GameTableModel::query())
                ->with(['gameSystem', 'event', 'gameMasters.user', 'campaign.gameMasters.user'])
                ->publiclyListed(),
            $eventId,
            $campaignId,
        );

        // The month decides which tables show, past ones included: no "future only" here
        $tables = $this->narrowed($query, $gameSystemIds, $format, $status, $genre)
            // Bound in the storage zone: the callers may give the bounds in another one
            ->whereBetween('starts_at', [$timezone->toStorage($from), $timezone->toStorage($to)])
            ->orderedByStart()
            ->get();

        return $tables->map(fn (GameTableModel $table): GameTableListDTO => $this->toListDTO($table))->all();
    }

    public function findPubliclyListed(string $id): ?GameTableListDTO
    {
        // Ids are UUIDs: anything else would be a query error on PostgreSQL.
        if (! Str::isUuid($id)) {
            return null;
        }

        $table = SeatCounter::withPlayerSeatCounts(GameTableModel::query())
            ->with(['gameSystem', 'event', 'gameMasters.user', 'campaign.gameMasters.user'])
            ->publiclyListed()
            ->whereKey($id)
            ->first();

        return $table instanceof GameTableModel ? $this->toListDTO($table) : null;
    }

    public function findPublished(string $id): ?GameTableResponseDTO
    {
        $table = $this->gameTableRepository->findPublishedModelWithRelations($id);

        if ($table === null) {
            return null;
        }

        /** @var GameTableModel $table */
        return $this->toResponseDTO($table);
    }

    public function findPublishedBySlug(string $slug): ?GameTableResponseDTO
    {
        $table = $this->gameTableRepository->findPublishedModelBySlugWithRelations($slug);

        if ($table === null) {
            return null;
        }

        /** @var GameTableModel $table */
        return $this->toResponseDTO($table);
    }

    public function getGameSystemsWithTables(): array
    {
        return $this->gameSystemRepository->getActiveWithPublishedTableCount();
    }

    public function getEventsWithTables(): array
    {
        return $this->eventWithTablesQuery->getEventsWithPublishedTables();
    }

    /**
     * @param  array<string>|null  $gameSystemIds
     * @return Builder<GameTableModel>
     */
    private function buildPublishedQuery(
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): Builder {
        $query = $this->listed(
            SeatCounter::withPlayerSeatCounts(GameTableModel::query())
                ->with(['gameSystem', 'event', 'gameMasters.user', 'campaign.gameMasters.user']),
            $eventId,
            $campaignId,
        );

        return $this->narrowed($query, $gameSystemIds, $format, $status, $genre);
    }

    /**
     * The filters the list and the tables calendar share, besides the event and the campaign
     *
     * @param  Builder<GameTableModel>  $query
     * @param  array<int, string>|null  $gameSystemIds
     * @return Builder<GameTableModel>
     */
    private function narrowed(Builder $query, ?array $gameSystemIds, ?string $format, ?string $status, ?string $genre): Builder
    {
        if ($gameSystemIds !== null && count($gameSystemIds) > 0) {
            $query->whereIn('game_system_id', $gameSystemIds);
        }

        if ($format !== null) {
            $query->where('table_format', $format);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        // A key of the table's JSON list, compared whole (horror never matches horror_comedy)
        if ($genre !== null) {
            $query->whereJsonContains('genres', $genre);
        }

        return $query;
    }

    /**
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    private function inEventOrCampaign(Builder $query, ?string $eventId, ?string $campaignId): Builder
    {
        if ($eventId !== null) {
            $query->where('event_id', $eventId);
        }

        if ($campaignId !== null) {
            $query->where('campaign_id', $campaignId);
        }

        return $query;
    }

    /**
     * The tables the list shows: the published ones of the event or campaign browsed, and only
     * the future ones unless browsing one (whose page decides what it shows). Shared by the list
     * and the genres its filter offers, so both always read the same tables.
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    private function listed(Builder $query, ?string $eventId, ?string $campaignId): Builder
    {
        $this->inEventOrCampaign($query->publiclyListed(), $eventId, $campaignId);

        if ($eventId === null && $campaignId === null) {
            $query->where('starts_at', '>=', now());
        }

        return $query;
    }

    private function toListDTO(GameTableModel $table): GameTableListDTO
    {
        $mainGameMasterName = $table->loadedMainGameMaster()?->cardName($table->gameSystem?->game_master_title) ?? '';

        return new GameTableListDTO(
            id: $table->id,
            title: $table->title,
            slug: $table->slug,
            gameSystemName: $table->gameSystem->name ?? '',
            startsAt: $table->starts_at,
            durationMinutes: $table->duration_minutes,
            tableFormat: $table->table_format,
            tableType: $table->table_type,
            status: $table->status,
            location: $table->location,
            onlineUrl: $table->online_url,
            minPlayers: $table->min_players,
            maxPlayers: $table->max_players,
            // The taken seats the table page shows
            currentPlayers: $this->seatCounter->takenPlayerSeatsOf($table),
            isPublished: $table->is_published,
            mainGameMasterName: $mainGameMasterName,
            eventId: $table->event_id,
            eventTitle: $table->event?->title,
            imagePublicId: $table->image_public_id,
            synopsis: $table->synopsis,
        );
    }

    private function toResponseDTO(GameTableModel $table): GameTableResponseDTO
    {
        $participants = $table->participants->map(fn ($p) => new ParticipantResponseDTO(
            id: $p->id,
            gameTableId: $p->game_table_id,
            userId: $p->user_id,
            userName: $p->user !== null ? AccountPublicName::labelOf($p->user) : '',
            role: $p->role,
            status: $p->status,
            waitingListPosition: $p->waiting_list_position,
            notes: $p->notes,
            confirmedAt: $p->confirmed_at,
            createdAt: $p->created_at,
        ))->all();

        // The effective directors (own, then the campaign's, minus those excluded), as on the cards
        $gameMasters = array_map(
            fn (GameMasterModel $gm): GameMasterResponseDTO => GameMasterResponseDTO::fromModel($gm, $table->id, $table->gameSystem?->game_master_title),
            $table->loadedEffectiveGameMasters(),
        );

        return new GameTableResponseDTO(
            id: $table->id,
            title: $table->title,
            slug: $table->slug,
            synopsis: $table->synopsis,
            gameSystemId: $table->game_system_id,
            gameSystemName: $table->gameSystem->name ?? '',
            campaignId: $table->campaign_id,
            campaignTitle: $table->campaign?->title,
            eventId: $table->event_id,
            eventTitle: $table->event?->title,
            createdBy: $table->created_by,
            tableType: $table->table_type,
            tableFormat: $table->table_format,
            status: $table->status,
            startsAt: $table->starts_at,
            durationMinutes: $table->duration_minutes,
            location: $table->location,
            onlineUrl: $table->online_url,
            minPlayers: $table->min_players,
            maxPlayers: $table->max_players,
            maxSpectators: $table->max_spectators,
            minimumAge: $table->minimum_age,
            language: $table->language,
            experienceLevel: $table->experience_level,
            characterCreation: $table->character_creation,
            genres: GenreKey::valuesOf($table->genres ?? []),
            tone: $table->tone,
            safetyTools: $table->safety_tools !== null
                ? array_map(SafetyTool::from(...), $table->safety_tools)
                : [],
            contentWarnings: $table->contentWarnings->pluck('name')->all(),
            customWarnings: $table->custom_warnings ?? [],
            registrationType: $table->registration_type,
            membersEarlyAccessDays: $table->members_early_access_days,
            registrationOpensAt: $table->registration_opens_at,
            registrationClosesAt: $table->registration_closes_at,
            effectiveRegistrationClosesAt: GameTable::effectiveClosingFor(
                $table->starts_at,
                $table->duration_minutes,
                $table->accepts_registrations_in_progress ?? false,
                $table->registration_closes_at,
            ),
            autoConfirm: $table->auto_confirm,
            acceptsRegistrationsInProgress: $table->accepts_registrations_in_progress ?? false,
            delegatesRegistrations: $table->delegates_registrations ?? false,
            isPublished: $table->is_published,
            publishedAt: $table->published_at,
            frontendCreationStatus: $table->frontend_creation_status,
            notes: $table->notes,
            imagePublicId: $table->image_public_id,
            participants: $participants,
            gameMasters: $gameMasters,
            createdAt: $table->created_at,
            updatedAt: $table->updated_at,
        );
    }
}
