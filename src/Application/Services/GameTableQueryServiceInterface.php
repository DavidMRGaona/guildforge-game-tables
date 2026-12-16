<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

use Modules\GameTables\Application\DTOs\GameTableListDTO;
use Modules\GameTables\Application\DTOs\GameTableResponseDTO;

interface GameTableQueryServiceInterface
{
    /**
     * Get published game tables paginated.
     *
     * @param  array<string>|null  $gameSystemIds
     * @return array<GameTableListDTO>
     */
    public function getPublishedTablesPaginated(
        int $page,
        int $perPage,
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): array;

    /**
     * Get total count of published game tables.
     *
     * @param  array<string>|null  $gameSystemIds
     */
    public function getPublishedTablesTotal(
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): int;

    /**
     * The genre keys the tables of the list have, each once: the future published tables, or
     * every one of the event or campaign browsed. The list's other filters do not count.
     *
     * @return list<string>
     */
    public function getGenreKeysInList(?string $eventId = null, ?string $campaignId = null): array;

    /**
     * The publicly listed tables starting between the bounds, for the calendars. The tables
     * calendar narrows them with the filters of the list (#314); the site calendar passes none.
     *
     * @param  array<int, string>|null  $gameSystemIds
     * @return array<GameTableListDTO>
     */
    public function getUpcomingTables(
        \DateTimeInterface $from,
        \DateTimeInterface $to,
        ?array $gameSystemIds = null,
        ?string $format = null,
        ?string $status = null,
        ?string $eventId = null,
        ?string $campaignId = null,
        ?string $genre = null,
    ): array;

    /**
     * Find a table the public calendar shows (published, neither a draft nor
     * cancelled) by ID, as the calendar lists it; null for anything else.
     */
    public function findPubliclyListed(string $id): ?GameTableListDTO;

    /**
     * Find a published game table by ID.
     */
    public function findPublished(string $id): ?GameTableResponseDTO;

    /**
     * Find a published game table by slug.
     */
    public function findPublishedBySlug(string $slug): ?GameTableResponseDTO;

    /**
     * Get game systems with active tables.
     *
     * @return array<array{id: string, name: string, slug: string, count: int}>
     */
    public function getGameSystemsWithTables(): array;

    /**
     * Get events that have active game tables.
     *
     * @return array<array{id: string, title: string, count: int}>
     */
    public function getEventsWithTables(): array;
}
