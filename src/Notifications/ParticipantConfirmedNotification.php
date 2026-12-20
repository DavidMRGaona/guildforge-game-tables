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
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailSubjects;
use Modules\GameTables\Notifications\Concerns\ShowsOnSite;
use Modules\GameTables\Notifications\Concerns\UsesEditableContent;
use Modules\GameTables\Notifications\EditableMails\ParticipantConfirmedEditableMail;

final class ParticipantConfirmedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use Queueable;
    use ShowsOnSite;
    use UsesEditableContent;

    public function __construct(
        private readonly string $participantName,
        private readonly string $tableId,
        private readonly string $tableTitle,
        private readonly ?string $tableDate,
        private readonly ?string $tableLocation,
    ) {}

    public function mailCategory(): string
    {
        return GameTablesMailCategories::SIGN_UPS;
    }

    public function mailSubject(): ?MailSubjectDTO
    {
        return GameTablesMailSubjects::table($this->tableId, $this->tableTitle);
    }

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        return $this->siteNotice(
            $this->targets()->table($this->tableId),
            __('game-tables::notices.sign_ups.confirmed', ['table' => $this->tableTitle]),
            $this->details($this->tableDate, $this->tableLocation),
            'ticket',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tableUrl = url("/mesas/{$this->tableId}");
        $content = $this->editableContent(ParticipantConfirmedEditableMail::KEY, [
            'name' => $this->participantName,
            'site' => $this->siteName(),
            'table' => $this->tableTitle,
            'date' => $this->tableDate ?? '',
            'location' => $this->tableLocation ?? '',
            'table_url' => $tableUrl,
        ]);

        $message = EditableMailMessage::subject(new MailMessage, $content, __('game-tables::emails.confirmation.subject', ['tableTitle' => $this->tableTitle]));

        LiteralMailLine::greeting($message, 'game-tables::emails.confirmation.greeting', ['name' => $this->participantName])
            ->line(LiteralMailLine::translated('game-tables::emails.confirmation.intro', ['tableTitle' => $this->tableTitle]));

        $message->line(LiteralMailLine::labelled(__('game-tables::emails.confirmation.table_title'), $this->tableTitle));

        if ($this->tableDate !== null) {
            $message->line('**'.__('game-tables::emails.confirmation.table_date').':** '.$this->tableDate);
        }

        if ($this->tableLocation !== null) {
            $message->line(LiteralMailLine::labelled(__('game-tables::emails.confirmation.table_location'), $this->tableLocation));
        }

        ParticipantInformationMail::addTo($message, $this->participantInformation($this->tableId));

        EditableMailMessage::body($message, $content, static fn (MailMessage $mail): MailMessage => $mail);

        $message->action(__('game-tables::emails.confirmation.view_table'), $tableUrl);
        EditableMailMessage::extraButtons($message, $content);

        return EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail
            ->line('')
            ->line(__('game-tables::emails.confirmation.outro')));
    }
}
