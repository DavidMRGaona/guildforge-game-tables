<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Observers;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * Logs every change of a table's or campaign's «Información para los inscritos» (game-tables#376),
 * from the panel or the site: who and when, never the text, which may carry contact or access
 * details. Once the change commits, and never while impersonating (nothing of it is kept).
 */
final readonly class ParticipantInformationObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private ImpersonationContextInterface $impersonation,
    ) {}

    public function saved(GameTableModel|CampaignModel $record): void
    {
        $changed = self::isNew($record)
            ? $record->participant_information !== null && $record->participant_information !== ''
            : $record->wasChanged('participant_information');

        if (! $changed || $this->impersonation->isActive()) {
            return;
        }

        Log::info('Participant information changed', [
            'actor_id' => auth()->id(),
            $record instanceof CampaignModel ? 'campaign_id' : 'game_table_id' => (string) $record->getKey(),
        ]);
    }

    /**
     * Whether this save changed only «Información para los inscritos»: it is part of no
     * publication or search document, so whoever announces those skips it.
     */
    public static function onlyItChanged(GameTableModel|CampaignModel $record): bool
    {
        if (self::isNew($record)) {
            return false;
        }

        $changed = array_keys($record->getChanges());

        return $changed !== [] && array_diff($changed, ['participant_information', $record->getUpdatedAtColumn()]) === [];
    }

    /**
     * wasRecentlyCreated stays true for the life of the instance; an insert syncs no changes.
     */
    private static function isNew(GameTableModel|CampaignModel $record): bool
    {
        return $record->wasRecentlyCreated && $record->getChanges() === [];
    }
}
