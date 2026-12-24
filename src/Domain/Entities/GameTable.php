<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Entities;

use DateTimeImmutable;
use DateTimeZone;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\RegistrationType;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Domain\Enums\Tone;
use Modules\GameTables\Domain\Exceptions\InvalidStatusTransitionException;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\GameSystemId;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Domain\ValueObjects\GenreKey;
use Modules\GameTables\Domain\ValueObjects\TimeSlot;

final class GameTable
{
    /**
     * @param  list<GenreKey>|null  $genres
     * @param  array<SafetyTool>|null  $safetyTools
     * @param  array<string>|null  $contentWarningIds
     * @param  array<string>|null  $customWarnings
     */
    public function __construct(
        public readonly GameTableId $id,
        public readonly GameSystemId $gameSystemId,
        public readonly string $createdBy,
        public string $title,
        public string $slug,
        public TimeSlot $timeSlot,
        public TableType $tableType,
        public TableFormat $tableFormat,
        public TableStatus $status,
        public int $minPlayers,
        public int $maxPlayers,
        public ?CampaignId $campaignId = null,
        public ?string $eventId = null,
        public int $maxSpectators = 0,
        public ?string $synopsis = null,
        public ?string $location = null,
        public ?string $onlineUrl = null,
        public ?int $minimumAge = null,
        public string $language = 'es',
        public ?array $genres = null,
        public ?Tone $tone = null,
        public ?ExperienceLevel $experienceLevel = null,
        public ?CharacterCreation $characterCreation = null,
        public ?array $safetyTools = null,
        public ?array $contentWarningIds = null,
        public ?array $customWarnings = null,
        public RegistrationType $registrationType = RegistrationType::Everyone,
        public int $membersEarlyAccessDays = 0,
        public ?DateTimeImmutable $registrationOpensAt = null,
        public ?DateTimeImmutable $registrationClosesAt = null,
        public bool $autoConfirm = true,
        public bool $acceptsRegistrationsInProgress = false,
        public bool $delegatesRegistrations = false,
        public bool $isPublished = false,
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $notes = null,
        public ?string $imagePublicId = null,
        public ?FrontendCreationStatus $frontendCreationStatus = null,
        public ?string $moderationNotes = null,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    /**
     * A draft becomes scheduled; a table created in the panel without publishing keeps its status.
     *
     * @throws InvalidStatusTransitionException once the table is in progress, completed or cancelled
     */
    public function publish(): void
    {
        if (! $this->status->allowsPublishing()) {
            throw InvalidStatusTransitionException::fromTo($this->status->value, TableStatus::Scheduled->value);
        }

        if ($this->status === TableStatus::Draft) {
            $this->status = TableStatus::Scheduled;
        }

        $this->isPublished = true;
        $this->publishedAt = new DateTimeImmutable;
    }

    /**
     * Back to draft, only before the table starts.
     *
     * @throws InvalidStatusTransitionException once the table is in progress, completed or cancelled
     */
    public function unpublish(): void
    {
        if (! $this->status->allowsUnpublishing()) {
            throw InvalidStatusTransitionException::fromTo($this->status->value, TableStatus::Draft->value);
        }

        $this->status = TableStatus::Draft;
        $this->isPublished = false;
        $this->publishedAt = null;
    }

    /**
     * @throws InvalidStatusTransitionException unless the table is scheduled
     */
    public function markAsFull(): void
    {
        $this->transitionTo(TableStatus::Full);
    }

    /**
     * @throws InvalidStatusTransitionException unless the table is scheduled or full
     */
    public function start(): void
    {
        $this->transitionTo(TableStatus::InProgress);
    }

    /**
     * @throws InvalidStatusTransitionException unless the table is in progress
     */
    public function complete(): void
    {
        $this->transitionTo(TableStatus::Completed);
    }

    /**
     * Every status change follows TableStatus::canTransitionTo(), whoever asks (the panel or the
     * automatic update): drafts never start, and cancelled or completed tables never move again.
     *
     * @throws InvalidStatusTransitionException
     */
    private function transitionTo(TableStatus $status): void
    {
        if (! $this->status->canTransitionTo($status)) {
            throw InvalidStatusTransitionException::fromTo($this->status->value, $status->value);
        }

        $this->status = $status;
    }

    /**
     * @throws InvalidStatusTransitionException when the table is already cancelled or completed
     */
    public function cancel(): void
    {
        $this->transitionTo(TableStatus::Cancelled);
    }

    /**
     * @throws InvalidStatusTransitionException
     */
    public function changeStatus(TableStatus $status): void
    {
        $this->transitionTo($status);
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    public function requiresMembership(): bool
    {
        return $this->registrationType->requiresMembership();
    }

    /**
     * Whether the status and publication admit registrations; the dates are checked apart. A table
     * that admits registrations in play may also be in progress: its window is decided by time
     * (isPastRegistrationDeadline()), not by when the director marks it started.
     */
    public function canRegister(): bool
    {
        if (! $this->isPublished) {
            return false;
        }

        // A table in play admits registrations only if it says so
        return $this->status->isRegistrable()
            || ($this->status === TableStatus::InProgress && $this->acceptsRegistrationsInProgress);
    }

    /**
     * Whether the time of the table alone closes registrations: from its start or, when it admits
     * registrations in play, from its end. A configured closing date can only close them earlier
     * (isPublicRegistrationOpen()).
     */
    public function isPastRegistrationDeadline(DateTimeImmutable $now): bool
    {
        return $this->acceptsRegistrationsInProgress
            ? $this->timeSlot->hasEnded($now)
            : $this->timeSlot->hasStarted($now);
    }

    /**
     * Participants (users, and guests with their link) cancel their own registration only before
     * the table starts, also on tables that admit registrations in play. The panel has no limit.
     */
    public function canParticipantWithdraw(DateTimeImmutable $now): bool
    {
        return ! $this->timeSlot->hasStarted($now);
    }

    /**
     * Whether nobody has begun to play it: before its time, and neither started by hand, finished nor
     * cancelled. Published or not.
     */
    public function isStillToStart(DateTimeImmutable $now): bool
    {
        return ! $this->timeSlot->hasStarted($now)
            && ! $this->status->isFinal()
            && $this->status !== TableStatus::InProgress;
    }

    /**
     * Whether the time slot of the table is over, whatever its status says.
     */
    public function hasEnded(DateTimeImmutable $now): bool
    {
        return $this->timeSlot->hasEnded($now);
    }

    public function requiresInvitation(): bool
    {
        return $this->registrationType->requiresInvitation();
    }

    /**
     * A table marked full by hand takes no new player into a free seat: newcomers only join the
     * waiting list and nobody is promoted automatically; the director moves people in by hand.
     * Spectators and the roster of a campaign are not affected.
     */
    public function admitsNewPlayersToSeats(): bool
    {
        return $this->status->admitsNewPlayersToSeats();
    }

    public function hasCapacity(int $confirmedPlayers): bool
    {
        return $confirmedPlayers < $this->maxPlayers;
    }

    /**
     * With the waiting list on, a table with manual confirmation counts pending players and pending
     * spectators as taken seats: newcomers queue behind the list (players) or are refused
     * (spectators) instead of piling up as pending registrations. Otherwise only confirmed
     * registrations take seats.
     */
    public function pendingParticipantsHoldSeats(bool $waitingListEnabled): bool
    {
        return self::pendingHoldSeatsWhen($waitingListEnabled, $this->autoConfirm);
    }

    /**
     * The same rule for callers that only hold the table's confirmation mode (table lists).
     */
    public static function pendingHoldSeatsWhen(bool $waitingListEnabled, bool $autoConfirm): bool
    {
        return $waitingListEnabled && ! $autoConfirm;
    }

    public function availablePlayerSlots(int $takenPlayerSeats): int
    {
        return max(0, $this->maxPlayers - $takenPlayerSeats);
    }

    public function availableSpectatorSlots(int $takenSpectatorSeats): int
    {
        return max(0, $this->maxSpectators - $takenSpectatorSeats);
    }

    public function isOnline(): bool
    {
        return $this->tableFormat === TableFormat::Online || $this->tableFormat === TableFormat::Hybrid;
    }

    public function isInPerson(): bool
    {
        return $this->tableFormat === TableFormat::InPerson || $this->tableFormat === TableFormat::Hybrid;
    }

    /**
     * When members may start registering: the early access days are calendar days of the given
     * zone (the site's), so across a clock change the access opens at the opening's wall time.
     */
    public function memberEarlyAccessStartsAt(DateTimeZone $calendarZone): ?DateTimeImmutable
    {
        if ($this->membersEarlyAccessDays <= 0 || ! $this->registrationOpensAt instanceof DateTimeImmutable) {
            return null;
        }

        return $this->registrationOpensAt->setTimezone($calendarZone)->modify("-{$this->membersEarlyAccessDays} days");
    }

    public function isMemberEarlyAccessActive(DateTimeImmutable $now, DateTimeZone $calendarZone): bool
    {
        $memberAccessStart = $this->memberEarlyAccessStartsAt($calendarZone);

        if (! $memberAccessStart instanceof DateTimeImmutable || ! $this->registrationOpensAt instanceof DateTimeImmutable) {
            return false;
        }

        return $now >= $memberAccessStart && $now < $this->registrationOpensAt;
    }

    /**
     * Whether the campaign roster may be enrolled now: the opening date and members' early
     * access do not delay it, only the effective closing does.
     */
    public function admitsRosterEnrollment(DateTimeImmutable $now): bool
    {
        return $this->canRegister() && $now < $this->effectiveRegistrationClosesAt();
    }

    /**
     * Why the roster cannot take a seat now (null when it can), as the table page would say it: a
     * table that has started or ended says so, anything else is just closed.
     */
    public function rosterEnrollmentRefusal(DateTimeImmutable $now): ?string
    {
        return match (true) {
            ! $this->canRegister() => $this->closedStatusReason(),
            $this->isPastRegistrationDeadline($now) => $this->acceptsRegistrationsInProgress ? 'table_ended' : 'table_started',
            $now >= $this->effectiveRegistrationClosesAt() => 'registration_closed',
            default => null,
        };
    }

    /**
     * Why a table whose status admits no registrations is closed: a published table in play or
     * finished has started or ended; any other is just closed.
     */
    public function closedStatusReason(): string
    {
        return match (true) {
            ! $this->isPublished => 'registration_closed',
            $this->status === TableStatus::InProgress => 'table_started',
            $this->status === TableStatus::Completed => 'table_ended',
            default => 'registration_closed',
        };
    }

    /**
     * The moment registrations really close: the configured closing date or the limit of the
     * table (its start, or its end when it admits registrations in play), whichever comes first.
     */
    public function effectiveRegistrationClosesAt(): DateTimeImmutable
    {
        return self::effectiveClosingFor(
            $this->timeSlot->startsAt,
            $this->timeSlot->durationMinutes,
            $this->acceptsRegistrationsInProgress,
            $this->registrationClosesAt,
        );
    }

    public static function effectiveClosingFor(
        \DateTimeInterface $startsAt,
        int $durationMinutes,
        bool $acceptsRegistrationsInProgress,
        ?\DateTimeInterface $configuredClosesAt,
    ): DateTimeImmutable {
        $slot = new TimeSlot(DateTimeImmutable::createFromInterface($startsAt), $durationMinutes);
        $limit = $acceptsRegistrationsInProgress ? $slot->endsAt() : $slot->startsAt;

        if (! $configuredClosesAt instanceof \DateTimeInterface) {
            return $limit;
        }

        $configured = DateTimeImmutable::createFromInterface($configuredClosesAt);

        return $configured < $limit ? $configured : $limit;
    }

    public function isPublicRegistrationOpen(DateTimeImmutable $now): bool
    {
        if ($this->isPastRegistrationDeadline($now)) {
            return false;
        }

        if ($this->registrationOpensAt instanceof DateTimeImmutable && $now < $this->registrationOpensAt) {
            return false;
        }

        return ! $this->registrationClosesAt instanceof DateTimeImmutable || $now <= $this->registrationClosesAt;
    }

    /**
     * The waiting list closes with the registrations: when the table stops admitting them
     * (status, publication), its closing date has passed or it has started, also on tables that
     * admit registrations in play. The opening date does not matter: early registrations may
     * already wait for a seat.
     */
    public function isWaitingListOpen(DateTimeImmutable $now): bool
    {
        if (! $this->canRegister() || $this->timeSlot->hasStarted($now)) {
            return false;
        }

        return ! $this->registrationClosesAt instanceof DateTimeImmutable || $now <= $this->registrationClosesAt;
    }

    /**
     * The members' early access days are counted on the calendar of the given zone (the site's).
     */
    public function canUserRegister(bool $isMember, DateTimeImmutable $now, DateTimeZone $calendarZone, bool $membersEarlyAccess = true): bool
    {
        // Check publication and registrable status
        if (! $this->canRegister()) {
            return false;
        }

        // The time of the table closes every registration, members' early access included
        if ($this->isPastRegistrationDeadline($now)) {
            return false;
        }

        if ($this->requiresInvitation()) {
            return false;
        }

        if ($this->requiresMembership() && ! $isMember) {
            return false;
        }

        // Early access for members
        if ($membersEarlyAccess && $isMember && $this->isMemberEarlyAccessActive($now, $calendarZone)) {
            return true;
        }

        return $this->isPublicRegistrationOpen($now);
    }

    public function meetsAgeRequirement(?int $userAge): bool
    {
        if ($this->minimumAge === null) {
            return true;
        }

        if ($userAge === null) {
            return false;
        }

        return $userAge >= $this->minimumAge;
    }

    /**
     * @param  list<GenreKey>|null  $genres
     * @param  array<SafetyTool>|null  $safetyTools
     */
    public function updateDetails(
        string $title,
        ?string $synopsis,
        TimeSlot $timeSlot,
        TableType $tableType,
        TableFormat $tableFormat,
        ?string $location,
        ?string $onlineUrl,
        int $minPlayers,
        int $maxPlayers,
        int $maxSpectators,
        ?int $minimumAge,
        string $language,
        ?array $genres,
        ?Tone $tone,
        ?ExperienceLevel $experienceLevel,
        ?CharacterCreation $characterCreation,
        ?array $safetyTools,
    ): void {
        $this->title = $title;
        $this->synopsis = $synopsis;
        $this->timeSlot = $timeSlot;
        $this->tableType = $tableType;
        $this->tableFormat = $tableFormat;
        $this->location = $location;
        $this->onlineUrl = $onlineUrl;
        $this->minPlayers = $minPlayers;
        $this->maxPlayers = $maxPlayers;
        $this->maxSpectators = $maxSpectators;
        $this->minimumAge = $minimumAge;
        $this->language = $language;
        $this->genres = $genres;
        $this->tone = $tone;
        $this->experienceLevel = $experienceLevel;
        $this->characterCreation = $characterCreation;
        $this->safetyTools = $safetyTools;
    }

    /**
     * @param  array<string>|null  $contentWarningIds
     * @param  array<string>|null  $customWarnings
     */
    public function updateContentWarnings(?array $contentWarningIds, ?array $customWarnings): void
    {
        $this->contentWarningIds = $contentWarningIds;
        $this->customWarnings = $customWarnings;
    }

    public function updateRegistrationSettings(
        RegistrationType $registrationType,
        int $membersEarlyAccessDays,
        ?DateTimeImmutable $registrationOpensAt,
        ?DateTimeImmutable $registrationClosesAt,
        bool $autoConfirm,
        bool $acceptsRegistrationsInProgress = false,
    ): void {
        $this->registrationType = $registrationType;
        $this->membersEarlyAccessDays = $membersEarlyAccessDays;
        $this->registrationOpensAt = $registrationOpensAt;
        $this->registrationClosesAt = $registrationClosesAt;
        $this->autoConfirm = $autoConfirm;
        $this->acceptsRegistrationsInProgress = $acceptsRegistrationsInProgress;
    }

    public function linkToEvent(?string $eventId): void
    {
        $this->eventId = $eventId;
    }

    public function linkToCampaign(?CampaignId $campaignId): void
    {
        $this->campaignId = $campaignId;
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
     * Whether the table takes a place in its event's time slot: every table does but a cancelled
     * one and a rejected one, which gets its place back only when it is sent again.
     */
    public function takesTimeSlotPlace(): bool
    {
        return $this->status !== TableStatus::Cancelled && $this->rejectionReason() === null;
    }

    /**
     * Why the table was rejected, while it is back in the author's hands; null otherwise. Only a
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
