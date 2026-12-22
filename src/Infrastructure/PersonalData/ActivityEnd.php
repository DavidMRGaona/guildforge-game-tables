<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Domain\Privacy\Enums\RetentionUnit;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\ValueObjects\TimeSlot;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * When something ended, for what the privacy policy counts from it: the one place that decides it.
 * A moment still to come: it has not ended yet. Erasing is not undone, so of every doubt the later
 * moment counts: something may be kept a little longer, never erased before its time.
 */
final readonly class ActivityEnd
{
    /**
     * The end of its time slot, whatever its status says (as registrations close and fingerprints
     * go), or its cancellation when that came first. A time moved into the past, or a cancellation
     * undone once it was over, counts from the day it was done.
     */
    public function ofTable(GameTableModel $table): DateTimeImmutable
    {
        $end = TimeSlot::create($table->starts_at->toImmutable(), $table->duration_minutes)->endsAt();

        if ($table->status === TableStatus::Cancelled) {
            // Cancelled before the moment was kept: its last change, never earlier than the cancellation
            $cancelledAt = ($table->cancelled_at ?? $table->updated_at)?->toImmutable();

            if ($cancelledAt !== null && $cancelledAt < $end) {
                return $cancelledAt;
            }
        }

        return $this->latest([$end, $table->rescheduled_at]);
    }

    /**
     * When it was completed or cancelled, or the end of its last session when that came later. One
     * nobody closes is over some time after anything last happened to it, or the data of its external
     * director would be kept for ever: its last session, its last change (reopening it, too) or the
     * day the director was given to it. A session to come puts it off.
     *
     * @param  DateTimeInterface|null  $directorSince  when the director's record was last given to it or written
     */
    public function ofCampaign(CampaignModel $campaign, ?DateTimeInterface $directorSince = null): DateTimeImmutable
    {
        $activity = [...array_values($campaign->gameTables->map($this->ofTable(...))->all()), $directorSince];

        if ($campaign->status->isFinal()) {
            return $this->latest([$campaign->ended_at ?? $campaign->updated_at, ...$activity]);
        }

        return new RetentionPeriod(Campaign::YEARS_WITHOUT_ACTIVITY_UNTIL_OVER, RetentionUnit::Years)
            ->after($this->latest([$campaign->updated_at, ...$activity]));
    }

    /**
     * The end of everything the director is on, never before the record was given to it or last
     * written: staff may have put somebody else on it, or added a director to something long over.
     * A record left on nothing (its table was deleted) counts from its last change.
     */
    public function ofDirector(GameMasterModel $director): DateTimeImmutable
    {
        $ends = [$director->updated_at];

        foreach ($director->gameTables as $table) {
            $ends[] = $this->latest([$this->ofTable($table), $this->givenAt($table)]);
        }

        foreach ($director->campaigns as $campaign) {
            $ends[] = $this->ofCampaign($campaign, $this->latest([$director->updated_at, $this->givenAt($campaign)]));
        }

        return $this->latest($ends);
    }

    private function givenAt(GameTableModel|CampaignModel $directed): ?DateTimeInterface
    {
        $pivot = $directed->getRelation('pivot');
        $givenAt = $pivot instanceof Pivot ? $pivot->getAttribute('created_at') : null;

        return $givenAt instanceof DateTimeInterface ? $givenAt : null;
    }

    /**
     * Rows without any of their dates cannot be told to be over: they count as if it were today.
     *
     * @param  array<int, DateTimeInterface|null>  $moments
     */
    private function latest(array $moments): DateTimeImmutable
    {
        $known = array_filter($moments);

        return $known === [] ? new DateTimeImmutable : DateTimeImmutable::createFromInterface(max($known));
    }
}
