<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\TableCancelledNotification;

/**
 * The mail sent to whoever was registered when a table is cancelled, only text: no buttons.
 */
final readonly class TableCancelledEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.table_cancelled';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return $this->tablePlaceholders();
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.table_cancelled.subject', ['tableTitle' => '{{table}}']);
    }

    public function defaultSignOff(): string
    {
        return __('game-tables::emails.table_cancelled.outro');
    }

    protected function offersButtons(): bool
    {
        return false;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new TableCancelledNotification($sample->name, $sample->table, $sample->date, $sample->location, ParticipantMailSample::TABLE_ID))
            ->previewing($document)
            ->toMail(new AnonymousNotifiable);
    }
}
