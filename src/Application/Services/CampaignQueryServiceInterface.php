<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

use Modules\GameTables\Application\DTOs\CampaignResponseDTO;

interface CampaignQueryServiceInterface
{
    /**
     * Get published campaigns paginated.
     *
     * @param  array<string>|null  $gameSystemIds
     * @return array<CampaignResponseDTO>
     */
    public function getPublishedCampaignsPaginated(
        int $page,
        int $perPage,
        ?array $gameSystemIds = null,
        ?string $status = null,
        ?string $genre = null,
    ): array;

    /**
     * Get total count of published campaigns.
     *
     * @param  array<string>|null  $gameSystemIds
     */
    public function getPublishedCampaignsTotal(
        ?array $gameSystemIds = null,
        ?string $status = null,
        ?string $genre = null,
    ): int;

    /**
     * The genre keys the campaigns of the public list have, each once; its filters do not count.
     *
     * @return list<string>
     */
    public function getGenreKeysInList(): array;

    /**
     * Find a published campaign by ID.
     */
    public function findPublished(string $id): ?CampaignResponseDTO;

    /**
     * Find a published campaign by slug.
     */
    public function findPublishedBySlug(string $slug): ?CampaignResponseDTO;

    /**
     * Get game systems with campaigns in the public listing.
     *
     * @return array<array{id: string, name: string, slug: string, count: int}>
     */
    public function getGameSystemsWithCampaigns(): array;
}
