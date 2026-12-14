<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Messaging;

use App\Application\Messaging\Contracts\ConversationPartyInterface;
use Modules\GameTables\Application\DTOs\MailRecipientDTO;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;

/**
 * The direction of a campaign taking part in a conversation as one (game-tables#360): whoever
 * directs it now (the web creator and the game masters with an account) reads and writes, signing
 * «La dirección de la campaña»; the other side never learns which account wrote.
 */
final readonly class CampaignDirectionParty implements ConversationPartyInterface
{
    public const string TYPE = 'game-tables.campaign-direction';

    public function __construct(
        private CampaignDirectionInterface $direction,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function members(string $partyId): array
    {
        return array_values(array_unique(array_map(strtolower(...), $this->direction->directorUserIds($partyId))));
    }

    public function partiesOf(string $userId): array
    {
        return array_values(array_unique(array_map(strtolower(...), $this->direction->campaignIdsDirectedBy($userId))));
    }

    public function label(string $partyId): string
    {
        return (string) __('game-tables::messages.join_conversation.direction');
    }

    public function noticeRecipients(string $partyId): array
    {
        // By mail, the directors who take the direction's mail today (the web creator always)
        $members = $this->members($partyId);

        return array_values(array_filter(array_unique(array_map(
            static fn (MailRecipientDTO $recipient): string => strtolower((string) $recipient->userId),
            $this->direction->recipients($partyId),
        )), static fn (string $id): bool => $id !== '' && in_array($id, $members, true)));
    }
}
