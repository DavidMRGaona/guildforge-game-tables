<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Application\Services\TimezoneServiceInterface;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Throwable;

/**
 * Takes the names out of the guests and external directors of what ended before a moment. Each
 * table and each director on its own, so one that fails never stops the rest and is tried again on
 * the next run.
 */
final readonly class PastGuestAnonymizer
{
    private const int BATCH = 100;

    public function __construct(
        private PersonalDataEraser $eraser,
        private ActivityEnd $end,
        private TimezoneServiceInterface $timezone,
        private ActivityLocks $locks,
    ) {}

    /**
     * What somebody wrote again on rows erased before. No period counts for it: their day came already.
     *
     * @return bool false when it failed
     */
    public function eraseLeftovers(): bool
    {
        return $this->attempt([], $this->eraser->eraseLeftovers(...)) !== null;
    }

    /**
     * @return array{guests: int, directors: int, failed: int}
     */
    public function endedBefore(DateTimeImmutable $cutoff): array
    {
        $guests = 0;
        $directors = 0;
        $failed = 0;

        $this->tablesWithGuests($cutoff)->chunkById(self::BATCH, function (Collection $tables) use ($cutoff, &$guests, &$failed): void {
            foreach ($tables as $table) {
                $erased = $this->attempt(['game_table_id' => $table->id], fn (): int => $this->eraseGuestsOf($table->id, $cutoff));
                $erased === null ? $failed++ : $guests += $erased;
            }
        });

        $this->externalDirectors()->chunkById(self::BATCH, function (Collection $records) use ($cutoff, &$directors, &$failed): void {
            foreach ($records as $director) {
                $erased = $this->attempt(['game_master_id' => $director->id], fn (): int => $this->eraseDirector($director->id, $cutoff));
                $erased === null ? $failed++ : $directors += $erased;
            }
        });

        return ['guests' => $guests, 'directors' => $directors, 'failed' => $failed];
    }

    /**
     * Only a first cut, in terms every database understands: the exact end is worked out per table.
     *
     * @return Builder<GameTableModel>
     */
    private function tablesWithGuests(DateTimeImmutable $cutoff): Builder
    {
        $before = $this->timezone->toStorage($cutoff);

        return GameTableModel::query()
            ->select('id')
            ->where(fn (Builder $over): Builder => $over
                ->where('starts_at', '<', $before)
                ->orWhere(fn (Builder $cancelled): Builder => $cancelled
                    ->where('status', TableStatus::Cancelled->value)
                    ->where(fn (Builder $when): Builder => $when
                        ->where('cancelled_at', '<', $before)
                        ->orWhere(fn (Builder $old): Builder => $old->whereNull('cancelled_at')->where('updated_at', '<', $before)))))
            ->where(fn (Builder $named): Builder => $named
                ->whereIn('id', $this->guests($before)->select('game_table_id'))
                ->orWhereIn('id', $this->unlinkedHistory()->select('game_table_id')));
    }

    private function eraseGuestsOf(string $tableId, DateTimeImmutable $cutoff): int
    {
        // As every change to its registrations; read under the lock, it may have been put off meanwhile
        $table = GameTableModel::query()->whereKey($tableId)->lockForUpdate()->first();

        if (! $table instanceof GameTableModel || $this->end->ofTable($table) >= $cutoff) {
            return 0;
        }

        $erased = $this->eraser->eraseGuests($this->guests($this->timezone->toStorage($cutoff))->where('game_table_id', $tableId));
        $this->eraser->eraseHistory($this->unlinkedHistory()->where('game_table_id', $tableId));

        return $erased;
    }

    private function eraseDirector(string $directorId, DateTimeImmutable $cutoff): int
    {
        // What they direct before their record, as whoever edits a table takes them
        $this->locks->holdDirectedBy([$directorId]);
        $director = GameMasterModel::query()->whereKey($directorId)->lockForUpdate()->with(['gameTables', 'campaigns.gameTables'])->first();

        if (! $director instanceof GameMasterModel || $this->end->ofDirector($director) >= $cutoff) {
            return 0;
        }

        return $this->eraser->eraseExternalDirectors($this->externalDirectors()->whereKey($directorId));
    }

    /**
     * One that staff wrote down lately, at a table long over, waits its own period.
     *
     * @return Builder<ParticipantModel>
     */
    private function guests(DateTimeImmutable $writtenBefore): Builder
    {
        return ParticipantModel::query()
            ->whereNull('user_id')
            ->whereNull('anonymized_at')
            ->where(fn (Builder $written): Builder => $written->whereNull('created_at')->orWhere('created_at', '<', $writtenBefore));
    }

    /**
     * The history of registrations deleted before their name went with them.
     *
     * @return Builder<ParticipantStatusLogModel>
     */
    private function unlinkedHistory(): Builder
    {
        return ParticipantStatusLogModel::query()
            ->whereNull('participant_id')
            ->whereNull('participant_user_id')
            ->whereNotNull('guest_name')
            ->where(fn (Builder $named): Builder => $named->where('guest_name', '<>', $this->eraser->guestName())->orWhereNotNull('reason'));
    }

    /**
     * @return Builder<GameMasterModel>
     */
    private function externalDirectors(): Builder
    {
        return GameMasterModel::query()->whereNull('user_id')->whereNull('anonymized_at');
    }

    /**
     * @param  array<string, string>  $ids  for the log
     * @param  Closure(): int  $erase
     * @return int|null null when it failed
     */
    private function attempt(array $ids, Closure $erase): ?int
    {
        try {
            return DB::transaction($erase);
        } catch (Throwable $e) {
            // The class alone: a database error's message carries the values of the query
            Log::error('game-tables: past guests could not be anonymized', [...$ids, 'exception' => $e::class]);

            return null;
        }
    }
}
