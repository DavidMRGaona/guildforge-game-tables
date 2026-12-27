<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications;

use App\Application\Legal\DTOs\LegalEntityDTO;
use App\Application\Legal\Services\LegalMailNoticeServiceInterface;
use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\AboutPageServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Enums\RetentionUnit;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Notifications\Support\LiteralMailLine;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GameTables\Infrastructure\Legal\PrivacyPolicyLink;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailSubjects;
use Modules\GameTables\Notifications\Concerns\ShowsOnSite;

/**
 * The invitation to a campaign, sent to an address that may have no account. It carries the
 * information required by art. 14 GDPR, because the address was given to us by a third party.
 */
final class CampaignInvitationNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    public const string NOTICE_KEY = 'game-tables.campaign_invitation';

    public const int EXPIRY_DAYS = 14;

    use Queueable;
    use ShowsOnSite;

    public function __construct(
        private readonly string $inviterName,
        private readonly string $campaignTitle,
        private readonly string $campaignSlug,
        private readonly string $token,
        private readonly string $expiresAt,
        private readonly ?string $legalText = null,
        // Null in a notification queued before they existed: mailed, never shown on the site
        public readonly ?string $invitationId = null,
        public readonly ?string $campaignId = null,
        public readonly ?string $inviterId = null,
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
        $account = $this->account($notifiable);

        // The profile tab, never the link of the mail: a notice must not carry the token
        return $account instanceof UserModel ? $this->siteNotice(
            $this->targets()->invitations($account, $this->invitationId ?? null),
            __('game-tables::notices.campaign_news.invitation', ['inviter' => $this->inviterName, 'campaign' => $this->campaignTitle]),
            __('game-tables::notices.campaign_news.invitation_expires', ['date' => $this->expiresAt]),
            'mail',
            actorId: $this->inviterId ?? null,
        ) : null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['inviter' => $this->inviterName, 'campaignTitle' => $this->campaignTitle];

        $message = (new MailMessage)
            ->subject(__('game-tables::emails.campaign_invitation.subject', $params))
            ->greeting(__('game-tables::emails.campaign_invitation.greeting'))
            ->line(LiteralMailLine::translated('game-tables::emails.campaign_invitation.intro', $params))
            ->line(__('game-tables::emails.campaign_invitation.view_campaign', ['url' => route('campaigns.show', $this->campaignSlug)]))
            ->action(
                __('game-tables::emails.campaign_invitation.view_invitation'),
                url('/campanas/invitaciones/'.$this->token),
            )
            ->line(__('game-tables::emails.campaign_invitation.reject'))
            ->line(__('game-tables::emails.campaign_invitation.expires', ['date' => $this->expiresAt]))
            ->line(__('game-tables::emails.campaign_invitation.privacy_title'));

        $entity = $this->noticeService()?->entity();
        $contact = $entity->email ?? $this->siteEmail();

        foreach ($this->controllerLines($entity, $contact) as $line) {
            $message->line($line);
        }

        // Looked up when the mail goes out. Without a policy to read, the mail itself says what it would tell
        $policy = app(PrivacyPolicyLink::class)->url();

        if ($policy === null) {
            $message->line(__('game-tables::emails.campaign_invitation.privacy_recipients'));
        }

        // The association's legal text, with the names already in it: text, never Markdown
        foreach ($this->legalParagraphs() as $paragraph) {
            $message->line(LiteralMailLine::of(static fn (Closure $literal): string => $literal($paragraph)));
        }

        $message->line(__('game-tables::emails.campaign_invitation.privacy_mail_log', ['period' => $this->mailLogPeriod()]));

        return $message->line($policy !== null
            ? __('game-tables::emails.campaign_invitation.privacy_policy', ['url' => $policy])
            : $this->rightsLine($contact !== null || $entity?->dpoEmail !== null));
    }

    /**
     * How long the core's log of mails keeps this one, as the site has it now; without a number when it cannot be read
     */
    private function mailLogPeriod(): string
    {
        try {
            $period = app(RetentionPolicyInterface::class)->period(RetentionPeriodKey::EmailLog);
        } catch (RetentionPolicyUnavailableException) {
            $period = null;
        }

        return (string) ($period?->unit === RetentionUnit::Days
            ? __('game-tables::emails.campaign_invitation.privacy_mail_log_days', ['days' => $period->amount])
            : __('game-tables::emails.campaign_invitation.privacy_mail_log_unknown'));
    }

    /**
     * The rights and the complaint the policy would tell, and how to ask for them when there is a way
     */
    private function rightsLine(bool $hasAddress): string
    {
        $how = match (true) {
            $hasAddress => __('game-tables::emails.campaign_invitation.privacy_rights_write'),
            $this->aboutPageGivesContact() => __('game-tables::emails.campaign_invitation.privacy_rights_page', ['url' => route('about')]),
            default => null,
        };

        return implode(' ', array_filter([
            __('game-tables::emails.campaign_invitation.privacy_rights'),
            $how,
            __('game-tables::emails.campaign_invitation.privacy_complaint'),
        ]));
    }

    /**
     * Without an address its form sends nothing: only what the page shows besides it counts
     */
    private function aboutPageGivesContact(): bool
    {
        $about = app(AboutPageServiceInterface::class)->getAboutPageData();

        return trim(implode('', [$about->contactPhone, $about->contactAddress, ...array_values($about->socialLinks->toArray())])) !== '';
    }

    /**
     * The controller and its contacts: always the legal entity, never part of the editable text.
     *
     * @return list<string|LiteralMailLine>
     */
    private function controllerLines(?LegalEntityDTO $entity, ?string $contact): array
    {
        $lines = [LiteralMailLine::translated('game-tables::emails.campaign_invitation.privacy_controller', [
            'name' => $entity->name ?? $this->siteName(),
        ])];

        if ($contact !== null) {
            $lines[] = LiteralMailLine::translated('game-tables::emails.campaign_invitation.privacy_contact', ['email' => $contact]);
        }

        if ($entity?->dpoEmail !== null) {
            $lines[] = LiteralMailLine::translated('game-tables::emails.campaign_invitation.privacy_dpo', ['dpo' => $entity->dpoEmail]);
        }

        return $lines;
    }

    /**
     * The address of the site's contact page, for an association without one among its legal data
     */
    private function siteEmail(): ?string
    {
        $email = app(SettingsServiceInterface::class)->get('contact_email');
        $email = is_string($email) ? trim($email) : '';

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /**
     * The legal paragraphs as plain text, values not yet escaped (LiteralMailLine does it once).
     *
     * @return list<string>
     */
    private function legalParagraphs(): array
    {
        $service = $this->noticeService();
        $replacements = [
            // Without a name it is the direction that invites, here in the middle of a sentence
            ':inviter' => $this->inviterName === __('game-tables::personal_data.former_inviter')
                ? (string) __('game-tables::emails.campaign_invitation.privacy_unnamed_inviter')
                : $this->inviterName,
            ':campaign' => $this->campaignTitle,
            ':site' => $service?->entity()->name ?? $this->siteName(),
            ':days' => (string) self::EXPIRY_DAYS,
        ];

        if ($this->legalText === null && $service instanceof LegalMailNoticeServiceInterface) {
            return $service->paragraphs(self::NOTICE_KEY, $replacements);
        }

        $text = $this->legalText ?? (string) __('game-tables::emails.campaign_invitation.privacy_default');
        $paragraphs = [];

        foreach (preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $paragraphs[] = strtr(trim($paragraph), $replacements);
            }
        }

        return $paragraphs;
    }

    /**
     * The association's name as the site shows it, never the installation's APP_NAME.
     */
    private function siteName(): string
    {
        return app(SiteBrandingServiceInterface::class)->siteName();
    }

    /**
     * Absent in a core without editable legal notices; the email then keeps the default lines.
     */
    private function noticeService(): ?LegalMailNoticeServiceInterface
    {
        if (! interface_exists(LegalMailNoticeServiceInterface::class) || ! app()->bound(LegalMailNoticeServiceInterface::class)) {
            return null;
        }

        return app(LegalMailNoticeServiceInterface::class);
    }
}
