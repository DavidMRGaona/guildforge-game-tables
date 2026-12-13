<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Messaging;

use App\Application\Messaging\Services\ConversationServiceInterface;
use Illuminate\Support\Facades\DB;

/**
 * What happens to the conversation about a request when the request changes (game-tables#360):
 * closed once it is decided or withdrawn, forgotten when it is deleted. The core does the work and
 * never throws; every call waits for the commit.
 */
final readonly class JoinRequestConversations
{
    public function __construct(
        private ConversationServiceInterface $conversations,
    ) {}

    /** The request was accepted, rejected or withdrawn: nobody writes any more, both keep reading. */
    public function close(string $requestId, string $reason): void
    {
        DB::afterCommit(fn () => $this->conversations->close(JoinRequestConversationContext::TYPE, strtolower($requestId), $reason));
    }

    /**
     * The requests are gone (their campaign was deleted): so are their conversations.
     *
     * @param  list<string>  $requestIds
     */
    public function forget(array $requestIds): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::afterCommit(function () use ($requestIds): void {
            foreach ($requestIds as $requestId) {
                $this->conversations->forget(JoinRequestConversationContext::TYPE, strtolower($requestId));
            }
        });
    }

    /** The module is uninstalled with its data: every conversation about its requests goes. */
    public function forgetAll(): void
    {
        $this->conversations->forgetType(JoinRequestConversationContext::TYPE);
    }
}
