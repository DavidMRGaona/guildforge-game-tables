<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Messaging;

use App\Application\Messaging\Contracts\ConversationContextInterface;
use App\Application\Messaging\DTOs\ConversationContextDTO;
use App\Domain\Messaging\MessagingRules;
use App\Domain\Messaging\ValueObjects\ParticipantRef;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Entities\CampaignJoinRequest;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\JoinRequestId;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Services\AccountPublicName;
use Throwable;

/**
 * A request to join a campaign as the subject of a private conversation of the core (game-tables#360):
 * the person who asked and the campaign's direction talk while it is pending, without deciding.
 * The core keeps every message; this only says who takes part, whether people may still write and
 * how each side sees the thing.
 */
final readonly class JoinRequestConversationContext implements ConversationContextInterface
{
    public const string TYPE = 'game-tables.join-request';

    // As long as the core lets any message be (game-tables#363)
    public const int MAX_BODY_LENGTH = MessagingRules::MAX_BODY_LENGTH;

    public const string CLOSED_ACCEPTED = 'accepted';

    public const string CLOSED_REJECTED = 'rejected';

    public const string CLOSED_WITHDRAWN = 'withdrawn';

    public function __construct(
        private CampaignJoinRequestRepositoryInterface $requests,
        private CampaignRepositoryInterface $campaigns,
        private CampaignDirectionParty $direction,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('game-tables::messages.join_conversation.label');
    }

    public function participants(string $contextId): array
    {
        $request = $this->request($contextId);
        if (! $request instanceof CampaignJoinRequest) {
            return [];
        }

        return [
            ParticipantRef::account(strtolower($request->userId)),
            ParticipantRef::party(CampaignDirectionParty::TYPE, strtolower($request->campaignId->value)),
        ];
    }

    public function isOpen(string $contextId): bool
    {
        $request = $this->request($contextId);
        if ($request?->isPending() !== true) {
            return false;
        }

        // A finished campaign takes no player, so nothing is left to talk about its requests
        $campaign = $this->campaigns->find($request->campaignId);

        return $campaign instanceof Campaign && ! $campaign->isFinished();
    }

    public function describe(string $contextId, string $viewerId): ?ConversationContextDTO
    {
        $request = $this->request($contextId);
        $campaign = $request instanceof CampaignJoinRequest ? $this->campaigns->find($request->campaignId) : null;
        if (! $request instanceof CampaignJoinRequest || ! $campaign instanceof Campaign) {
            return null;
        }

        $viewerId = strtolower($viewerId);
        if ($viewerId === strtolower($request->userId)) {
            return new ConversationContextDTO(
                (string) __('game-tables::messages.join_conversation.title_requester', ['title' => $campaign->title]),
                route('campaigns.show', $campaign->slug, false),
            );
        }

        if (in_array($viewerId, $this->direction->members($campaign->id->value), true)) {
            $name = AccountPublicName::forIds([$request->userId])[$request->userId] ?? '';

            return new ConversationContextDTO(
                (string) __('game-tables::messages.join_conversation.title_direction', [
                    'name' => $name !== '' ? $name : __('game-tables::messages.join_conversation.someone'),
                    'title' => $campaign->title,
                ]),
                route('campaigns.roster', $campaign->id->value, false),
            );
        }

        return null;
    }

    public function mailCategory(ParticipantRef $recipient): string
    {
        // The person hears of the direction where acceptance and rejection already reach them
        return $recipient->isAccount() ? GameTablesMailCategories::SIGN_UPS : GameTablesMailCategories::DIRECTION;
    }

    public function maxBodyLength(): int
    {
        return self::MAX_BODY_LENGTH;
    }

    // No cap per request: both sides write while it is pending (game-tables#363)
    public function maxMessages(): ?int
    {
        return null;
    }

    public function closedReasonLabel(string $reason): ?string
    {
        return in_array($reason, [self::CLOSED_ACCEPTED, self::CLOSED_REJECTED, self::CLOSED_WITHDRAWN], true)
            ? (string) __('game-tables::messages.join_conversation.closed.'.$reason)
            : null;
    }

    private function request(string $contextId): ?CampaignJoinRequest
    {
        try {
            return $this->requests->find(new JoinRequestId(strtolower($contextId)));
        } catch (Throwable) {
            // Not an id of ours: nothing takes part in it
            return null;
        }
    }
}
