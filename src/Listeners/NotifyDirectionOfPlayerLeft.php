<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Events\CampaignRosterMemberLeft;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Infrastructure\Mail\MailRecipientNotifier;
use Modules\GameTables\Infrastructure\Services\AccountPublicName;
use Modules\GameTables\Infrastructure\Services\GameTableSettingsReader;
use Modules\GameTables\Notifications\CampaignPlayerLeftNotification;

final readonly class NotifyDirectionOfPlayerLeft
{
    public function __construct(
        private CampaignDirectionInterface $direction,
        private CampaignRepositoryInterface $campaigns,
        private GameTableSettingsReader $settings,
        private MailRecipientNotifier $notifier,
    ) {}

    public function handle(CampaignRosterMemberLeft $event): void
    {
        if (! $this->settings->isCampaignNotificationEnabled('player_left')) {
            return;
        }

        // Also when they left because their account is gone (game-tables#418)
        $user = UserModel::query()->withTrashed()->whereKey($event->userId)->whereNull('anonymized_at')->first();

        if ($user === null) {
            return;
        }

        $campaign = $this->campaigns->find(new CampaignId($event->campaignId));

        if (! $campaign instanceof Campaign) {
            return;
        }

        foreach ($this->direction->recipients($event->campaignId) as $recipient) {
            $this->notifier->send($recipient, new CampaignPlayerLeftNotification(
                userName: $recipient->name,
                campaignId: $event->campaignId,
                campaignTitle: $campaign->title,
                playerName: AccountPublicName::labelOf($user),
                playerId: (string) $user->id,
            ));
        }
    }
}
