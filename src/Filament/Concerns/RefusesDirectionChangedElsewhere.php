<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Locked;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;

/**
 * Who directs a campaign may change while its form is open (game-tables#452). The rows of an old form
 * cannot be told apart from changes made on it: saved, they would undo what somebody else put right and
 * bring a director back to sessions they were left out of. So nothing is saved, and whoever saves is told.
 */
trait RefusesDirectionChangedElsewhere
{
    /** The direction the rows of the form were filled with, or were last saved with from here */
    #[Locked]
    public ?string $loadedDirection = null;

    /** The one read last, which a refresh of other fields leaves out of the form */
    private ?string $readDirection = null;

    /**
     * The directors as the form shows them, and as they are compared: all it would write back.
     *
     * @return list<array<string, mixed>>
     */
    private function readDirectors(): array
    {
        $directors = CampaignModel::query()->whereKey($this->record->getKey())->firstOrFail()
            ->gameMasters()
            // Two in the same place come always in the same order
            ->orderBy('gametables_game_masters.id')
            ->get();

        $rows = array_values($directors->map(static fn (GameMasterModel $gm): array => [
            'id' => $gm->id,
            'gm_type' => $gm->user_id !== null ? 'user' : 'external',
            'user_id' => $gm->user_id,
            'first_name' => $gm->first_name,
            'last_name' => $gm->last_name,
            'email' => $gm->email,
            'phone' => $gm->phone,
            'role' => $gm->role->value,
            'custom_title' => $gm->custom_title,
            'notify_by_email' => $gm->notify_by_email,
            'is_name_public' => $gm->is_name_public,
            'notes' => $gm->notes,
            'is_anonymized' => $gm->isAnonymized(),
        ])->all());

        $this->readDirection = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));

        return $rows;
    }

    private function rememberDirection(): void
    {
        $this->loadedDirection = $this->readDirection;
    }

    /**
     * Once saved, the form shows what is stored: the row of somebody put in another's place would still
     * carry the record of the first one, and saving again would undo the change.
     */
    private function showDirection(): void
    {
        $this->refreshFormData(['gameMasters']);
        $this->rememberDirection();
    }

    /**
     * Inside the transaction of the save, with the campaign held until it ends: whoever saves at the same
     * time waits here, and then compares with what the first one left.
     *
     * @throws Halt
     */
    private function refuseDirectionChangedElsewhere(): void
    {
        CampaignModel::query()->whereKey($this->record->getKey())->lock(ActivityLocks::TO_WRITE)->value('id');
        $this->readDirectors();

        if ($this->readDirection === $this->loadedDirection) {
            return;
        }

        Notification::make()
            ->title(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'))
            ->body(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere_help'))
            ->warning()
            ->persistent()
            ->send();

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
