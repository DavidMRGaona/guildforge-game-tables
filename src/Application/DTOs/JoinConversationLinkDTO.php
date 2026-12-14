<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\DTOs;

/**
 * Where a pending request's conversation lives (game-tables#360): the private messages page once
 * somebody wrote, else the module's route that opens it there. Never the conversation itself.
 */
final readonly class JoinConversationLinkDTO
{
    public function __construct(
        // `/mensajes/<id>` once the conversation exists
        public ?string $url,
        // POST: opens it (or finds it) and goes there
        public string $startUrl,
        public int $unread,
    ) {}

    /**
     * @return array{url: string|null, start_url: string, unread: int}
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'start_url' => $this->startUrl,
            'unread' => $this->unread,
        ];
    }
}
