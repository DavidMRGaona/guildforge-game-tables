<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Application\Services\AccountPresenceInterface;
use Modules\GameTables\Application\Services\RegistrationLockInterface;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Domain\Entities\CampaignJoinRequest;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Events\CampaignRosterMemberLeft;
use Modules\GameTables\Domain\Exceptions\SeatsNotReleasedException;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversations;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Throwable;

/**
 * What an account that is deactivated or anonymized leaves (game-tables#418): the campaigns that are not
 * over, its requests to join one and its seats and places in the waiting list of whatever has not
 * started. A freed seat goes to the next person waiting as in any other cancellation. The person is told
 * nothing, and whoever recovers the account signs up again.
 *
 * Whatever they direct stays as it is (GoneDirectors tells the staff).
 *
 * Each campaign and each seat is released on its own, with what has to be told about it in the same
 * transaction: one that fails holds up no other, and running it again finds only what is left.
 */
final readonly class GoneAccountSeats
{
    public function __construct(
        private AccountPresenceInterface $accounts,
        private RegistrationLockInterface $lock,
        private RegistrationServiceInterface $registrations,
        private CampaignRepositoryInterface $campaigns,
        private CampaignRosterRepositoryInterface $roster,
        private CampaignJoinRequestRepositoryInterface $requests,
        private JoinRequestConversations $conversations,
        private TimezoneServiceInterface $timezone,
    ) {}

    /**
     * @throws SeatsNotReleasedException when something is left to try again
     */
    public function release(string $userId): void
    {
        $failed = 0;

        // The campaigns first: publishing a session meanwhile no longer finds them in the roster
        foreach ($this->campaignsOf($userId) as $campaignId) {
            $failed += $this->attempt($userId, ['campaign_id' => $campaignId], fn () => $this->leaveCampaign($campaignId, $userId));
        }

        foreach ($this->seatsOf($userId) as $participantId) {
            $failed += $this->attempt($userId, ['participant_id' => $participantId], fn (): bool => $this->registrations->releaseSeat($participantId));
        }

        if ($failed > 0) {
            throw SeatsNotReleasedException::of($userId, $failed);
        }
    }

    /**
     * @param  array<string, string>  $what
     * @param  Closure(): mixed  $release
     * @return int 1 when it failed
     */
    private function attempt(string $userId, array $what, Closure $release): int
    {
        try {
            // Asked again for each one: the account may have been recovered meanwhile
            $this->accounts->holding([$userId], static fn (array $here): mixed => $here === [] ? $release() : null);

            return 0;
        } catch (Throwable $exception) {
            // By its class only: the message of a query carries the names and addresses it was writing
            Log::warning('A place of an account that is gone could not be released', ['user_id' => $userId, ...$what, 'exception' => $exception::class]);

            return 1;
        }
    }

    private function leaveCampaign(string $campaignId, string $userId): void
    {
        $this->lock->forCampaign($campaignId, function () use ($campaignId, $userId): void {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));
            $request = $this->requests->findPending($campaign->id, $userId);

            if ($request instanceof CampaignJoinRequest) {
                $request->withdraw(CarbonImmutable::now());
                $this->requests->save($request);
                $this->conversations->close($request->id->value, JoinRequestConversationContext::CLOSED_WITHDRAWN);
            }

            // The roster of a campaign that is over says who played it
            if (! $campaign->isFinished() && $this->roster->remove($campaign->id, $userId)) {
                CampaignRosterMemberLeft::dispatch($campaignId, $userId);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function campaignsOf(string $userId): array
    {
        $asked = CampaignJoinRequestModel::query()->where('user_id', $userId)->where('status', 'pending')->pluck('campaign_id');

        return array_values(DB::table('gametables_campaign_players')
            ->where('user_id', $userId)
            ->pluck('campaign_id')
            ->merge($asked)
            ->map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '')
            ->unique()
            ->sort()
            ->all());
    }

    /**
     * The active registrations in what has not started: the account's own, and a guest's made with its
     * verified address, which proves they are the same person (as when an account takes one over).
     *
     * @return list<string>
     */
    private function seatsOf(string $userId): array
    {
        $account = UserModel::query()->withTrashed()->whereNull('anonymized_at')->whereNotNull('email_verified_at')->find($userId, ['id', 'email']);
        $address = $account instanceof UserModel ? mb_strtolower(trim($account->email)) : null;

        /** @var list<string> $ids */
        $ids = ParticipantModel::query()
            ->whereIn('status', [ParticipantStatus::Pending->value, ParticipantStatus::Confirmed->value, ParticipantStatus::WaitingList->value])
            ->where(static fn (Builder $theirs): Builder => $theirs
                ->where('user_id', $userId)
                ->when($address !== null, static fn (Builder $query): Builder => $query->orWhere(static fn (Builder $guest): Builder => $guest
                    ->whereNull('user_id')
                    ->whereRaw('lower(trim(email)) = ?', [$address]))))
            ->whereIn('game_table_id', GameTableModel::query()->select('id')->where('starts_at', '>', $this->timezone->toStorage(CarbonImmutable::now())))
            ->orderBy('game_table_id')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return $ids;
    }
}
