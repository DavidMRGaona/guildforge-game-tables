<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Application\Services\ParticipantInformationServiceInterface;
use Modules\GameTables\Application\Services\TableDirectionInterface;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * Reads and writes only the `participant_information` column, through the model, so saving it
 * changes nothing else of the record and the observers log who changed it.
 */
final readonly class ParticipantInformationService implements ParticipantInformationServiceInterface
{
    public function __construct(
        private TableDirectionInterface $tableDirection,
        private CampaignDirectionInterface $campaignDirection,
        private CampaignRosterRepositoryInterface $roster,
    ) {}

    public function forTable(string $gameTableId): ?string
    {
        $table = $this->table($gameTableId);

        if (! $table instanceof GameTableModel) {
            return null;
        }

        return $table->campaign_id !== null ? $this->forCampaign($table->campaign_id) : $table->participant_information;
    }

    public function forCampaign(string $campaignId): ?string
    {
        return CampaignModel::query()->whereKey($campaignId)->value('participant_information');
    }

    public function seesForTable(string $gameTableId, ?string $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        $table = $this->table($gameTableId);

        if (! $table instanceof GameTableModel) {
            return false;
        }

        if ($this->isRegistered($table->id, $userId) || $this->tableDirection->isDirector($table->id, $userId)) {
            return true;
        }

        return $table->campaign_id !== null
            ? $this->seesForCampaign($table->campaign_id, $userId)
            : $this->wroteOnTheSite($table, $userId);
    }

    public function seesForCampaign(string $campaignId, ?string $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        return $this->campaignDirection->isDirector($campaignId, $userId)
            || $this->roster->contains(new CampaignId($campaignId), $userId);
    }

    public function mayEditTable(string $gameTableId, string $userId): bool
    {
        $table = $this->table($gameTableId);

        if (! $table instanceof GameTableModel || $table->campaign_id !== null) {
            return false;
        }

        return $this->wroteOnTheSite($table, $userId) || $this->tableDirection->isDirector($table->id, $userId);
    }

    public function mayEditCampaign(string $campaignId, string $userId): bool
    {
        return $this->campaignDirection->isDirector($campaignId, $userId);
    }

    public function updateTable(string $gameTableId, ?string $text): void
    {
        $table = GameTableModel::query()->findOrFail($gameTableId);
        $table->participant_information = $text;
        $table->save();
    }

    public function updateCampaign(string $campaignId, ?string $text): void
    {
        $campaign = CampaignModel::query()->findOrFail($campaignId);
        $campaign->participant_information = $text;
        $campaign->save();
    }

    private function table(string $gameTableId): ?GameTableModel
    {
        return GameTableModel::query()
            ->select(['id', 'campaign_id', 'created_by', 'frontend_creation_status', 'participant_information'])
            ->find($gameTableId);
    }

    /**
     * A confirmed spot or a place on the waiting list: a pending, cancelled or rejected one reads nothing.
     */
    private function isRegistered(string $gameTableId, string $userId): bool
    {
        return ParticipantModel::query()
            ->where('game_table_id', $gameTableId)
            ->where('user_id', $userId)
            ->whereIn('status', [ParticipantStatus::Confirmed->value, ParticipantStatus::WaitingList->value])
            ->exists();
    }

    /**
     * The author of a table created on the site, as CampaignDirection counts a campaign's: a table
     * created in the panel has no author here, only its directors.
     */
    private function wroteOnTheSite(GameTableModel $table, string $userId): bool
    {
        return $table->created_by === $userId && $table->frontend_creation_status !== null;
    }
}
