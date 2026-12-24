<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Application\DTOs\MailRecipientDTO;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\Domain\Entities\GameTable;
use Modules\GameTables\Domain\Enums\ParticipantCancellationReason;
use Modules\GameTables\Domain\Events\ParticipantCancelled;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Mail\MailRecipientNotifier;
use Modules\GameTables\Infrastructure\Services\NotificationRecipientResolver;
use Modules\GameTables\Notifications\CampaignSessionAbsenceNotification;
use Modules\GameTables\Notifications\CancellationConfirmation;
use Modules\GameTables\Notifications\GuestCancellationConfirmation;
use Modules\GameTables\Notifications\OrganizationCancellationNotification;

final readonly class SendCancellationConfirmation
{
    public function __construct(
        private GameTableRepositoryInterface $gameTableRepository,
        private NotificationRecipientResolver $recipientResolver,
        private CampaignRepositoryInterface $campaignRepository,
        private MailRecipientNotifier $notifier,
    ) {}

    public function handle(ParticipantCancelled $event): void
    {
        if ($event->accountGone) {
            return;
        }

        $recipient = $this->recipientResolver->getParticipantRecipient($event->participantId);

        if (! $recipient instanceof MailRecipientDTO) {
            return;
        }

        $gameTable = $this->gameTableRepository->find(new GameTableId($event->gameTableId));

        if (! $gameTable instanceof GameTable) {
            return;
        }

        $tableDate = app(TimezoneServiceInterface::class)->format($gameTable->timeSlot->startsAt);
        $tableLocation = $gameTable->location;

        // Cancelled by the organisation from the panel: its own notice, to users and guests alike
        if ($event->byOrganization) {
            $participantName = $event->userId !== null
                ? (UserModel::find($event->userId)->name ?? $this->recipientResolver->getParticipantDisplayName($event->participantId))
                : $this->recipientResolver->getParticipantDisplayName($event->participantId);

            // A roster member's seat (the direction marking an absence, or the panel): they miss
            // this session only and stay in the campaign
            if ($event->reason === ParticipantCancellationReason::SessionAbsence && $event->userId !== null) {
                $this->notifier->send($recipient, new CampaignSessionAbsenceNotification(
                    userName: $participantName,
                    campaignTitle: $this->campaignTitleOf($gameTable),
                    tableId: $event->gameTableId,
                    tableTitle: $gameTable->title,
                    tableDate: $tableDate,
                    tableLocation: $tableLocation,
                ));

                return;
            }

            $this->notifier->send($recipient, new OrganizationCancellationNotification(
                participantName: $participantName,
                tableId: $event->gameTableId,
                tableTitle: $gameTable->title,
                tableDate: $tableDate,
                tableLocation: $tableLocation,
                guest: $event->userId === null,
            ));

            return;
        }

        // Determine if it's a guest or a registered user
        if ($event->userId !== null) {
            $user = UserModel::find($event->userId);
            $participantName = $user->name ?? $this->recipientResolver->getParticipantDisplayName($event->participantId);

            $this->notifier->send($recipient, new CancellationConfirmation(
                participantName: $participantName,
                tableId: $event->gameTableId,
                tableTitle: $gameTable->title,
                tableDate: $tableDate,
                tableLocation: $tableLocation,
            ));
        } else {
            $participantName = $this->recipientResolver->getParticipantDisplayName($event->participantId);

            // Guest mail has no category: always to the address
            $this->notifier->send(MailRecipientDTO::address($recipient->email), new GuestCancellationConfirmation(
                firstName: $participantName,
                tableId: $event->gameTableId,
                tableTitle: $gameTable->title,
                tableDate: $tableDate,
                tableLocation: $tableLocation,
            ));
        }
    }

    private function campaignTitleOf(GameTable $gameTable): ?string
    {
        if (! $gameTable->campaignId instanceof CampaignId) {
            return null;
        }

        $campaign = $this->campaignRepository->find($gameTable->campaignId);

        return $campaign instanceof Campaign ? $campaign->title : null;
    }
}
