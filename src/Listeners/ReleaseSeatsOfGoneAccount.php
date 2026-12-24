<?php

declare(strict_types=1);

namespace Modules\GameTables\Listeners;

use App\Domain\Events\UserAnonymized;
use App\Domain\Events\UserDeactivated;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\GameTables\Infrastructure\Services\GoneAccountSeats;

final readonly class ReleaseSeatsOfGoneAccount implements ShouldQueueAfterCommit
{
    public function __construct(private GoneAccountSeats $seats) {}

    public function handle(UserDeactivated|UserAnonymized $event): void
    {
        $this->seats->release($event->userId);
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
}
