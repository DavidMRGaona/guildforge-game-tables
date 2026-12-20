<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\ParticipantConfirmedNotification;

/**
 * The mail sent when the game master confirms a pending registration, to an account or a guest.
 */
final readonly class ParticipantConfirmedEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.participant_confirmed';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [...$this->tablePlaceholders(), $this->placeholder('table_url', isLink: true)];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.confirmation.subject', ['tableTitle' => '{{table}}']);
    }

    public function defaultSignOff(): string
    {
        return __('game-tables::emails.confirmation.outro');
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new ParticipantConfirmedNotification($sample->name, ParticipantMailSample::TABLE_ID, $sample->table, $sample->date, $sample->location))
            ->previewing($document)
            ->toMail(new AnonymousNotifiable);
    }
}
