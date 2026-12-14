<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Controllers;

use App\Application\Messaging\DTOs\ConversationHandleDTO;
use App\Application\Messaging\Services\ConversationServiceInterface;
use App\Application\Messaging\Services\ConversationViewInterface;
use App\Domain\Messaging\ValueObjects\ConversationId;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;

/**
 * Takes either side of a pending request to its conversation in the private messages
 * (game-tables#360), opening it the first time. Whoever does not take part, a request no longer
 * pending without a conversation, or an unknown id all get the same 404.
 */
final class JoinRequestConversationController extends Controller
{
    public function __construct(
        private readonly ConversationViewInterface $view,
        private readonly ConversationServiceInterface $conversations,
    ) {}

    public function open(Request $request, string $requestId): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel, 404);
        $requestId = strtolower($requestId);

        $handle = $this->view->forContext(JoinRequestConversationContext::TYPE, $requestId, $user);
        abort_if(! $handle instanceof ConversationHandleDTO, 404);

        if ($handle->conversationId !== null) {
            return redirect()->route('messages.show', $handle->conversationId);
        }

        // Only while its first message could be written: a decided request opens nothing new
        abort_unless($handle->canWrite, 404);

        // forContext() already said the viewer takes part; null when the core refuses it after all
        $conversationId = $this->conversations->open(JoinRequestConversationContext::TYPE, $requestId);
        abort_if(! $conversationId instanceof ConversationId, 404);

        return redirect()->route('messages.show', $conversationId->value);
    }
}
