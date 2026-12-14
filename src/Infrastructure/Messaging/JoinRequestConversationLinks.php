<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Messaging;

use App\Application\Messaging\DTOs\ConversationHandleDTO;
use App\Application\Messaging\Services\ConversationViewInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Application\DTOs\JoinConversationLinkDTO;

/**
 * The link to a pending request's conversation for one viewer (game-tables#360). The core decides
 * who takes part: anybody else, an impersonation or a failure gets no link. A conversation nobody
 * opened yet is offered only while the viewer could write its first message.
 */
final readonly class JoinRequestConversationLinks
{
    public function __construct(private ConversationViewInterface $conversations) {}

    public function for(string $requestId, ?UserModel $viewer): ?JoinConversationLinkDTO
    {
        if (! $viewer instanceof UserModel) {
            return null;
        }

        $requestId = strtolower($requestId);
        $handle = $this->conversations->forContext(JoinRequestConversationContext::TYPE, $requestId, $viewer);
        if (! $handle instanceof ConversationHandleDTO || ($handle->conversationId === null && ! $handle->canWrite)) {
            return null;
        }

        return new JoinConversationLinkDTO(
            url: $handle->conversationId === null ? null : route('messages.show', $handle->conversationId, false),
            startUrl: route('campaigns.join.conversation', $requestId, false),
            unread: $handle->unread,
        );
    }
}
