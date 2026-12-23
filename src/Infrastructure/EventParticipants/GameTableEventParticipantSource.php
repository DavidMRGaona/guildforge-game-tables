<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\EventParticipants;

use App\Application\EventParticipants\Contracts\EventParticipantSourceInterface;
use App\Application\EventParticipants\DTOs\EventGuestDTO;
use App\Application\EventParticipants\DTOs\EventParticipantsDTO;
use DateTimeImmutable;
use Modules\GameTables\Domain\Entities\Participant;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Repositories\ParticipantRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Surveys\TableSurveySubject;

/**
 * Who took part in an event through its tables (core contract, core#1004): the players who confirmed
 * a seat, with an account or as guests whose email is confirmed (the rule of a table's own survey),
 * and whoever directs each table with an account (local game masters plus the campaign's not
 * excluded from the session). Cancelled and draft tables never took place. A fixed number of
 * queries, whatever the number of tables. Accounts go whatever their state: the core reader, which
 * joins every source, sorts out the ones nobody can reach. Guests with a seat and no address to write to,
 * erased or never right, go as a number (core#1173).
 */
final readonly class GameTableEventParticipantSource implements EventParticipantSourceInterface
{
    public function __construct(
        private ParticipantRepositoryInterface $participants,
    ) {}

    public function participantsOf(string $eventId): EventParticipantsDTO
    {
        $tables = GameTableModel::query()
            ->where('event_id', $eventId)
            ->whereNotIn('status', [TableStatus::Cancelled->value, TableStatus::Draft->value])
            ->with(['gameMasters', 'campaign.gameMasters'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        if ($tables->isEmpty()) {
            return new EventParticipantsDTO;
        }

        $players = array_values(array_filter(
            $this->participants->getByGameTables(array_values($tables->map(
                static fn (GameTableModel $table): GameTableId => new GameTableId($table->id),
            )->all())),
            static fn (Participant $participant): bool => $participant->status === ParticipantStatus::Confirmed
                && $participant->role === ParticipantRole::Player,
        ));

        $userIds = [];
        foreach ($players as $player) {
            if ($player->userId !== null) {
                $userIds[] = $player->userId;
            }
        }

        foreach ($tables as $table) {
            foreach ($table->loadedEffectiveGameMasters() as $gameMaster) {
                if ($gameMaster->user_id !== null) {
                    $userIds[] = (string) $gameMaster->user_id;
                }
            }
        }

        return new EventParticipantsDTO(
            userIds: array_values(array_unique($userIds)),
            guests: array_values(array_map(
                static fn (Participant $guest): EventGuestDTO => new EventGuestDTO(
                    reference: $guest->id->value,
                    displayName: TableSurveySubject::guestName($guest),
                    email: (string) $guest->email,
                ),
                array_filter($players, TableSurveySubject::isReachableGuest(...)),
            )),
            unidentified: count(array_filter($players, $this->isUnreachableGuest(...))),
        );
    }

    /**
     * A guest whose registration is vouched for and who cannot be written to: the organisation added
     * them with a mistyped address, or their data was erased once their retention period was over.
     * One who never followed the link sent to them is not one.
     */
    private function isUnreachableGuest(Participant $player): bool
    {
        return $player->userId === null
            && $player->emailConfirmedAt instanceof DateTimeImmutable
            && ! TableSurveySubject::isReachableGuest($player);
    }
}
