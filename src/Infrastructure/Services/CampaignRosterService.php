<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\EnrolledSessionDTO;
use Modules\GameTables\Application\Services\AccountPresenceInterface;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Application\Services\CampaignRosterServiceInterface;
use Modules\GameTables\Application\Services\CampaignRosterSessionSyncInterface;
use Modules\GameTables\Application\Services\RegistrationLockInterface;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Entities\CampaignJoinRequest;
use Modules\GameTables\Domain\Enums\JoinRequestStatus;
use Modules\GameTables\Domain\Enums\RosterAccess;
use Modules\GameTables\Domain\Events\CampaignJoinRequestAccepted;
use Modules\GameTables\Domain\Events\CampaignJoinRequested;
use Modules\GameTables\Domain\Events\CampaignJoinRequestRejected;
use Modules\GameTables\Domain\Events\CampaignRosterMemberAdded;
use Modules\GameTables\Domain\Events\CampaignRosterMemberLeft;
use Modules\GameTables\Domain\Events\CampaignRosterMemberRemoved;
use Modules\GameTables\Domain\Exceptions\RosterActionRefusedException;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\JoinRequestId;
use Modules\GameTables\Infrastructure\Errors\WithheldFailures;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversations;
use Throwable;

final readonly class CampaignRosterService implements CampaignRosterServiceInterface
{
    public function __construct(
        private CampaignRepositoryInterface $campaigns,
        private CampaignRosterRepositoryInterface $roster,
        private CampaignRosterGuard $guard,
        private CampaignJoinRequestRepositoryInterface $requests,
        private CampaignDirectionInterface $direction,
        private RegistrationLockInterface $lock,
        private CampaignRosterSessionSyncInterface $sessions,
        private JoinRequestConversations $conversations,
        private AccountPresenceInterface $presence,
        private GameTablesUsage $usage = new GameTablesUsage,
    ) {}

    public function requestToJoin(string $campaignId, string $userId, ?string $message): void
    {
        $message = $message !== null && trim($message) !== '' ? trim($message) : null;

        $request = $this->forCampaignWith($userId, $campaignId, function () use ($campaignId, $userId, $message): CampaignJoinRequest {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));

            $this->guard->ensureCanChange($campaign);

            if ($this->direction->isDirector($campaignId, $userId)) {
                throw RosterActionRefusedException::because('is_director');
            }

            if ($this->roster->contains($campaign->id, $userId)) {
                throw RosterActionRefusedException::because('already_member');
            }

            if ($this->requests->findPending($campaign->id, $userId) instanceof CampaignJoinRequest) {
                throw RosterActionRefusedException::because('request_pending');
            }

            // The campaign's rule, the room, then the person's (as the join box reads them)
            $this->guard->ensureAdmitsNewcomer($campaign, null);
            $this->guard->ensureRoomIn($campaign);
            $this->guard->ensureAdmitsNewcomer($campaign, $userId);

            $request = new CampaignJoinRequest(
                id: JoinRequestId::generate(),
                campaignId: $campaign->id,
                userId: $userId,
                status: JoinRequestStatus::Pending,
                message: $message,
            );
            $this->requests->save($request);

            return $request;
        });

        CampaignJoinRequested::dispatch($request->id->value, $campaignId, $userId);
        $this->usage->requestSent($message);
    }

    public function withdrawRequest(string $campaignId, string $userId): void
    {
        $request = $this->lock->forCampaign($campaignId, function () use ($campaignId, $userId): CampaignJoinRequest {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));
            $request = $this->requests->findPending($campaign->id, $userId)
                ?? throw RosterActionRefusedException::because('not_pending');

            $request->withdraw(CarbonImmutable::now());
            $this->requests->save($request);

            return $request;
        });

        $this->conversations->close($request->id->value, JoinRequestConversationContext::CLOSED_WITHDRAWN);
        $this->usage->requestWithdrawn();
    }

    public function acceptRequest(string $requestId, string $actorUserId): void
    {
        $asked = $this->requestToAnswer($requestId);
        $campaignId = $asked->campaignId->value;

        $request = $this->forCampaignWith($asked->userId, $campaignId, function () use ($requestId, $campaignId, $actorUserId): CampaignJoinRequest {
            $request = $this->pendingRequest($requestId);
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));

            $this->guard->ensureCanChange($campaign);

            if ($this->direction->isDirector($campaignId, $request->userId)) {
                throw RosterActionRefusedException::because('is_director');
            }

            if ($this->roster->contains($campaign->id, $request->userId)) {
                throw RosterActionRefusedException::because('already_member');
            }

            // The rules of asking still hold when the request is accepted: the campaign may have
            // stopped taking new players, or the person stopped being a socio, since it was sent
            $this->guard->ensureAdmitsNewcomer($campaign, null, CampaignRosterGuard::ACCEPTER);
            $this->guard->ensureRoomIn($campaign);
            $this->guard->ensureAdmitsNewcomer($campaign, $request->userId, CampaignRosterGuard::ACCEPTER);

            $now = CarbonImmutable::now();
            $this->roster->add($campaign->id, $request->userId, $now);
            $request->accept($actorUserId, $now);
            $this->requests->save($request);

            return $request;
        });

        $this->conversations->close($request->id->value, JoinRequestConversationContext::CLOSED_ACCEPTED);
        CampaignJoinRequestAccepted::dispatch($request->id->value, $campaignId, $request->userId, $this->enrolInSessions($campaignId, $request->userId));
        $this->usage->requestAnswered(accepted: true);
    }

    public function rejectRequest(string $requestId, string $actorUserId, ?string $reason): void
    {
        $campaignId = $this->requestToAnswer($requestId)->campaignId->value;
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        $request = $this->lock->forCampaign($campaignId, function () use ($requestId, $actorUserId, $reason): CampaignJoinRequest {
            $request = $this->pendingRequest($requestId);

            $request->reject($actorUserId, $reason, CarbonImmutable::now());
            $this->requests->save($request);

            return $request;
        });

        $this->conversations->close($request->id->value, JoinRequestConversationContext::CLOSED_REJECTED);
        CampaignJoinRequestRejected::dispatch($request->id->value, $campaignId, $request->userId, $request->decisionReason);
        $this->usage->requestAnswered(accepted: false);
    }

    public function addUser(string $campaignId, string $userId, string $actorUserId): void
    {
        $this->add($campaignId, $userId, $actorUserId, asInvitee: false);
    }

    public function addInvitee(string $campaignId, string $userId, string $inviterUserId): void
    {
        $this->add($campaignId, $userId, $inviterUserId, asInvitee: true);
    }

    /**
     * The direction adds whoever it wants; an invitee meets the rules of a request, checked under
     * the same lock as the room.
     */
    private function add(string $campaignId, string $userId, string $actorUserId, bool $asInvitee): void
    {
        $accepted = $this->forCampaignWith($userId, $campaignId, function () use ($campaignId, $userId, $actorUserId, $asInvitee): ?string {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));

            $this->guard->ensureCanChange($campaign);

            if ($this->direction->isDirector($campaignId, $userId)) {
                throw RosterActionRefusedException::because('is_director');
            }

            if ($this->roster->contains($campaign->id, $userId)) {
                throw RosterActionRefusedException::because('account_already_member');
            }

            if ($asInvitee) {
                $this->guard->ensureAdmitsNewcomer($campaign, null, CampaignRosterGuard::INVITEE);
            }

            $this->guard->ensureRoomIn($campaign);

            if ($asInvitee) {
                $this->guard->ensureAdmitsNewcomer($campaign, $userId, CampaignRosterGuard::INVITEE);
            }

            $now = CarbonImmutable::now();
            $this->roster->add($campaign->id, $userId, $now);

            $pending = $this->requests->findPending($campaign->id, $userId);
            if ($pending instanceof CampaignJoinRequest) {
                $pending->accept($actorUserId, $now);
                $this->requests->save($pending);

                return $pending->id->value;
            }

            return null;
        });

        // Added directly while asking: the request was answered, and its conversation with it
        if ($accepted !== null) {
            $this->conversations->close($accepted, JoinRequestConversationContext::CLOSED_ACCEPTED);
        }

        CampaignRosterMemberAdded::dispatch($campaignId, $userId, $this->enrolInSessions($campaignId, $userId));
    }

    public function removeMember(string $campaignId, string $userId, string $actorUserId): void
    {
        $this->removeFromRoster($campaignId, $userId);

        CampaignRosterMemberRemoved::dispatch($campaignId, $userId);
    }

    public function leave(string $campaignId, string $userId): void
    {
        $this->removeFromRoster($campaignId, $userId);

        CampaignRosterMemberLeft::dispatch($campaignId, $userId);
        $this->usage->campaignLeft();
    }

    public function updateSettings(string $campaignId, bool $acceptsNewPlayers, RosterAccess $access, ?int $maxPlayers): void
    {
        $this->lock->forCampaign($campaignId, function () use ($campaignId, $acceptsNewPlayers, $access, $maxPlayers): void {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));

            $this->guard->ensureCanChange($campaign);

            // Counted under the lock, so a join meanwhile never leaves the roster above the maximum
            $campaign->changeRosterSettings($acceptsNewPlayers, $access, $maxPlayers, $this->roster->count($campaign->id));
            $this->campaigns->save($campaign);
        });
    }

    /**
     * Allowed whatever the campaign's state, finished included. The sessions are released once the
     * campaign lock is: the member is already out of the roster, so a failure there is reported
     * instead of failing an action that succeeded.
     */
    private function removeFromRoster(string $campaignId, string $userId): void
    {
        $this->lock->forCampaign($campaignId, function () use ($campaignId, $userId): void {
            $campaign = $this->campaigns->findOrFail(new CampaignId($campaignId));

            if (! $this->roster->contains($campaign->id, $userId)) {
                throw RosterActionRefusedException::because('not_member');
            }

            $this->roster->remove($campaign->id, $userId);
        });

        try {
            $this->sessions->onMemberLeft($campaignId, $userId);
        } catch (Throwable $e) {
            WithheldFailures::report($e, 'A member who left could not be taken out of the sessions of the campaign', ['campaign_id' => $campaignId, 'user_id' => $userId]);
        }
    }

    /**
     * Runs once the campaign lock is released: each session takes its own table lock. The member
     * is already in the roster, so a failure here is reported and the join still announced (with
     * no sessions) instead of failing an action that succeeded.
     *
     * @return list<array{game_table_id: string, waiting: bool}>
     */
    private function enrolInSessions(string $campaignId, string $userId): array
    {
        try {
            $sessions = $this->sessions->onMemberJoined($campaignId, $userId);
        } catch (Throwable $e) {
            WithheldFailures::report($e, 'A new member could not be enrolled in the sessions of the campaign', ['campaign_id' => $campaignId, 'user_id' => $userId]);

            return [];
        }

        return array_map(fn (EnrolledSessionDTO $session): array => $session->toArray(), $sessions);
    }

    /**
     * The campaign's lock with the account entering it held first, so it never leaves a dead roster row
     * or request behind: one that is gone gets the answer of an unknown email.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function forCampaignWith(string $userId, string $campaignId, Closure $callback): mixed
    {
        if (! Str::isUuid($userId)) {
            throw RosterActionRefusedException::because('account_not_found');
        }

        return $this->presence->holding([$userId], fn (array $here): mixed => $here === []
            ? throw RosterActionRefusedException::because('account_not_found')
            : $this->lock->forCampaign($campaignId, $callback));
    }

    /**
     * Read before taking the lock, to know which campaign and account to hold; read again under it.
     */
    private function requestToAnswer(string $requestId): CampaignJoinRequest
    {
        $request = Str::isUuid($requestId) ? $this->requests->find(new JoinRequestId($requestId)) : null;

        if (! $request instanceof CampaignJoinRequest) {
            throw RosterActionRefusedException::because('not_pending');
        }

        return $request;
    }

    private function pendingRequest(string $requestId): CampaignJoinRequest
    {
        $request = $this->requests->find(new JoinRequestId($requestId));

        if (! $request instanceof CampaignJoinRequest || ! $request->isPending()) {
            throw RosterActionRefusedException::because('not_pending');
        }

        return $request;
    }
}
