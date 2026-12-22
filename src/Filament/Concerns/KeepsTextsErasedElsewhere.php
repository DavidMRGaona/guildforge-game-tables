<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Concerns;

use Livewire\Attributes\Locked;

/**
 * Texts that may be emptied while the form is open, when somebody's data is erased: one that was not
 * touched in the form is left out of the save, or it would write back what the form was filled with.
 */
trait KeepsTextsErasedElsewhere
{
    /** @var array<string, string|null> as the form was filled, or as they were last saved from here */
    #[Locked]
    public array $loadedErasableTexts = [];

    /**
     * The columns PersonalDataSource sources may empty and this form edits.
     *
     * @return list<string>
     */
    abstract protected function erasableTexts(): array;

    private function rememberErasableTexts(): void
    {
        foreach ($this->erasableTexts() as $column) {
            $value = $this->record->getAttribute($column);
            $this->loadedErasableTexts[$column] = is_string($value) ? $value : null;
        }
    }

    /**
     * Once saved, the form shows what is stored: left with the old text, saving again would take it
     * for a change.
     */
    private function showErasableTexts(): void
    {
        $this->rememberErasableTexts();
        $this->data = [...$this->data ?? [], ...$this->loadedErasableTexts];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function dropUntouchedErasableTexts(array $data): array
    {
        foreach ($this->erasableTexts() as $column) {
            $sent = is_string($data[$column] ?? null) ? $data[$column] : '';

            if (array_key_exists($column, $data) && $sent === ($this->loadedErasableTexts[$column] ?? '')) {
                unset($data[$column]);
            }
        }

        return $data;
    }
}
