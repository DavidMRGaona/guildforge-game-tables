<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * What an account proposed from the site and nobody approved. It goes with the account unless somebody
 * signed up or somebody else with an account directs it too. The one place that says which ones, for
 * whoever deletes them and for the locks taken before.
 */
final readonly class UnapprovedProposals
{
    /**
     * @return Builder<GameTableModel>
     */
    public function tablesOf(string $userId): Builder
    {
        return $this->unpublished(GameTableModel::query(), $userId);
    }

    /**
     * @return Builder<GameTableModel>
     */
    public function tablesToDelete(string $userId): Builder
    {
        return $this->tablesOf($userId)
            ->whereDoesntHave('participants')
            ->whereDoesntHave('gameMasters', $this->anotherAccount($userId))
            ->whereDoesntHave('campaign.gameMasters', $this->anotherAccount($userId));
    }

    /**
     * With no sessions, or only some that are deleted as well: those go first.
     *
     * @return Builder<CampaignModel>
     */
    public function campaignsToDelete(string $userId): Builder
    {
        return $this->unpublished(CampaignModel::query(), $userId)
            ->whereDoesntHave('players')
            ->whereDoesntHave('gameTables', fn (Builder $session): Builder => $session->whereNotIn('gametables_tables.id', $this->tablesToDelete($userId)->select('id')))
            ->whereDoesntHave('gameMasters', $this->anotherAccount($userId));
    }

    /**
     * @template TModel of GameTableModel|CampaignModel
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function unpublished(Builder $query, string $userId): Builder
    {
        return $query
            ->where('created_by', $userId)
            ->where('is_published', false)
            ->whereIn('frontend_creation_status', [
                FrontendCreationStatus::Draft->value,
                FrontendCreationStatus::PendingReview->value,
                FrontendCreationStatus::Rejected->value,
            ]);
    }

    /**
     * @return Closure(Builder<GameMasterModel>): mixed
     */
    private function anotherAccount(string $userId): Closure
    {
        return static fn (Builder $director): Builder => $director->whereNotNull('user_id')->where('user_id', '<>', $userId);
    }
}
