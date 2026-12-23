<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Application\SiteNotifications\Services\NoticesNamingPeopleInterface;
use App\Domain\PersonalData\ValueObjects\PersonReference;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * The participants other people's notices name. The registration tells whom, for an account too: a
 * guest's may be taken to an account later and keeps its id. The one place that knows how they are
 * referred to, for the notice that names them and for whoever erases or deletes them.
 */
final readonly class NamedParticipants
{
    private const string TYPE = 'game-tables.participant';

    public function __construct(private NoticesNamingPeopleInterface $notices) {}

    public static function reference(string $participantId): PersonReference
    {
        return PersonReference::of(self::TYPE, $participantId);
    }

    /**
     * Delete what names them, in the transaction that erases or deletes them, once their rows are
     * written: every caller takes the registrations before the notices.
     *
     * @param  list<string>  $participantIds
     */
    public function forget(array $participantIds): void
    {
        $this->notices->forget(array_map(self::reference(...), $participantIds));
    }

    /**
     * Whether the registration is still there and somebody's: neither it nor the account that holds
     * it now is anonymized. A deactivated account is still somebody.
     */
    public function isSomebody(string $participantId): bool
    {
        return ParticipantModel::query()
            ->whereKey($participantId)
            ->whereNull('anonymized_at')
            ->where(static fn (Builder $holder): Builder => $holder
                ->whereNull('user_id')
                ->orWhereHas('user', static fn (Builder $user): Builder => $user->withTrashed()->whereNull('anonymized_at')))
            ->exists();
    }
}
