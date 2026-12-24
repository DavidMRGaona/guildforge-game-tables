<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * The tables still to start and the campaigns not over that an account directs, alone or with others
 * (game-tables#418). Nobody loses that role with their account: the staff decides who takes over.
 *
 * The sessions of a campaign inherit its directors, so the campaign speaks for them. A proposal nobody
 * has sent yet is no business of the staff.
 */
final readonly class GoneDirectors
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    /**
     * @return list<GameTableModel>
     */
    public function tablesOf(string $userId): array
    {
        return array_values($this->tables($this->is($userId))->orderedByStart()->get()->all());
    }

    /**
     * @return list<CampaignModel>
     */
    public function campaignsOf(string $userId): array
    {
        return array_values($this->campaigns($this->is($userId))->orderBy('title')->orderBy('id')->get()->all());
    }

    /**
     * Whether the table still counts on somebody who is gone, asked when the notice is delivered.
     */
    public function leftTable(string $tableId): bool
    {
        return $this->tables($this->gone())->whereKey($tableId)->exists();
    }

    public function leftCampaign(string $campaignId): bool
    {
        return $this->campaigns($this->gone())->whereKey($campaignId)->exists();
    }

    /**
     * @param  Closure(Builder<UserModel>): Builder<UserModel>  $who
     * @return Builder<GameTableModel>
     */
    private function tables(Closure $who): Builder
    {
        return GameTableModel::query()
            ->where('starts_at', '>', $this->timezone->toStorage(CarbonImmutable::now()))
            ->whereIn('status', [TableStatus::Draft->value, TableStatus::Scheduled->value, TableStatus::Full->value])
            ->where($this->sent(...))
            ->whereHas('localGameMasters', $this->linkedTo($who));
    }

    /**
     * @param  Closure(Builder<UserModel>): Builder<UserModel>  $who
     * @return Builder<CampaignModel>
     */
    private function campaigns(Closure $who): Builder
    {
        return CampaignModel::query()
            ->whereNotIn('status', [CampaignStatus::Completed->value, CampaignStatus::Cancelled->value])
            ->where($this->sent(...))
            ->where(fn (Builder $directed): Builder => $directed
                ->whereHas('gameMasters', $this->linkedTo($who))
                // Whoever created it on the website directs it too (CampaignDirection)
                ->orWhere(static fn (Builder $web): Builder => $web
                    ->whereNotNull('frontend_creation_status')
                    ->whereIn('created_by', $who(UserModel::query()->withTrashed()->select('users.id')))));
    }

    /**
     * @param  Builder<covariant GameTableModel|CampaignModel>  $query
     */
    private function sent(Builder $query): void
    {
        $query->whereNull('frontend_creation_status')
            ->orWhereNotIn('frontend_creation_status', [FrontendCreationStatus::Draft->value, FrontendCreationStatus::Rejected->value]);
    }

    /**
     * @param  Closure(Builder<UserModel>): Builder<UserModel>  $who
     * @return Closure(Builder<GameMasterModel>): Builder<GameMasterModel>
     */
    private function linkedTo(Closure $who): Closure
    {
        return static fn (Builder $director): Builder => $director->whereIn('gametables_game_masters.user_id', $who(UserModel::query()->withTrashed()->select('users.id')));
    }

    /**
     * @return Closure(Builder<UserModel>): Builder<UserModel>
     */
    private function is(string $userId): Closure
    {
        return static fn (Builder $user): Builder => $user->where('users.id', $userId);
    }

    /**
     * @return Closure(Builder<UserModel>): Builder<UserModel>
     */
    private function gone(): Closure
    {
        return static fn (Builder $user): Builder => $user->where(static fn (Builder $gone): Builder => $gone
            ->whereNotNull('users.deleted_at')
            ->orWhereNotNull('users.anonymized_at'));
    }
}
