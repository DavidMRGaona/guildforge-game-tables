<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Listeners;

use App\Application\Services\TimezoneServiceInterface;
use Modules\GameTables\Application\DTOs\MailRecipientDTO;
use Modules\GameTables\Application\Services\NotificationRecipientResolverInterface;
use Modules\GameTables\Domain\Entities\GameTable;
use Modules\GameTables\Domain\Events\ParticipantPromotedFromWaitingList;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Mail\MailRecipientNotifier;
use Modules\GameTables\Infrastructure\Services\GameTableSettingsReader;
use Modules\GameTables\Notifications\WaitingListPromotionGmNotification;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;

final readonly class NotifyOnWaitingListPromotion
{
    use NotifiesOrganisation;

    public function __construct(
        private GameTableSettingsReader $settingsReader,
        private NotificationRecipientResolverInterface $recipientResolver,
        private GameTableRepositoryInterface $gameTableRepository,
    ) {}

    public function handle(ParticipantPromotedFromWaitingList $event): void
    {
        $gameTable = $this->gameTableRepository->find(new GameTableId($event->gameTableId));

        if (! $gameTable instanceof GameTable) {
            return;
        }

        // The promoted participant is greeted by their account name; the directors read the public one
        $greetingName = $this->recipientResolver->getParticipantGreetingName($event->participantId);
        $participantName = $this->recipientResolver->getParticipantDisplayName($event->participantId);
        $participant = $this->recipientResolver->getParticipantRecipient($event->participantId);
        $tableDate = app(TimezoneServiceInterface::class)->format($gameTable->timeSlot->startsAt);
        $tableLocation = $gameTable->location;

        // Notify the promoted participant
        if ($participant instanceof MailRecipientDTO) {
            app(MailRecipientNotifier::class)->send($participant, new WaitingListPromotionNotification(
                participantName: $greetingName,
                tableId: $event->gameTableId,
                tableTitle: $gameTable->title,
                tableDate: $tableDate,
                tableLocation: $tableLocation,
                confirmed: $event->confirmed,
            ));
        }

        // The setting only covers the directors' copy, like the registration and cancellation ones
        if (! $this->settingsReader->isNotifyWaitingListPromotionEnabled()) {
            return;
        }

        // Directors of a table that delegates its registrations approve a pending promotion on
        // «Gestionar inscritos»; game masters and the table's email keep the panel's wording
        $this->notifyOrganisation($gameTable, ! $event->confirmed, fn (?string $manageUrl): WaitingListPromotionGmNotification => new WaitingListPromotionGmNotification(
            participantName: $participantName,
            tableId: $event->gameTableId,
            tableTitle: $gameTable->title,
            tableDate: $tableDate,
            tableLocation: $tableLocation,
            confirmed: $event->confirmed,
            manageUrl: $manageUrl,
            participantUserId: $event->userId,
            participantId: $event->participantId,
        ));
    }
}
