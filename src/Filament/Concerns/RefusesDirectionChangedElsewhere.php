<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Locked;
use Modules\GameTables\Filament\Support\LoadedDirection;

/**
 * Who directs a campaign or a table may change while its form is open (game-tables#452, #458). The rows of
 * an old form cannot be told apart from changes made on it: saved, they would undo what somebody else put
 * right and bring a director back to sessions they were left out of. So nothing is saved, and whoever saves
 * is told.
 *
 * @phpstan-import-type Loaded from LoadedDirection
 */
trait RefusesDirectionChangedElsewhere
{
    /**
     * The direction the rows of the form were filled with, or were last saved with from here.
     *
     * @var Loaded|null
     */
    #[Locked]
    public ?array $loadedDirection = null;

    /**
     * The one read last, which a refresh of other fields leaves out of the form.
     *
     * @var Loaded|null
     */
    private ?array $readDirection = null;

    /**
     * The rows of the form, read afresh. Two directors in the same place come always in the same order.
     *
     * @return list<array<string, mixed>>
     */
    abstract private function directorRows(): array;

    /**
     * Locks what the form edits, until the transaction ends.
     */
    abstract private function holdDirection(): void;

    abstract private function directionChangedTitle(): string;

    /**
     * @return list<array<string, mixed>>
     */
    private function readDirectors(): array
    {
        $rows = $this->directorRows();
        $this->readDirection = LoadedDirection::of($rows);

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
     * Inside the transaction of the save, with the record held until it ends: whoever saves at the same
     * time waits here, and then compares with what the first one left.
     *
     * @throws Halt
     */
    private function refuseDirectionChangedElsewhere(): void
    {
        $this->holdDirection();
        /** @var array<array<string, mixed>> $onTheForm */
        $onTheForm = $this->data['gameMasters'] ?? [];

        if (! LoadedDirection::hasChanged($this->loadedDirection, LoadedDirection::of($this->directorRows()), $onTheForm)) {
            return;
        }

        Notification::make()
            ->title($this->directionChangedTitle())
            ->body(__('game-tables::messages.notifications.direction_changed_elsewhere_help'))
            ->warning()
            ->persistent()
            ->send();

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
