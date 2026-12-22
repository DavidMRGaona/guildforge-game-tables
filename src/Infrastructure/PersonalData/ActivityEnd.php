<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use DateTimeImmutable;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\ValueObjects\TimeSlot;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * When something ended, for what the privacy policy counts from it. Null: it has not ended yet.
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
     * Only once somebody completes or cancels it: until then its direction may go on with it,
     * however long ago the last session was. A session after that still counts.
     */
    public function ofCampaign(CampaignModel $campaign): ?DateTimeImmutable
    {
        $endedAt = $campaign->status->isFinal() ? ($campaign->ended_at ?? $campaign->updated_at)?->toImmutable() : null;

        if (! $endedAt instanceof DateTimeImmutable) {
            return null;
        }

        return $this->latest([$endedAt, ...array_values($campaign->gameTables->map($this->ofTable(...))->all())]);
    }

    /**
     * The end of everything the director is on. A record left on nothing (its table was deleted)
     * counts from its last change.
     */
    public function ofDirector(GameMasterModel $director): ?DateTimeImmutable
    {
        $ends = [];

        foreach ($director->campaigns as $campaign) {
            $end = $this->ofCampaign($campaign);

            if (! $end instanceof DateTimeImmutable) {
                return null;
            }

            $ends[] = $end;
        }

        foreach ($director->gameTables as $table) {
            $ends[] = $this->ofTable($table);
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
