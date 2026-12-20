<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\ParticipantRejectedNotification;

/**
 * The mail sent when the game master rejects a registration, only text: no buttons. The reason,
 * when there is one, stays as a line of its own.
 */
final readonly class ParticipantRejectedEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.participant_rejected';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [...$this->tablePlaceholders(), $this->placeholder('reason', mayBeEmpty: true)];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.rejection.subject', ['tableTitle' => '{{table}}']);
    }

    public function defaultSignOff(): string
    {
        return __('game-tables::emails.rejection.outro');
    }

    protected function offersButtons(): bool
    {
        return false;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new ParticipantRejectedNotification($sample->name, $sample->table, $sample->date, $sample->location, $sample->reason, ParticipantMailSample::TABLE_ID))
            ->previewing($document)
            ->toMail(new AnonymousNotifiable);
    }
}
