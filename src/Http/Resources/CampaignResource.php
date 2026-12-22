<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Resources;

use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\GameTables\Application\DTOs\CampaignGameMasterResponseDTO;
use Modules\GameTables\Application\DTOs\CampaignResponseDTO;
use Modules\GameTables\Application\DTOs\GenreDTO;
use Modules\GameTables\Application\Services\GenreCatalogInterface;
use Modules\GameTables\Domain\Enums\Language;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableFormat;

/**
 * The link of the online session goes out only when the caller says the viewer may have it (its
 * directors and roster, on the campaign page); lists and other viewers never get it.
 *
 * @mixin CampaignResponseDTO
 */
final class CampaignResource extends JsonResource
{
    private bool $revealsOnlineUrl = false;

    /**
     * Only the campaign: `collection()` builds each item with `new static($item, $index)`, so a
     * second constructor parameter would take the list index (any index but 0 read as true).
     */
    public function __construct(CampaignResponseDTO $resource)
    {
        parent::__construct($resource);
    }

    /** The campaign page: the link goes out when the viewer may have it (its directors and roster) */
    public static function forViewer(CampaignResponseDTO $resource, bool $revealsOnlineUrl): self
    {
        $instance = new self($resource);
        $instance->revealsOnlineUrl = $revealsOnlineUrl;

        return $instance;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = app(TimezoneServiceInterface::class);

        $mainGm = array_filter($this->gameMasters, fn (CampaignGameMasterResponseDTO $gm) => $gm->isMain);
        $mainGameMaster = reset($mainGm) ?: null;
        $mainGameMasterName = $mainGameMaster->cardName ?? '';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'gameSystemId' => $this->gameSystemId,
            'gameSystemName' => $this->gameSystemName,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'statusColor' => $this->status->color(),
            'frequency' => $this->frequency?->value,
            'frequencyLabel' => $this->frequency?->label(),
            'maxPlayers' => $this->maxPlayers,
            'currentPlayers' => $this->currentPlayers,
            'spotsAvailable' => $this->maxPlayers !== null ? max(0, $this->maxPlayers - $this->currentPlayers) : null,
            'isPublished' => $this->isPublished,
            'isRecruiting' => $this->isRecruiting,
            'acceptsNewPlayers' => $this->acceptsNewPlayers,
            'sessionCount' => $this->sessionCount,
            'currentSession' => $this->currentSession,
            'totalSessions' => $this->totalSessions,
            'imagePublicId' => $this->imagePublicId,
            'gameMasters' => CampaignGameMasterResource::collection($this->gameMasters)->resolve(),
            'gameTables' => GameTableListResource::collection($this->gameTables)->resolve(),
            'hasActiveOrUpcomingTables' => $this->hasActiveOrUpcomingTables,
            'mainGameMasterName' => $mainGameMasterName,
            // Fields required by frontend but not yet implemented in backend model
            'expectedDurationMonths' => null,
            'startDate' => null,
            'endDate' => null,
            'recruitmentMessage' => null,
            'settings' => null,
            'themes' => [],
            'safetyTools' => array_map(static fn (SafetyTool $tool): string => $tool->label(), $this->safetyTools),
            'contentWarnings' => $this->contentWarnings,
            'customWarnings' => $this->customWarnings,
            'minimumAge' => null,
            'minPlayers' => $this->minPlayers,
            'tableFormat' => $this->tableFormat?->value,
            'tableFormatLabel' => $this->tableFormat?->label(),
            'tableFormatColor' => $this->tableFormat?->color(),
            'location' => $this->location,
            'onlineUrl' => $this->revealsOnlineUrl ? $this->onlineUrl : null,
            // Said only to whoever would get the link, of a campaign that needs one
            'onlineUrlMissing' => $this->revealsOnlineUrl && $this->tableFormat === TableFormat::Online && trim((string) $this->onlineUrl) === '',
            'scheduleNotes' => $this->scheduleNotes,
            // Each with its colour, in the catalog's order (GenreBadge.vue draws them)
            'genres' => array_map(
                static fn (GenreDTO $genre): array => $genre->toBadge(),
                app(GenreCatalogInterface::class)->resolve($this->genres),
            ),
            'tone' => $this->tone?->value,
            'toneLabel' => $this->tone?->label(),
            'characterCreation' => $this->characterCreation?->value,
            'characterCreationLabel' => $this->characterCreation?->label(),
            'language' => $this->language,
            'languageLabel' => Language::nativeNameOf($this->language),
            'experienceLevel' => $this->experienceLevel?->value,
            'experienceLevelLabel' => $this->experienceLevel?->label(),
            'createdAt' => $timezone->iso($this->createdAt),
            'updatedAt' => $timezone->iso($this->updatedAt),
        ];
    }
}
