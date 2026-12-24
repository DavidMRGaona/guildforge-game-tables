<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Application\SiteNotifications\DTOs\SiteNotificationGroupDTO;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailSubjects;
use Modules\GameTables\Notifications\Concerns\ShowsOnSite;

/**
 * Someone who directs a table or a campaign is gone, for the staff to decide who takes over. It does not
 * say who, so it names nobody: the panel page it leads to shows the directors to whoever may see them.
 */
final class DirectorGoneNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use Queueable;
    use ShowsOnSite;

    private const string TABLE = 'table';

    private const string CAMPAIGN = 'campaign';

    private function __construct(
        private readonly string $kind,
        private readonly string $subjectId,
        private readonly string $title,
    ) {}

    public static function ofTable(string $id, string $title): self
    {
        return new self(self::TABLE, $id, $title);
    }

    public static function ofCampaign(string $id, string $title): self
    {
        return new self(self::CAMPAIGN, $id, $title);
    }

    public function mailCategory(): string
    {
        return GameTablesMailCategories::MODERATION;
    }

    public function mailSubject(): ?MailSubjectDTO
    {
        return $this->kind === self::TABLE
            ? GameTablesMailSubjects::table($this->subjectId, $this->title)
            : GameTablesMailSubjects::campaign($this->subjectId, $this->title);
    }

    /**
     * Not once the account is recovered, somebody else took over or the person stopped moderating.
     */
    public function shouldSend(object $notifiable): bool
    {
        return $this->path($notifiable) !== null;
    }

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        return $this->siteNotice(
            $this->path($notifiable),
            __("game-tables::notices.director_gone.{$this->kind}", ['title' => $this->title]),
            __('game-tables::notices.director_gone.body'),
            'triangle-alert',
            'game-tables.director-gone',
            groupedTitle: static fn (SiteNotificationGroupDTO $group): string => trans_choice(
                'game-tables::notices.director_gone.grouped',
                $group->count,
                ['count' => $group->count],
            ),
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__("game-tables::emails.director_gone.subject_{$this->kind}", ['title' => $this->title]))
            ->greeting(__('game-tables::emails.director_gone.greeting'))
            ->line(LiteralMailLine::translated("game-tables::emails.director_gone.intro_{$this->kind}", ['title' => $this->title]))
            ->line(__("game-tables::emails.director_gone.outro_{$this->kind}"))
            ->action(__("game-tables::emails.director_gone.view_{$this->kind}"), url((string) $this->path($notifiable)));
    }

    private function path(object $notifiable): ?string
    {
        $account = $this->account($notifiable);

        return match (true) {
            ! $account instanceof UserModel => null,
            $this->kind === self::TABLE => $this->targets()->tableWithoutDirector($account, $this->subjectId),
            default => $this->targets()->campaignWithoutDirector($account, $this->subjectId),
        };
    }
}
