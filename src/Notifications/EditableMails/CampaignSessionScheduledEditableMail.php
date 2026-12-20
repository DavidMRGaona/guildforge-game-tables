<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\CampaignSessionScheduledNotification;

/**
 * The mail sent to the campaign's roster when a session is scheduled, with a spot or on the
 * waiting list. The association's text replaces the hint about missing a session.
 */
final readonly class CampaignSessionScheduledEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.campaign_session_scheduled';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [
            $this->placeholder('name'),
            $this->placeholder('site'),
            $this->placeholder('campaign'),
            $this->placeholder('session'),
            $this->placeholder('date'),
            $this->placeholder('location', mayBeEmpty: true),
            $this->placeholder('session_url', isLink: true),
        ];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.campaign_session_scheduled.subject', ['campaignTitle' => '{{campaign}}', 'date' => '{{date}}']);
    }

    public function defaultBody(): string
    {
        return '<p>'.e(__('game-tables::emails.campaign_session_scheduled.absence_hint')).'</p>';
    }

    public function variants(): array
    {
        return ['seat' => $this->variant('seat'), 'waiting' => $this->variant('waiting_list')];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new CampaignSessionScheduledNotification(
            $sample->name, $sample->campaign, ParticipantMailSample::TABLE_ID, $sample->table, $sample->date, $sample->location,
            $variant === 'waiting', ParticipantMailSample::CAMPAIGN_ID,
        ))->previewing($document)->toMail(new AnonymousNotifiable);
    }
}
