<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\RosterAccess;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Exceptions\CampaignNotFoundException;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\GameSystemId;
use Modules\GameTables\Domain\ValueObjects\GenreKey;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;

final readonly class EloquentCampaignRepository implements CampaignRepositoryInterface
{
    public function save(Campaign $campaign): void
    {
        $columns = $this->toArray($campaign);
        $changed = LoadedColumns::changed($campaign, $columns);

        if ($changed === null) {
            $model = CampaignModel::query()->updateOrCreate(['id' => $campaign->id->value], $columns);
        } else {
            // Deleted since it was read: never written again
            $model = CampaignModel::query()->find($campaign->id->value)
                ?? throw CampaignNotFoundException::withId($campaign->id->value);
            $model->fill($changed)->save();
        }

        LoadedColumns::remember($campaign, $columns);

        // Null leaves them as they are: only a list (empty included) replaces the stored ones
        if ($campaign->contentWarningIds !== null) {
            $model->contentWarnings()->sync($campaign->contentWarningIds);
        }
    }

    public function find(CampaignId $id): ?Campaign
    {
        $model = CampaignModel::query()->find($id->value);

        if ($model === null) {
            return null;
        }

        return $this->toEntity($model);
    }

    public function findOrFail(CampaignId $id): Campaign
    {
        $campaign = $this->find($id);

        if (! $campaign instanceof Campaign) {
            throw CampaignNotFoundException::withId($id->value);
        }

        return $campaign;
    }

    public function delete(CampaignId $id): void
    {
        // Through the model, so its observers hear of it whatever path deletes a campaign
        CampaignModel::query()->whereKey($id->value)->first()?->delete();
    }

    /**
     * @return array<Campaign>
     */
    public function getActive(): array
    {
        return CampaignModel::query()
            ->whereIn('status', [CampaignStatus::Recruiting->value, CampaignStatus::Active->value])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (CampaignModel $model): Campaign => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<Campaign>
     */
    public function getByStatus(CampaignStatus $status): array
    {
        return CampaignModel::query()
            ->where('status', $status->value)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (CampaignModel $model): Campaign => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<Campaign>
     */
    public function getByGameSystem(GameSystemId $gameSystemId): array
    {
        return CampaignModel::query()
            ->where('game_system_id', $gameSystemId->value)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (CampaignModel $model): Campaign => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<Campaign>
     */
    public function getByCreator(string $userId): array
    {
        return CampaignModel::query()
            ->where('created_by', $userId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (CampaignModel $model): Campaign => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<Campaign>
     */
    public function all(): array
    {
        return CampaignModel::query()
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (CampaignModel $model): Campaign => $this->toEntity($model))
            ->all();
    }

    public function findPublishedModelWithRelations(string $id): ?object
    {
        return CampaignModel::query()
            ->with([
                'gameSystem',
                'gameTables' => function ($query): void {
                    $query->where('is_published', true)
                        ->with(['gameSystem', 'gameMasters.user', 'participants'])
                        ->orderedByStart();
                },
                'gameMasters.user',
                'contentWarnings',
            ])
            ->withCount(['players' => fn ($players) => $players->whereNull('users.anonymized_at')])
            ->where('id', $id)
            ->shownOnItsPage()
            ->first();
    }

    public function findPublishedModelBySlugWithRelations(string $slug): ?object
    {
        return CampaignModel::query()
            ->with([
                'gameSystem',
                'gameTables' => function ($query): void {
                    $query->where('is_published', true)
                        ->with(['gameSystem', 'gameMasters.user', 'participants'])
                        ->orderedByStart();
                },
                'gameMasters.user',
                'contentWarnings',
            ])
            ->withCount(['players' => fn ($players) => $players->whereNull('users.anonymized_at')])
            ->where('slug', $slug)
            ->shownOnItsPage()
            ->first();
    }

    public function toEntity(CampaignModel $model): Campaign
    {
        $campaign = new Campaign(
            id: new CampaignId($model->id),
            gameSystemId: new GameSystemId($model->game_system_id),
            createdBy: $model->created_by,
            title: $model->title,
            slug: $model->slug ?? '',
            status: $model->status,
            description: $model->description,
            frequency: $model->frequency,
            sessionCount: $model->session_count,
            currentSession: $model->current_session,
            acceptsNewPlayers: $model->accepts_new_players,
            maxPlayers: $model->max_players,
            imagePublicId: $model->image_public_id,
            isPublished: $model->is_published,
            frontendCreationStatus: $model->frontend_creation_status,
            moderationNotes: $model->moderation_notes,
            createdAt: $model->created_at !== null
                ? DateTimeImmutable::createFromInterface($model->created_at)
                : null,
            updatedAt: $model->updated_at !== null
                ? DateTimeImmutable::createFromInterface($model->updated_at)
                : null,
            rosterAccess: $model->roster_access ?? RosterAccess::Anyone,
            language: $model->language,
            experienceLevel: $model->experience_level,
            minPlayers: $model->min_players,
            tableFormat: $model->table_format,
            location: $model->location,
            onlineUrl: $model->online_url,
            scheduleNotes: $model->schedule_notes,
            genres: $model->genres !== null ? GenreKey::listFrom($model->genres) : null,
            tone: $model->tone,
            characterCreation: $model->character_creation,
            safetyTools: $model->safety_tools !== null ? array_map(SafetyTool::from(...), $model->safety_tools) : null,
            // From the loaded relation when a list eager-loaded it
            contentWarningIds: $model->relationLoaded('contentWarnings')
                ? $model->contentWarnings->pluck('id')->all()
                : $model->contentWarnings()->pluck('id')->all(),
            customWarnings: $model->custom_warnings,
        );
        LoadedColumns::remember($campaign, $this->toArray($campaign));

        return $campaign;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Campaign $campaign): array
    {
        return [
            'id' => $campaign->id->value,
            'game_system_id' => $campaign->gameSystemId->value,
            'created_by' => $campaign->createdBy,
            'title' => $campaign->title,
            'slug' => $campaign->slug,
            'description' => $campaign->description,
            'frequency' => $campaign->frequency?->value,
            'status' => $campaign->status->value,
            'session_count' => $campaign->sessionCount,
            'current_session' => $campaign->currentSession,
            'accepts_new_players' => $campaign->acceptsNewPlayers,
            'max_players' => $campaign->maxPlayers,
            'image_public_id' => $campaign->imagePublicId,
            'is_published' => $campaign->isPublished,
            'frontend_creation_status' => $campaign->frontendCreationStatus?->value,
            'moderation_notes' => $campaign->moderationNotes,
            'roster_access' => $campaign->rosterAccess->value,
            'language' => $campaign->language,
            'experience_level' => $campaign->experienceLevel?->value,
            'min_players' => $campaign->minPlayers,
            'table_format' => $campaign->tableFormat?->value,
            'location' => $campaign->location,
            'online_url' => $campaign->onlineUrl,
            'schedule_notes' => $campaign->scheduleNotes,
            'genres' => $campaign->genres !== null
                ? array_map(static fn (GenreKey $key): string => $key->value, $campaign->genres)
                : null,
            'tone' => $campaign->tone?->value,
            'character_creation' => $campaign->characterCreation?->value,
            'safety_tools' => $campaign->safetyTools !== null
                ? array_map(static fn (SafetyTool $tool): string => $tool->value, $campaign->safetyTools)
                : null,
            'custom_warnings' => $campaign->customWarnings,
        ];
    }
}
