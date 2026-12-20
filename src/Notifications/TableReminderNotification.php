<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\EditableMailMessage;
use App\Notifications\Support\LiteralMailLine;
use App\Notifications\Support\ParticipantInformationMail;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailSubjects;
use Modules\GameTables\Notifications\Concerns\ShowsOnSite;
use Modules\GameTables\Notifications\Concerns\UsesEditableContent;
use Modules\GameTables\Notifications\EditableMails\TableReminderEditableMail;

final class TableReminderNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use Queueable;
    use ShowsOnSite;
    use UsesEditableContent;

    public function __construct(
        private readonly string $participantName,
        private readonly string $tableTitle,
        private readonly string $tableSlug,
        private readonly string $tableDate,
        private readonly ?string $tableLocation,
        private readonly ?string $cancellationToken = null,
        // Null in a notification queued before it carried the table: mailed, never shown on the site
        public readonly ?string $tableId = null,
    ) {}

    public function mailCategory(): string
    {
        return GameTablesMailCategories::REMINDERS;
    }

    public function mailSubject(): ?MailSubjectDTO
    {
        return GameTablesMailSubjects::table($this->tableId ?? null, $this->tableTitle);
    }

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        return $this->siteNotice(
            $this->targets()->table($this->tableId ?? null),
            __('game-tables::notices.reminder', ['table' => $this->tableTitle, 'date' => $this->tableDate]),
            $this->tableLocation,
            'calendar-check',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tableUrl = route('gametables.show', $this->tableSlug);
        $content = $this->editableContent(TableReminderEditableMail::KEY, [
            'name' => $this->participantName,
            'site' => $this->siteName(),
            'table' => $this->tableTitle,
            'date' => $this->tableDate,
            'location' => $this->tableLocation ?? '',
            'table_url' => $tableUrl,
        ]);

        $message = EditableMailMessage::subject(new MailMessage, $content, __('game-tables::emails.table_reminder.subject', [
            'tableTitle' => $this->tableTitle,
            'date' => $this->tableDate,
        ]));

        if (trim($this->participantName) !== '') {
            LiteralMailLine::greeting($message, 'game-tables::emails.table_reminder.greeting', ['name' => $this->participantName]);
        } else {
            $message->greeting(__('game-tables::emails.table_reminder.greeting_anonymous'));
        }

        // The date is the module's own text: only the title is literal
        $tableTitle = $this->tableTitle;
        $tableDate = $this->tableDate;
        $message->line(LiteralMailLine::of(static fn (Closure $literal): string => __('game-tables::emails.table_reminder.intro', [
            'tableTitle' => $literal($tableTitle),
            'date' => $tableDate,
        ])));

        if ($this->tableLocation !== null && $this->tableLocation !== '') {
            $message->line(LiteralMailLine::labelled(__('game-tables::emails.table_reminder.location'), $this->tableLocation));
        }

        ParticipantInformationMail::addTo($message, $this->participantInformation($this->tableId ?? null));

        EditableMailMessage::body($message, $content, static fn (MailMessage $mail): MailMessage => $mail);

        $message->action(__('game-tables::emails.table_reminder.view_table'), $tableUrl);
        EditableMailMessage::extraButtons($message, $content);

        // How to give the spot back is data: a guest's line carries a personal link
        $message->line($this->cancellationToken !== null
            ? __('game-tables::emails.table_reminder.cancel_guest', [
                'url' => route('gametables.cancel-confirmation', ['token' => $this->cancellationToken]),
            ])
            : __('game-tables::emails.table_reminder.cancel'));

        return EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }
}
