<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;

/**
 * Locks what an erasure is going to write on, or on what hangs from it: every campaign first and then
 * every table, by id, as the rest of the module takes them before their registrations, directors,
 * requests and invitations. The sources run one after the other in the same transaction: were each to
 * lock its own as it goes, the erasure and whoever edits a table, or two erasures, could wait for each
 * other, and the database would cancel one of them.
 *
 * FOR NO KEY UPDATE, never lockForUpdate(): it keeps every other change to the row waiting all the same,
 * but not somebody who only points at it. Moving a session into a campaign writes the table and then
 * checks the campaign: with FOR UPDATE that would be the opposite order.
 *
 * Held until the caller's transaction ends, and harmless when already held.
 */
final readonly class ActivityLocks
{
    public function holdFor(PersonalDataSubject $subject): void
    {
        $userId = $subject->userId();
        $email = $subject->email();

        $directors = GameMasterModel::query()->select('id')->where(static function (Builder $own) use ($userId, $email): void {
            $own->whereRaw('1 = 0');

            if ($userId !== null) {
                $own->orWhere('user_id', $userId);
            }

            if ($email !== null) {
                $own->orWhereRaw('LOWER(TRIM(email)) = ?', [$email]);
            }
        });

        $this->hold(
            CampaignModel::query()->where(function (Builder $campaign) use ($directors, $userId, $email): void {
                $campaign->whereIn('id', $this->campaignsDirectedBy($directors));

                if ($userId !== null) {
                    $campaign
                        ->orWhere('created_by', $userId)
                        ->orWhereIn('id', CampaignJoinRequestModel::query()->select('campaign_id')->where('user_id', $userId))
                        ->orWhereIn('id', CampaignInvitationModel::query()->select('campaign_id')->where('invited_by_user_id', $userId));
                }

                if ($email !== null) {
                    $campaign->orWhereIn('id', CampaignInvitationModel::query()->select('campaign_id')->whereRaw('LOWER(TRIM(email)) = ?', [$email]));
                }
            }),
            GameTableModel::query()->where(function (Builder $table) use ($directors, $userId, $email): void {
                $this->directedBy($table, $directors);

                if ($userId !== null) {
                    $table
                        ->orWhere('created_by', $userId)
                        ->orWhereIn('id', ParticipantModel::query()->select('game_table_id')->where('user_id', $userId))
                        // The history outlives a registration that was deleted
                        ->orWhereIn('id', ParticipantStatusLogModel::query()->select('game_table_id')->where('participant_user_id', $userId));
                }

                if ($email !== null) {
                    $table
                        ->orWhereRaw('LOWER(TRIM(notification_email)) = ?', [$email])
                        ->orWhereIn('id', ParticipantModel::query()->select('game_table_id')->whereNull('user_id')->whereRaw('LOWER(TRIM(email)) = ?', [$email]));
                }
            }),
        );
    }

    /**
     * What these directors' records are written on, for an erasure of them alone.
     *
     * @param  list<string>  $directorIds
     */
    public function holdDirectedBy(array $directorIds): void
    {
        $directors = GameMasterModel::query()->select('id')->whereKey($directorIds);

        $this->hold(
            CampaignModel::query()->whereIn('id', $this->campaignsDirectedBy($directors)),
            GameTableModel::query()->where(fn (Builder $table) => $this->directedBy($table, $directors)),
        );
    }

    /**
     * @param  Builder<CampaignModel>  $campaigns
     * @param  Builder<GameTableModel>  $tables
     */
    private function hold(Builder $campaigns, Builder $tables): void
    {
        $campaigns->orderBy('id')->lock('for no key update')->pluck('id');
        $tables->orderBy('id')->lock('for no key update')->pluck('id');
    }

    /**
     * Any record written on the table, excluded ones too, and the sessions of the campaigns they direct.
     *
     * @param  Builder<GameTableModel>  $table
     * @param  Builder<GameMasterModel>  $directors
     */
    private function directedBy(Builder $table, Builder $directors): void
    {
        $table
            ->whereIn('id', DB::table('gametables_table_gm')->select('game_table_id')->whereIn('game_master_id', $directors))
            ->orWhereIn('campaign_id', $this->campaignsDirectedBy($directors));
    }

    /**
     * @param  Builder<GameMasterModel>  $directors
     */
    private function campaignsDirectedBy(Builder $directors): QueryBuilder
    {
        return DB::table('gametables_campaign_gm')->select('campaign_id')->whereIn('game_master_id', $directors);
    }
}
