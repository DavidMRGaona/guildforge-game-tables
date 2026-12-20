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
use Modules\GameTables\Notifications\EditableMails\CampaignSessionScheduledEditableMail;

final class CampaignSessionScheduledNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use Queueable;
    use ShowsOnSite;
    use UsesEditableContent;

    public function __construct(
        private readonly string $userName,
        private readonly string $campaignTitle,
        private readonly string $tableId,
        private readonly string $tableTitle,
        private readonly string $tableDate,
        private readonly ?string $tableLocation,
        private readonly bool $waiting,
        // Null in a notification queued before it carried the campaign: no subject
        public readonly ?string $campaignId = null,
    ) {}

    public function mailCategory(): string
    {
        return GameTablesMailCategories::CAMPAIGN_NEWS;
    }

    public function mailSubject(): ?MailSubjectDTO
    {
        return GameTablesMailSubjects::campaign($this->campaignId ?? null, $this->campaignTitle);
    }

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        return $this->siteNotice(
            $this->targets()->table($this->tableId),
            __($this->waiting ? 'game-tables::notices.campaign_news.session_waiting' : 'game-tables::notices.campaign_news.session', [
                'campaign' => $this->campaignTitle,
                'date' => $this->tableDate,
            ]),
            $this->details($this->tableTitle, $this->tableLocation),
            'calendar-days',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sessionUrl = url("/mesas/{$this->tableId}");
        $content = $this->editableContent(CampaignSessionScheduledEditableMail::KEY, [
            'name' => $this->userName,
            'site' => $this->siteName(),
            'campaign' => $this->campaignTitle,
            'session' => $this->tableTitle,
            'date' => $this->tableDate,
            'location' => $this->tableLocation ?? '',
            'session_url' => $sessionUrl,
        ]);

        $mail = EditableMailMessage::subject(new MailMessage, $content, __('game-tables::emails.campaign_session_scheduled.subject', ['campaignTitle' => $this->campaignTitle, 'date' => $this->tableDate]));

        LiteralMailLine::greeting($mail, 'game-tables::emails.campaign_session_scheduled.greeting', ['name' => $this->userName])
            ->line(LiteralMailLine::translated($this->waiting
                ? 'game-tables::emails.campaign_session_scheduled.intro_waiting'
                : 'game-tables::emails.campaign_session_scheduled.intro', ['campaignTitle' => $this->campaignTitle]))
            // The title and the location are the directors' text: shown literally
            ->line(LiteralMailLine::labelled(__('game-tables::emails.campaign_session_scheduled.table_title'), $this->tableTitle))
            ->line('**'.__('game-tables::emails.campaign_session_scheduled.table_date').':** '.$this->tableDate);

        if ($this->tableLocation !== null) {
            $mail->line(LiteralMailLine::labelled(__('game-tables::emails.campaign_session_scheduled.table_location'), $this->tableLocation));
        }

        // The campaign's text: sessions have none of their own
        ParticipantInformationMail::addTo($mail, $this->participantInformation($this->tableId));

        // The association's text takes the place of the hint about missing a session
        EditableMailMessage::body($mail, $content, static fn (MailMessage $mail): MailMessage => $mail
            ->line(__('game-tables::emails.campaign_session_scheduled.absence_hint')));

        $mail->action(__('game-tables::emails.campaign_session_scheduled.view_session'), $sessionUrl);
        EditableMailMessage::extraButtons($mail, $content);

        return EditableMailMessage::signOff($mail, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }
}
