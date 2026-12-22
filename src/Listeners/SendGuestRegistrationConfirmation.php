<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Support\Facades\Notification;
use Modules\GameTables\Domain\Entities\GameTable;
use Modules\GameTables\Domain\Events\GuestRegistered;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;

final readonly class SendGuestRegistrationConfirmation
{
    public function __construct(
        private GameTableRepositoryInterface $gameTableRepository,
    ) {}

    public function handle(GuestRegistered $event): void
    {
        // A guest added without an address, or whose data was erased
        if ($event->email === '') {
            return;
        }

        $gameTable = $this->gameTableRepository->find(new GameTableId($event->gameTableId));

        if (! $gameTable instanceof GameTable) {
            return;
        }

        $tableDate = app(TimezoneServiceInterface::class)->format($gameTable->timeSlot->startsAt);
        $tableLocation = $gameTable->location;

        Notification::route('mail', $event->email)
            ->notify(new GuestRegistrationConfirmation(
                firstName: $event->firstName,
                tableId: $event->gameTableId,
                tableTitle: $gameTable->title,
                tableDate: $tableDate,
                tableLocation: $tableLocation,
                cancellationToken: $event->cancellationToken,
                role: $event->role,
                status: $event->status,
                waitingListPosition: $event->waitingListPosition,
            ));
    }
}
