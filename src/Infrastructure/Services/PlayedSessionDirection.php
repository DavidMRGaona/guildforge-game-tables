<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;

/**
 * A session already played keeps whoever directed it (game-tables#417). It follows its campaign until
 * the campaign's direction is about to change, or the campaign to go: right then, whoever directed it
 * is written on the session, which stops following. The one place that does it, asked before any of it.
 *
 * Only the link to the director's record is written, never a copy of their data. The links say who
 * directed it, never who manages it now (GameTableModel::managingGameMasters()).
 *
 * The campaign is locked before its sessions, and these by id, as the rest of the module does.
 */
final readonly class PlayedSessionDirection
{
    /**
     * An account deleted for good takes the campaigns it created through the foreign key, unseen.
     */
    public static function register(): void
    {
        UserModel::forceDeleting(static function (UserModel $user): void {
            DB::transaction(static function () use ($user): void {
                /** @var list<string> $campaigns */
                $campaigns = CampaignModel::query()->where('created_by', $user->id)->orderBy('id')->pluck('id')->all();

                if ($campaigns === []) {
                    return;
                }

                UserModel::query()->withTrashed()->whereKey($user->id)->lockForUpdate()->value('id');

                foreach ($campaigns as $campaign) {
                    app(self::class)->beforeDeleting($campaign);
                }
            });
        });
    }

    public function beforeChanging(string $campaignId): void
    {
        DB::transaction(function () use ($campaignId): void {
            CampaignModel::query()->whereKey($campaignId)->lock(ActivityLocks::TO_WRITE)->value('id');
            $this->keepAll($campaignId);
        });
    }

    /**
     * With the lock deleting needs, or asking for it later would wait for whoever points at the campaign.
     */
    public function beforeDeleting(string $campaignId): void
    {
        DB::transaction(function () use ($campaignId): void {
            CampaignModel::query()->whereKey($campaignId)->lockForUpdate()->value('id');
            $this->keepAll($campaignId);
        });
    }

    /**
     * The session is taken out of its campaign: the caller saves it, still on it in the database.
     */
    public function beforeLeaving(string $sessionId, string $campaignId): void
    {
        DB::transaction(function () use ($sessionId, $campaignId): void {
            $this->keep($this->following($campaignId)->whereKey($sessionId), $campaignId);
        });
    }

    private function keepAll(string $campaignId): void
    {
        $this->keep($this->following($campaignId), $campaignId);
    }

    /**
     * @return Builder<GameTableModel>
     */
    private function following(string $campaignId): Builder
    {
        return GameTableModel::query()->followingWhenPlayed()->where('campaign_id', $campaignId);
    }

    /**
     * @param  Builder<GameTableModel>  $sessions
     */
    private function keep(Builder $sessions, string $campaignId): void
    {
        /** @var list<string> $ids */
        $ids = $sessions->orderBy('id')->lock(ActivityLocks::TO_WRITE)->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        $directors = CampaignModel::query()->findOrFail($campaignId)->gameMasters()->get();

        foreach ($ids as $id) {
            $this->write($id, $directors);
        }

        // Through the base query: nothing about the session itself changed
        GameTableModel::query()->whereKey($ids)->toBase()->update(['keeps_direction' => true]);
    }

    /**
     * Their row on the session says already that they were left out of it, or that they are its own.
     *
     * @param  Collection<int, GameMasterModel>  $directors
     */
    private function write(string $sessionId, Collection $directors): void
    {
        // Left from before the session was opened again: whoever directed it then did not direct this one
        $this->rows($sessionId)->where('source', GameTableModel::KEPT)->where('excluded', false)->delete();
        $written = $this->rows($sessionId)->pluck('source', 'game_master_id');

        foreach ($directors as $director) {
            $pivot = $director->getRelation('pivot');
            $order = $pivot instanceof Pivot ? (int) $pivot->getAttribute('sort_order') : 0;

            if (! $written->has($director->id)) {
                $this->rows($sessionId)->insert([
                    'game_table_id' => $sessionId,
                    'game_master_id' => $director->id,
                    'source' => GameTableModel::KEPT,
                    'excluded' => false,
                    'sort_order' => $order,
                    // Since they were given the campaign: the retention period of an external one counts from it
                    'created_at' => $pivot instanceof Pivot ? $pivot->getRawOriginal('created_at') : null,
                    'updated_at' => $pivot instanceof Pivot ? $pivot->getRawOriginal('updated_at') : null,
                ]);
            } elseif ($written->get($director->id) !== GameTableModel::LOCAL) {
                $this->rows($sessionId)->where('game_master_id', $director->id)->update(['source' => GameTableModel::KEPT, 'sort_order' => $order]);
            }
        }
    }

    private function rows(string $sessionId): \Illuminate\Database\Query\Builder
    {
        return DB::table('gametables_table_gm')->where('game_table_id', $sessionId);
    }
}
