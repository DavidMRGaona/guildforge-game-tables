<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Concerns;

use Livewire\Attributes\Locked;

/**
 * «Información para los inscritos» may change from the site while the record is open in the panel
 * (game-tables#376): saving the panel form writes it only when it was changed there, so the old
 * text loaded with the form never overwrites the author's or the direction's newer one.
 */
trait KeepsParticipantInformationChangedElsewhere
{
    /** The text as the form was filled, or as it was last saved from here */
    #[Locked]
    public ?string $loadedParticipantInformation = null;

    private function rememberParticipantInformation(): void
    {
        $value = $this->record->getAttribute('participant_information');
        $this->loadedParticipantInformation = is_string($value) ? $value : null;
    }

    /**
     * Once saved, the form shows what is stored: left with the old text, saving again would take it
     * for a change.
     */
    private function showParticipantInformation(): void
    {
        $this->rememberParticipantInformation();
        $this->data['participant_information'] = $this->loadedParticipantInformation;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function dropUnchangedParticipantInformation(array $data): array
    {
        if (! array_key_exists('participant_information', $data)) {
            return $data;
        }

        $sent = is_string($data['participant_information']) ? $data['participant_information'] : '';

        if ($sent === ($this->loadedParticipantInformation ?? '')) {
            unset($data['participant_information']);
        }

        return $data;
    }
}
