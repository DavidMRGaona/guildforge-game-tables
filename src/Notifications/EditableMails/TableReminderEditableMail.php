<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\TableReminderNotification;

/**
 * The reminder sent before a table to whoever has a confirmed spot, with an account or as a guest.
 * A guest's mail keeps its cancellation link, which is personal; a guest registered without a
 * name is greeted without it.
 */
final readonly class TableReminderEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.table_reminder';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [...$this->tablePlaceholders(nameMayBeEmpty: true), $this->placeholder('table_url', isLink: true)];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.table_reminder.subject', ['tableTitle' => '{{table}}', 'date' => '{{date}}']);
    }

    public function variants(): array
    {
        return ['account' => $this->variant('account'), 'guest' => $this->variant('guest')];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new TableReminderNotification(
            participantName: $sample->name,
            tableTitle: $sample->table,
            tableSlug: ParticipantMailSample::SLUG,
            tableDate: $sample->date,
            tableLocation: $sample->location,
            cancellationToken: $variant === 'guest' ? ParticipantMailSample::CANCELLATION_TOKEN : null,
            tableId: ParticipantMailSample::TABLE_ID,
        ))->previewing($document)->toMail(new AnonymousNotifiable);
    }
}
