<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Application\EventParticipants\DTOs\ErasedEventGuestDTO;
use App\Application\EventParticipants\Services\ErasedEventGuestsInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\EventParticipants\EventTableSeats;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;

/**
 * Takes the person out of registrations, their history and directors' records, leaving the rows:
 * seats, statuses, places in the waiting list and who directs what do not change. The one place
 * that does it, for an erasure somebody asked for and for the guests' retention period alike.
 *
 * The notices of other people that name a participant go with their data (NamedParticipants), so every
 * caller runs in a transaction. And every caller but the one of the leftovers, which writes on nothing
 * else, holds the campaigns and tables first (ActivityLocks, or the table's own lock).
 *
 * Query updates on purpose: nothing listens to these columns, and the rows stop naming anybody even
 * if a listener would fail.
 */
final readonly class PersonalDataEraser
{
    /**
     * What whoever organizes a table or campaign writes for its players, and may well be theirs: a
     * phone, an address, the link to their own room. Emptied with their data, also before it is played.
     */
    public const array ORGANIZER_TEXTS = ['participant_information', 'online_url'];

    public function __construct(
        private NamedParticipants $named,
        private EventTableSeats $eventSeats,
        private ErasedEventGuestsInterface $erasedGuests,
    ) {}

    /**
     * Registrations of an account: they stay tied to it, since the core makes it anonymous.
     */
    public function eraseRegistrationsOf(string $userId): void
    {
        /** @var list<string> $ids */
        $ids = ParticipantModel::query()->where('user_id', $userId)->pluck('id')->all();
        $this->eraseRows(ParticipantModel::query()->whereKey($ids));
        ParticipantStatusLogModel::query()->where('participant_user_id', $userId)->whereNotNull('reason')->update(['reason' => null]);
        $this->named->forget($ids);
    }

    /**
     * Whoever withdraws places in the same erasure does it before: one about to go would be taken for
     * the one that counts in its event.
     *
     * @param  Builder<ParticipantModel>  $guests  registrations without an account
     */
    public function eraseGuests(Builder $guests): int
    {
        // Read first: the update takes away what the query finds them by
        $ids = (clone $guests)->whereNull('user_id')->pluck('id');
        $erased = 0;
        $inEvents = [];

        foreach ($ids->chunk(500) as $chunk) {
            $inEvents = [...$inEvents, ...$this->guestsOfEvents(array_values($chunk->all()))];
            $this->eraseHistory(ParticipantStatusLogModel::query()->whereIn('participant_id', $chunk->all()));
            $erased += $this->eraseRows(ParticipantModel::query()->whereKey($chunk->all()));
        }

        $this->named->forget(array_values($ids->all()));
        $this->markCountedElsewhere($inEvents);

        return $erased;
    }

    /**
     * The guests an event counts by the address these rows are about to lose. Never one erased before:
     * what it counts for was settled then.
     *
     * @param  list<string>  $ids
     * @return list<ErasedEventGuestDTO>
     */
    private function guestsOfEvents(array $ids): array
    {
        return $this->eventSeats->guestsAmong(array_values(
            ParticipantModel::query()->whereKey($ids)->whereNull('anonymized_at')->pluck('id')->all(),
        ));
    }

    /**
     * Without their address, somebody at three tables of an event would count as three people
     * (core#1281). Asked with every row emptied, or each would find another one still named.
     *
     * @param  list<ErasedEventGuestDTO>  $guests
     */
    private function markCountedElsewhere(array $guests): void
    {
        if ($guests === []) {
            return;
        }

        foreach (array_chunk($this->erasedGuests->countedAlready($guests), 500) as $chunk) {
            ParticipantModel::query()->whereKey($chunk)->update(['counted_elsewhere' => true]);
        }
    }

    /**
     * @param  Builder<ParticipantStatusLogModel>  $history  of guests; rows of accounts are left alone
     */
    public function eraseHistory(Builder $history): int
    {
        return $history->whereNull('participant_user_id')
            ->whereNotNull('guest_name')
            ->where(fn (Builder $named): Builder => $named->where('guest_name', '<>', $this->guestName())->orWhereNotNull('reason'))
            ->update(['guest_name' => $this->guestName(), 'reason' => null]);
    }

    /**
     * @param  Builder<GameMasterModel>  $directors  with no account
     */
    public function eraseExternalDirectors(Builder $directors): int
    {
        // Read first: the update takes away what the query finds them by
        $ids = array_values($directors->whereNull('user_id')->pluck('id')->all());
        $erased = $this->eraseRows(GameMasterModel::query()->whereKey($ids));
        $this->eraseTextsLeftByDirectors($ids);

        return $erased;
    }

    public function eraseDirectorRecordsOf(string $userId): void
    {
        $ids = array_values(GameMasterModel::query()->where('user_id', $userId)->pluck('id')->all());

        $this->eraseRows(GameMasterModel::query()->whereKey($ids));
        $this->eraseTextsLeftByDirectors($ids);
    }

    /**
     * The records of one account that no longer exists, marked as one person who had one: their part is
     * counted once, and never as somebody without an account.
     *
     * @param  list<string>  $directorIds
     */
    public function eraseDirectorRecordsOfDeletedAccount(array $directorIds): void
    {
        GameMasterModel::query()
            ->whereKey($directorIds)
            ->whereNull('user_id')
            ->update(['deleted_account_key' => (string) Str::uuid()]);

        $this->eraseExternalDirectors(GameMasterModel::query()->whereKey($directorIds));
    }

    /**
     * The texts of what these directors, erased already, directed with nobody else. Another one
     * erased before counts as nobody: with the last of them gone, the text belongs to no one left.
     *
     * Through the base query: no notice, log or search document follows, and the last change, which
     * the retention period may count from, stays.
     *
     * @param  list<string>  $directorIds
     */
    private function eraseTextsLeftByDirectors(array $directorIds): void
    {
        $erased = static fn (Builder $director): Builder => $director->whereIn('gametables_game_masters.id', $directorIds);
        $somebody = static fn (Builder $director): Builder => $director->whereNull('gametables_game_masters.anonymized_at');
        $blank = array_fill_keys(self::ORGANIZER_TEXTS, null);

        CampaignModel::query()
            ->whereHas('gameMasters', $erased)
            ->whereDoesntHave('gameMasters', $somebody)
            ->toBase()
            ->update($blank);

        GameTableModel::query()
            ->withDirector($erased)
            ->whereNot(static fn (Builder $table): Builder => $table->withDirector($somebody))
            ->toBase()
            ->update($blank);
    }

    /**
     * Personal data written on a row after it was erased, by a save that got past every guard. The
     * day it was erased does not change, and rows that are clean are not touched.
     */
    public function eraseLeftovers(): int
    {
        /** @var list<string> $participants */
        $participants = ParticipantModel::query()
            ->whereNotNull('anonymized_at')
            ->where(fn (Builder $any): Builder => $any
                ->where(fn (Builder $guest): Builder => $guest->whereNull('user_id')->where($this->writtenAgain($this->blank(ParticipantModel::query(), false))))
                ->orWhere(fn (Builder $own): Builder => $own->whereNotNull('user_id')->where($this->writtenAgain($this->blank(ParticipantModel::query(), true)))))
            ->pluck('id')
            ->all();

        // The directors before the registrations, as an erasure somebody asked for
        $erased = $this->eraseWrittenAgain(GameMasterModel::query())
            + $this->eraseWrittenAgain(ParticipantModel::query())
            + $this->eraseHistory(ParticipantStatusLogModel::query()
                ->whereIn('participant_id', ParticipantModel::query()->whereNotNull('anonymized_at')->select('id')));
        // With their name back on the row, a notice may have taken it
        $this->named->forget($participants);

        return $erased;
    }

    /**
     * What stands where a name was. Stored, so every page, list and search shows it without knowing.
     */
    public function guestName(): string
    {
        return __('game-tables::personal_data.guest');
    }

    /**
     * Erases the rows and dates it. One erased before keeps its day, and is not written at all unless
     * somebody's data is on it again: erasing twice changes nothing.
     *
     * @param  Builder<ParticipantModel>|Builder<GameMasterModel>  $rows
     */
    private function eraseRows(Builder $rows): int
    {
        $erased = $this->eraseWrittenAgain(clone $rows);

        foreach ([true, false] as $ofAccounts) {
            $erased += (clone $rows)
                ->whereNull('anonymized_at')
                ->where('user_id', $ofAccounts ? '<>' : '=', null)
                ->update([...$this->blank($rows, $ofAccounts), 'anonymized_at' => Carbon::now()]);
        }

        return $erased;
    }

    /**
     * @param  Builder<ParticipantModel>|Builder<GameMasterModel>  $rows
     */
    private function eraseWrittenAgain(Builder $rows): int
    {
        $erased = 0;

        foreach ([true, false] as $ofAccounts) {
            $blank = $this->blank($rows, $ofAccounts);
            $erased += (clone $rows)
                ->whereNotNull('anonymized_at')
                ->where('user_id', $ofAccounts ? '<>' : '=', null)
                ->where($this->writtenAgain($blank))
                ->update($blank);
        }

        return $erased;
    }

    /**
     * That a row erased before holds somebody's data again.
     *
     * @param  array<string, string|null>  $blank  what it should hold
     * @return Closure(Builder<covariant ParticipantModel|GameMasterModel>): void
     */
    private function writtenAgain(array $blank): Closure
    {
        return static function (Builder $written) use ($blank): void {
            foreach ($blank as $column => $value) {
                $value === null
                    ? $written->orWhereNotNull($column)
                    : $written->orWhereNull($column)->orWhere($column, '<>', $value);
            }
        };
    }

    /**
     * What an erased row holds. Without an account never without a name: a form drops the directors
     * that have neither.
     *
     * @param  Builder<ParticipantModel>|Builder<GameMasterModel>  $rows
     * @return array<string, string|null>
     */
    private function blank(Builder $rows, bool $ofAccounts): array
    {
        $blank = array_fill_keys($rows->getModel()::personalColumns(), null);

        return $ofAccounts ? $blank : [...$blank, 'first_name' => $this->guestName()];
    }
}
