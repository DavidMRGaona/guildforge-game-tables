<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Events\CampaignInvitationAccepted;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Infrastructure\Mail\MailRecipientNotifier;
use Modules\GameTables\Infrastructure\Services\AccountPublicName;
use Modules\GameTables\Infrastructure\Services\GameTableSettingsReader;
use Modules\GameTables\Notifications\CampaignInvitationAcceptedNotification;

final readonly class NotifyDirectionOfInvitationAccepted
{
    public function __construct(
        private CampaignDirectionInterface $direction,
        private CampaignRepositoryInterface $campaigns,
        private GameTableSettingsReader $settings,
        private MailRecipientNotifier $notifier,
    ) {}

    public function handle(CampaignInvitationAccepted $event): void
    {
        if (! $this->settings->isCampaignNotificationEnabled('invitation_accepted')) {
            return;
        }

        $user = UserModel::query()->whereKey($event->userId)->whereNull('anonymized_at')->first();

        if ($user === null) {
            return;
        }

        $campaign = $this->campaigns->find(new CampaignId($event->campaignId));

        if (! $campaign instanceof Campaign) {
            return;
        }

        foreach ($this->direction->recipients($event->campaignId) as $recipient) {
            $this->notifier->send($recipient, new CampaignInvitationAcceptedNotification(
                userName: $recipient->name,
                campaignId: $event->campaignId,
                campaignTitle: $campaign->title,
                playerName: AccountPublicName::labelOf($user),
                playerId: (string) $user->id,
            ));
        }
    }
}
