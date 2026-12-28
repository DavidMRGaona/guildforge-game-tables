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
 * Each row is taken once, with the lock it needs until the end. Asking later for a stronger one waits
 * for whoever points at the row, and they may be waiting for this one to save it.
 *
 * - FOR NO KEY UPDATE for what stays: every other change to the row waits, but not somebody who only
 *   points at it. Moving a session into a campaign writes the table and then checks the campaign:
 *   with FOR UPDATE that would be the opposite order.
 * - FOR UPDATE for the proposals that are deleted, since deleting needs it. The campaigns among them
 *   come after the tables, in the order of whoever moves a table into one.
 *
 * Held until the caller's transaction ends, and harmless when already held.
 */
final readonly class ActivityLocks
{
    /** The strength for what stays, for whoever takes the same rows elsewhere */
    public const string TO_WRITE = 'for no key update';

    public function __construct(private UnapprovedProposals $proposals) {}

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
            $userId === null ? null : $this->proposals->campaignsToDelete($userId),
            $userId === null ? null : $this->proposals->tablesToDelete($userId),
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
     * @param  Builder<CampaignModel>|null  $campaignsToDelete
     * @param  Builder<GameTableModel>|null  $tablesToDelete
     */
    private function hold(Builder $campaigns, Builder $tables, ?Builder $campaignsToDelete = null, ?Builder $tablesToDelete = null): void
    {
        // Read once: both steps have to agree on which ones go
        $goingCampaigns = $this->idsOf($campaignsToDelete);
        $goingTables = $this->idsOf($tablesToDelete);

        $campaigns->whereKeyNot($goingCampaigns)->orderBy('id')->lock(self::TO_WRITE)->pluck('id');

        // One pass by id, each row with its own lock
        $after = null;
        foreach ($goingTables as $id) {
            $this->between($tables, $after, $id)->orderBy('id')->lock(self::TO_WRITE)->pluck('id');
            GameTableModel::query()->whereKey($id)->lockForUpdate()->pluck('id');
            $after = $id;
        }
        $this->between($tables, $after, null)->orderBy('id')->lock(self::TO_WRITE)->pluck('id');

        if ($goingCampaigns !== []) {
            CampaignModel::query()->whereKey($goingCampaigns)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /**
     * @param  Builder<CampaignModel>|Builder<GameTableModel>|null  $query
     * @return list<string>
     */
    private function idsOf(?Builder $query): array
    {
        /** @var list<string> $ids */
        $ids = $query?->orderBy('id')->pluck('id')->all() ?? [];

        return $ids;
    }

    /**
     * @param  Builder<GameTableModel>  $tables
     * @return Builder<GameTableModel>
     */
    private function between(Builder $tables, ?string $after, ?string $before): Builder
    {
        return (clone $tables)
            ->when($after !== null, static fn (Builder $rest): Builder => $rest->where('id', '>', $after))
            ->when($before !== null, static fn (Builder $rest): Builder => $rest->where('id', '<', $before));
    }

    /**
     * Any record written on the table, whatever its row says: excluded ones too, and whoever a played
     * session keeps once its campaign changed hands or is gone. And the sessions of the campaigns they direct.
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
