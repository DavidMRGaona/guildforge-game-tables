<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Application\DTOs\CampaignGameMasterResponseDTO;
use Modules\GameTables\Application\DTOs\CampaignResponseDTO;
use Modules\GameTables\Application\DTOs\GameTableListDTO;
use Modules\GameTables\Application\Services\CampaignQueryServiceInterface;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameSystemRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GenreKey;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

final readonly class CampaignQueryService implements CampaignQueryServiceInterface
{
    public function __construct(
        private CampaignRepositoryInterface $campaignRepository,
        private GameSystemRepositoryInterface $gameSystemRepository,
        private SeatCounter $seatCounter,
    ) {}

    public function getPublishedCampaignsPaginated(
        int $page,
        int $perPage,
        ?array $gameSystemIds = null,
        ?string $status = null,
        ?string $genre = null,
    ): array {
        $query = $this->buildQuery($gameSystemIds, $status, $genre);

        $campaigns = $query
            ->orderBy('created_at', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return $campaigns->map(fn (CampaignModel $campaign) => $this->toDTO($campaign))->all();
    }

    public function getPublishedCampaignsTotal(
        ?array $gameSystemIds = null,
        ?string $status = null,
        ?string $genre = null,
    ): int {
        return $this->buildQuery($gameSystemIds, $status, $genre)->count();
    }

    public function getGenreKeysInList(): array
    {
        $query = CampaignModel::query()->publiclyListed()->whereNotNull('genres');

        return GenreKey::valuesInLists($query->pluck('genres')->all());
    }

    public function findPublished(string $id): ?CampaignResponseDTO
    {
        $campaign = $this->campaignRepository->findPublishedModelWithRelations($id);

        if ($campaign === null) {
            return null;
        }

        /** @var CampaignModel $campaign */
        return $this->toDetailDTO($campaign);
    }

    public function findPublishedBySlug(string $slug): ?CampaignResponseDTO
    {
        $campaign = $this->campaignRepository->findPublishedModelBySlugWithRelations($slug);

        if ($campaign === null) {
            return null;
        }

        /** @var CampaignModel $campaign */
        return $this->toDetailDTO($campaign);
    }

    public function getGameSystemsWithCampaigns(): array
    {
        return $this->gameSystemRepository->getActiveWithPublishedCampaignCount();
    }

    /**
     * @param  array<string>|null  $gameSystemIds
     * @return Builder<CampaignModel>
     */
    private function buildQuery(
        ?array $gameSystemIds = null,
        ?string $status = null,
        ?string $genre = null,
    ): Builder {
        $query = CampaignModel::query()
            ->with(['gameSystem', 'gameMasters.user', 'contentWarnings'])
            ->withCount([
                'gameTables',
                'players' => fn ($players) => $players->whereNull('users.anonymized_at'),
            ])
            ->publiclyListed();

        if ($gameSystemIds !== null && count($gameSystemIds) > 0) {
            $query->whereIn('game_system_id', $gameSystemIds);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        // A key of the campaign's JSON list, compared whole
        if ($genre !== null) {
            $query->whereJsonContains('genres', $genre);
        }

        return $query;
    }

    /**
     * @return list<CampaignGameMasterResponseDTO>
     */
    private function directorsOf(CampaignModel $campaign): array
    {
        return array_map(
            static fn (GameMasterModel $gm): CampaignGameMasterResponseDTO => CampaignGameMasterResponseDTO::fromModel($gm, $campaign->gameSystem?->game_master_title),
            $campaign->directors(),
        );
    }

    private function toDTO(CampaignModel $campaign): CampaignResponseDTO
    {
        $gameMasters = $this->directorsOf($campaign);

        return new CampaignResponseDTO(
            id: $campaign->id,
            title: $campaign->title,
            slug: $campaign->slug,
            description: $campaign->description,
            gameSystemId: $campaign->game_system_id,
            gameSystemName: $campaign->gameSystem->name ?? '',
            createdBy: $campaign->created_by,
            status: $campaign->status,
            frequency: $campaign->frequency,
            maxPlayers: $campaign->max_players,
            currentPlayers: $campaign->players_count ?? 0,
            isPublished: $campaign->is_published,
            isRecruiting: $campaign->status === CampaignStatus::Recruiting,
            acceptsNewPlayers: $campaign->accepts_new_players,
            sessionCount: $campaign->session_count,
            currentSession: $campaign->current_session,
            totalSessions: $campaign->game_tables_count ?? 0,
            imagePublicId: $campaign->image_public_id,
            gameMasters: $gameMasters,
            gameTables: [],
            hasActiveOrUpcomingTables: false,
            createdAt: $campaign->created_at,
            updatedAt: $campaign->updated_at,
            language: $campaign->language,
            experienceLevel: $campaign->experience_level,
            minPlayers: $campaign->min_players,
            tableFormat: $campaign->table_format,
            location: $campaign->location,
            onlineUrl: $campaign->online_url,
            scheduleNotes: $campaign->schedule_notes,
            genres: GenreKey::valuesOf($campaign->genres ?? []),
            tone: $campaign->tone,
            characterCreation: $campaign->character_creation,
            safetyTools: array_map(SafetyTool::from(...), $campaign->safety_tools ?? []),
            contentWarningIds: $campaign->contentWarnings->pluck('id')->all(),
            contentWarnings: $campaign->contentWarnings->pluck('name')->all(),
            customWarnings: $campaign->custom_warnings ?? [],
        );
    }

    private function toDetailDTO(CampaignModel $campaign): CampaignResponseDTO
    {
        $gameMasters = $this->directorsOf($campaign);

        $gameTables = $campaign->gameTables->map(
            fn (GameTableModel $table) => $this->toGameTableListDTO($table->setRelation('campaign', $campaign))
        )->all();

        $hasActiveOrUpcoming = $this->hasActiveOrUpcomingTables($campaign);

        return new CampaignResponseDTO(
            id: $campaign->id,
            title: $campaign->title,
            slug: $campaign->slug,
            description: $campaign->description,
            gameSystemId: $campaign->game_system_id,
            gameSystemName: $campaign->gameSystem->name ?? '',
            createdBy: $campaign->created_by,
            status: $campaign->status,
            frequency: $campaign->frequency,
            maxPlayers: $campaign->max_players,
            currentPlayers: $campaign->players_count ?? 0,
            isPublished: $campaign->is_published,
            isRecruiting: $campaign->status === CampaignStatus::Recruiting,
            acceptsNewPlayers: $campaign->accepts_new_players,
            sessionCount: $campaign->session_count,
            currentSession: $campaign->current_session,
            totalSessions: $campaign->gameTables->count(),
            imagePublicId: $campaign->image_public_id,
            gameMasters: $gameMasters,
            gameTables: $gameTables,
            hasActiveOrUpcomingTables: $hasActiveOrUpcoming,
            createdAt: $campaign->created_at,
            updatedAt: $campaign->updated_at,
            language: $campaign->language,
            experienceLevel: $campaign->experience_level,
            minPlayers: $campaign->min_players,
            tableFormat: $campaign->table_format,
            location: $campaign->location,
            onlineUrl: $campaign->online_url,
            scheduleNotes: $campaign->schedule_notes,
            genres: GenreKey::valuesOf($campaign->genres ?? []),
            tone: $campaign->tone,
            characterCreation: $campaign->character_creation,
            safetyTools: array_map(SafetyTool::from(...), $campaign->safety_tools ?? []),
            contentWarningIds: $campaign->contentWarnings->pluck('id')->all(),
            contentWarnings: $campaign->contentWarnings->pluck('name')->all(),
            customWarnings: $campaign->custom_warnings ?? [],
        );
    }

    private function toGameTableListDTO(GameTableModel $table): GameTableListDTO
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

    private function hasActiveOrUpcomingTables(CampaignModel $campaign): bool
    {
        $now = Carbon::now();

        return $campaign->gameTables->contains(function (GameTableModel $table) use ($now): bool {
            $isScheduled = $table->status === TableStatus::Scheduled;
            $isInProgress = $table->status === TableStatus::InProgress;
            $isFuture = $table->starts_at >= $now;

            return ($isScheduled && $isFuture) || $isInProgress;
        });
    }
}
