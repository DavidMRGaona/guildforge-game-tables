<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\EventParticipants;

use App\Application\EventParticipants\DTOs\ErasedEventGuestDTO;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Domain\Entities\Participant;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Repositories\ParticipantRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\ParticipantId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Surveys\TableSurveySubject;

/**
 * Which registrations make somebody take part in an event. The one place that says it, for the source
 * that lists them and for the erasure that asks the core about the ones it listed (core#1281).
 */
final readonly class EventTableSeats
{
    public function __construct(
        private ParticipantRepositoryInterface $participants,
    ) {}

    /**
     * Cancelled and draft tables never took place.
     *
     * @return Builder<GameTableModel>
     */
    public static function tables(): Builder
    {
        return GameTableModel::query()->whereNotIn('status', [TableStatus::Cancelled->value, TableStatus::Draft->value]);
    }

    public static function isPlayer(Participant $participant): bool
    {
        return $participant->status === ParticipantStatus::Confirmed
            && $participant->role === ParticipantRole::Player;
    }

    /** A player the event names by their address: the rule of a table's own survey */
    public static function isNamedGuest(Participant $participant): bool
    {
        return self::isPlayer($participant) && TableSurveySubject::isReachableGuest($participant);
    }

    /**
     * The ones among these registrations that an event names by their address right now, by when their
     * table starts: the first of a person is the one that goes on counting, and a table already played
     * is less likely to be cancelled than one still to come.
     *
     * @param  list<string>  $participantIds
     * @return list<ErasedEventGuestDTO>
     */
    public function guestsAmong(array $participantIds): array
    {
        /** @var array<string, list<Participant>> $guests by their table */
        $guests = [];
        $named = array_filter(
            $this->participants->getByIds(array_map(static fn (string $id): ParticipantId => new ParticipantId($id), $participantIds)),
            self::isNamedGuest(...),
        );
        foreach ($named as $guest) {
            $guests[$guest->gameTableId->value][] = $guest;
        }

        /** @var array<string, string> $events */
        $events = self::tables()
            ->whereIn('id', array_keys($guests))
            ->whereNotNull('event_id')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->pluck('event_id', 'id')
            ->all();

        $erased = [];
        foreach ($events as $tableId => $eventId) {
            foreach ($guests[$tableId] ?? [] as $guest) {
                $erased[] = new ErasedEventGuestDTO($guest->id->value, $eventId, (string) $guest->email);
            }
        }

        return $erased;
    }
}
