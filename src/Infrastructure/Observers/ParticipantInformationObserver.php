<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Observers;

use Illuminate\Support\Facades\Log;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * Logs every change of a table's or campaign's «Información para los inscritos» (game-tables#376),
 * from the panel or the site: who and when, never the text, which may carry contact or access details.
 */
final class ParticipantInformationObserver
{
    public function saved(GameTableModel|CampaignModel $record): void
    {
        $changed = $record->wasRecentlyCreated && $record->getChanges() === []
            ? $record->participant_information !== null && $record->participant_information !== ''
            : $record->wasChanged('participant_information');

        if (! $changed) {
            return;
        }

        Log::info('Participant information changed', [
            'actor_id' => auth()->id(),
            $record instanceof CampaignModel ? 'campaign_id' : 'game_table_id' => (string) $record->getKey(),
        ]);
    }
}
