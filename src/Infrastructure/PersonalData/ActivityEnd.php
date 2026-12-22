<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Domain\Privacy\Enums\RetentionUnit;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\ValueObjects\TimeSlot;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * When something ended, for what the privacy policy counts from it. A moment still to
 * come: it has not ended yet. Null: it cannot be told, so nothing is erased.
 */
final readonly class ActivityEnd
{
    /**
     * The end of its time slot, whatever its status says (as registrations close and fingerprints
     * go), or its cancellation when that came first.
     */
    public function ofTable(GameTableModel $table): DateTimeImmutable
    {
        $end = TimeSlot::create($table->starts_at->toImmutable(), $table->duration_minutes)->endsAt();

        if ($table->status !== TableStatus::Cancelled) {
            return $end;
        }

        // Cancelled before the moment was kept: its last change, never earlier than the cancellation
        $cancelledAt = ($table->cancelled_at ?? $table->updated_at)?->toImmutable();

        return $cancelledAt !== null && $cancelledAt < $end ? $cancelledAt : $end;
    }

    /**
     * When it was completed or cancelled, or the end of its last session when that came later. One
     * nobody closes is over some time after its last session (after its last change, without any), or
     * the data of its external director would be kept for ever. A session to come puts it off.
     */
    public function ofCampaign(CampaignModel $campaign): ?DateTimeImmutable
    {
        $sessions = array_values($campaign->gameTables->map($this->ofTable(...))->all());
        $lastChange = $campaign->updated_at?->toImmutable();

        if ($campaign->status->isFinal()) {
            $closedAt = $campaign->ended_at?->toImmutable() ?? $lastChange;

            return $closedAt === null ? null : $this->latest([$closedAt, ...$sessions]);
        }

        $lastActivity = $sessions === [] ? $lastChange : $this->latest($sessions);

        return $lastActivity === null ? null : new RetentionPeriod(Campaign::YEARS_WITHOUT_SESSIONS_UNTIL_OVER, RetentionUnit::Years)->after($lastActivity);
    }

    /**
     * The end of everything the director is on. A record left on nothing (its table was deleted)
     * counts from its last change.
     */
    public function ofDirector(GameMasterModel $director): ?DateTimeImmutable
    {
        $ends = array_values($director->gameTables->map($this->ofTable(...))->all());

        foreach ($director->campaigns as $campaign) {
            $end = $this->ofCampaign($campaign);

            if (! $end instanceof DateTimeImmutable) {
                return null;
            }

            $ends[] = $end;
        }

        return $ends === [] ? $director->updated_at?->toImmutable() : $this->latest($ends);
    }

    /**
     * @param  non-empty-list<DateTimeImmutable>  $moments
     */
    private function latest(array $moments): DateTimeImmutable
    {
        return max($moments);
    }
}
