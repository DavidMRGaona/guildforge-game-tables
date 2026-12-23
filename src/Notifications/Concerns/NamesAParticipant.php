<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\Concerns;

use App\Domain\PersonalData\ValueObjects\PersonReference;
use Modules\GameTables\Infrastructure\PersonalData\NamedParticipants;

/**
 * A notice to the direction with a participant's name in it: it says whom it names, and is not kept
 * once they are nobody, since their data may have been erased while it waited in the queue. The
 * using class declares `$participantId` (null in a notification queued before it was kept) and
 * `$participantUserId`.
 */
trait NamesAParticipant
{
    private function namesSomebody(): bool
    {
        // ?? like isset(): a notification queued before these properties existed comes back without them
        $participantId = $this->participantId ?? null;

        // Without the registration only an account can be told, and the core looks at the account
        return $participantId === null
            ? ($this->participantUserId ?? null) !== null
            : app(NamedParticipants::class)->isSomebody($participantId);
    }

    /**
     * @return list<PersonReference>
     */
    private function namedPeople(): array
    {
        $participantId = $this->participantId ?? null;

        return $participantId === null ? [] : [NamedParticipants::reference($participantId)];
    }
}
