<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Entities;

use DateTimeImmutable;
use Modules\GameTables\Domain\Enums\CampaignFrequency;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\RosterAccess;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\Tone;
use Modules\GameTables\Domain\Exceptions\RosterActionRefusedException;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\GameSystemId;
use Modules\GameTables\Domain\ValueObjects\GenreKey;

final class Campaign
{
    /**
     * A campaign nobody closes counts as over this many years after the last thing that happened to
     * it, only for how long the data of an external director is kept. Its status never changes by itself.
     */
    public const int YEARS_WITHOUT_ACTIVITY_UNTIL_OVER = 1;

    /**
     * @param  list<GenreKey>|null  $genres
     * @param  array<SafetyTool>|null  $safetyTools
     * @param  array<string>|null  $contentWarningIds  null leaves the stored ones as they are
     * @param  array<string>|null  $customWarnings
     */
    public function __construct(
        public readonly CampaignId $id,
        public readonly GameSystemId $gameSystemId,
        public readonly string $createdBy,
        public string $title,
        public string $slug,
        public CampaignStatus $status,
        public ?string $description = null,
        public ?CampaignFrequency $frequency = null,
        public ?int $sessionCount = null,
        public int $currentSession = 0,
        public bool $acceptsNewPlayers = true,
        public ?int $maxPlayers = null,
        public ?string $imagePublicId = null,
        public bool $isPublished = false,
        public ?FrontendCreationStatus $frontendCreationStatus = null,
        public ?string $moderationNotes = null,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
        public RosterAccess $rosterAccess = RosterAccess::Anyone,
        // Null when the creator was never asked (campaigns created before they were stored)
        public ?string $language = null,
        public ?ExperienceLevel $experienceLevel = null,
        // What the web form asks for besides; null for campaigns created before they were stored
        public ?int $minPlayers = null,
        public ?TableFormat $tableFormat = null,
        public ?string $location = null,
        public ?string $onlineUrl = null,
        public ?string $scheduleNotes = null,
        public ?array $genres = null,
        public ?Tone $tone = null,
        public ?CharacterCreation $characterCreation = null,
        public ?array $safetyTools = null,
        public ?array $contentWarningIds = null,
        public ?array $customWarnings = null,
    ) {}

    public function updateInfo(
        string $title,
        ?string $description = null,
        ?CampaignFrequency $frequency = null,
        ?int $sessionCount = null,
    ): void {
        $this->title = $title;
        $this->description = $description;
        $this->frequency = $frequency;
        $this->sessionCount = $sessionCount;
    }

    public function changeStatus(CampaignStatus $status): void
    {
        $this->status = $status;
    }

    public function start(): void
    {
        $this->status = CampaignStatus::Active;
    }

    public function putOnHold(): void
    {
        $this->status = CampaignStatus::OnHold;
    }

    public function resume(): void
    {
        $this->status = CampaignStatus::Active;
    }

    public function complete(): void
    {
        $this->status = CampaignStatus::Completed;
    }

    public function cancel(): void
    {
        $this->status = CampaignStatus::Cancelled;
    }

    public function advanceSession(): void
    {
        $this->currentSession++;
    }

    public function openRecruitment(): void
    {
        $this->acceptsNewPlayers = true;
    }

    public function closeRecruitment(): void
    {
        $this->acceptsNewPlayers = false;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isRecruiting(): bool
    {
        return $this->status === CampaignStatus::Recruiting;
    }

    public function canAcceptNewPlayers(): bool
    {
        return $this->acceptsNewPlayers && $this->status->acceptsNewPlayers();
    }

    public function isFinished(): bool
    {
        return $this->status->isFinal();
    }

    public function isApprovedOrPublished(): bool
    {
        return $this->isPublished || $this->frontendCreationStatus === FrontendCreationStatus::Approved;
    }

    public function isAvailableForSessions(): bool
    {
        return $this->isApprovedOrPublished() && ! $this->isFinished();
    }

    public function hasRoomFor(int $rosterSize): bool
    {
        return $this->maxPlayers === null || $rosterSize < $this->maxPlayers;
    }

    public function isDirectedFromWebBy(string $userId): bool
    {
        return $this->createdBy === $userId && $this->frontendCreationStatus instanceof FrontendCreationStatus;
    }

    /**
     * @throws RosterActionRefusedException when the maximum is below the current roster
     */
    public function changeRosterSettings(bool $acceptsNewPlayers, RosterAccess $access, ?int $maxPlayers, int $rosterSize): void
    {
        if ($maxPlayers !== null && $maxPlayers < $rosterSize) {
            throw RosterActionRefusedException::because('max_below_roster', ['count' => $rosterSize]);
        }

        $this->acceptsNewPlayers = $acceptsNewPlayers;
        $this->rosterAccess = $access;
        $this->maxPlayers = $maxPlayers;
    }

    public function publish(): void
    {
        $this->isPublished = true;
    }

    public function unpublish(): void
    {
        $this->isPublished = false;
    }

    public function progressPercentage(): ?float
    {
        if ($this->sessionCount === null || $this->sessionCount === 0) {
            return null;
        }

        return ($this->currentSession / $this->sessionCount) * 100;
    }

    public function setFrontendCreationStatus(FrontendCreationStatus $status, ?string $notes = null): void
    {
        $this->frontendCreationStatus = $status;
        if ($notes !== null) {
            $this->moderationNotes = $notes;
        }
    }

    public function approveFrontendCreation(?string $notes = null): void
    {
        $this->frontendCreationStatus = FrontendCreationStatus::Approved;
        if ($notes !== null) {
            $this->moderationNotes = $notes;
        }
    }

    /**
     * Back to the author as an unpublished draft that keeps the reason until it is sent again.
     */
    public function rejectFrontendCreation(string $reason): void
    {
        if ($this->isPublished) {
            $this->unpublish();
        }

        $this->frontendCreationStatus = FrontendCreationStatus::Draft;
        $this->moderationNotes = $reason;
    }

    /**
     * Sent to review: the reason of an earlier rejection no longer applies.
     */
    public function submitForModeration(): void
    {
        $this->frontendCreationStatus = FrontendCreationStatus::PendingReview;
        $this->moderationNotes = null;
    }

    public function isCreatedFromFrontend(): bool
    {
        return $this->frontendCreationStatus instanceof FrontendCreationStatus;
    }

    public function isPendingModeration(): bool
    {
        return $this->frontendCreationStatus instanceof FrontendCreationStatus && $this->frontendCreationStatus->isPending();
    }

    /**
     * Whether its author may edit it, submit it for review or delete it from the web.
     */
    public function canBeChangedByAuthor(): bool
    {
        return FrontendCreationStatus::allowsAuthorChanges($this->frontendCreationStatus, $this->isPublished);
    }

    /**
     * Why the campaign was rejected, while it is back in the author's hands; null otherwise. Only a
     * rejection leaves notes on a draft (submitting clears them, approval notes go with Approved).
     */
    public function rejectionReason(): ?string
    {
        if (! $this->canBeChangedByAuthor() || $this->moderationNotes === null || trim($this->moderationNotes) === '') {
            return null;
        }

        return $this->moderationNotes;
    }
}
