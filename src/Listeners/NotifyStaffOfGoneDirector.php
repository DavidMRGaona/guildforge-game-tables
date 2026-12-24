<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Domain\Events\UserAnonymized;
use App\Domain\Events\UserDeactivated;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Application\Services\NotificationRecipientResolverInterface;
use Modules\GameTables\Domain\Exceptions\GoneDirectorNotToldException;
use Modules\GameTables\Infrastructure\Mail\MailRecipientNotifier;
use Modules\GameTables\Infrastructure\Services\GoneDirectors;
use Modules\GameTables\Notifications\DirectorGoneNotification;
use Throwable;

/**
 * Tells whoever moderates tables or campaigns that someone who directs one is gone (game-tables#418),
 * once per table and campaign, without saying who.
 */
final readonly class NotifyStaffOfGoneDirector implements ShouldQueueAfterCommit
{
    public function __construct(
        private GoneDirectors $directors,
        private NotificationRecipientResolverInterface $recipients,
        private MailRecipientNotifier $notifier,
    ) {}

    public function handle(UserDeactivated|UserAnonymized $event): void
    {
        $account = UserModel::query()->withTrashed()->find($event->userId);

        // Recovered meanwhile, or told when it was deactivated: anonymizing it later says nothing new
        if (! $account instanceof UserModel
            || ($account->deleted_at === null && $account->anonymized_at === null)
            || ($event instanceof UserAnonymized && $account->deleted_at !== null)) {
            return;
        }

        try {
            // Everybody or nobody, so trying again tells nobody twice
            DB::transaction(fn () => $this->tell($event->userId));
        } catch (Throwable $exception) {
            Log::warning('The staff could not be told that a director is gone', ['user_id' => $event->userId, 'exception' => $exception::class]);

            throw GoneDirectorNotToldException::of($event->userId);
        }
    }

    public function tries(): int
    {
        return 3;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    private function tell(string $userId): void
    {
        $tables = $this->directors->tablesOf($userId);
        $campaigns = $this->directors->campaignsOf($userId);

        if ($tables !== []) {
            $moderators = $this->recipients->getTableModeratorRecipients();

            foreach ($tables as $table) {
                $this->notifier->sendToEach($moderators, DirectorGoneNotification::ofTable($table->id, $table->title));
            }
        }

        if ($campaigns !== []) {
            $moderators = $this->recipients->getCampaignModeratorRecipients();

            foreach ($campaigns as $campaign) {
                $this->notifier->sendToEach($moderators, DirectorGoneNotification::ofCampaign($campaign->id, $campaign->title));
            }
        }
    }
}
