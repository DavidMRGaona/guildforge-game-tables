<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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

    /**
     * Registrations of an account: they stay tied to it, since the core makes it anonymous.
     */
    public function eraseRegistrationsOf(string $userId): void
    {
        ParticipantModel::query()->where('user_id', $userId)->update($this->blank(ParticipantModel::personalColumns()));
        ParticipantStatusLogModel::query()->where('participant_user_id', $userId)->update(['reason' => null]);
    }

    /**
     * @param  Builder<ParticipantModel>  $guests  registrations without an account
     */
    public function eraseGuests(Builder $guests): int
    {
        // Read first: the update takes away what the query finds them by
        $ids = (clone $guests)->whereNull('user_id')->pluck('id');
        $erased = 0;

        foreach ($ids->chunk(500) as $chunk) {
            $this->eraseHistory(ParticipantStatusLogModel::query()->whereIn('participant_id', $chunk->all()));
            $erased += ParticipantModel::query()
                ->whereKey($chunk->all())
                ->update(['first_name' => $this->guestName(), ...$this->blank(ParticipantModel::personalColumns(), except: 'first_name')]);
        }

        return $erased;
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

        // Never without a name: a form drops the directors that have neither an account nor a name
        $erased = GameMasterModel::query()
            ->whereKey($ids)
            ->update(['first_name' => $this->guestName(), ...$this->blank(GameMasterModel::personalColumns(), except: 'first_name')]);
        $this->eraseTextsLeftByDirectors($ids);

        return $erased;
    }

    public function eraseDirectorRecordsOf(string $userId): void
    {
        $ids = array_values(GameMasterModel::query()->where('user_id', $userId)->pluck('id')->all());

        GameMasterModel::query()->whereKey($ids)->update($this->blank(GameMasterModel::personalColumns()));
        $this->eraseTextsLeftByDirectors($ids);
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
        $found = 0;

        foreach ([ParticipantModel::class, GameMasterModel::class] as $model) {
            $columns = $model::personalColumns();
            $others = array_values(array_diff($columns, ['first_name']));
            $blank = array_fill_keys($columns, null);
            $written = static fn (Builder $row, array $names): Builder => $row->where(static function (Builder $any) use ($names): void {
                foreach ($names as $name) {
                    $any->orWhereNotNull($name);
                }
            });

            $found += $written($model::query()->whereNotNull('anonymized_at')->whereNotNull('user_id'), $columns)->update($blank);
            $found += $model::query()->whereNotNull('anonymized_at')->whereNull('user_id')
                ->where(fn (Builder $row): Builder => $row
                    ->whereNull('first_name')
                    ->orWhere('first_name', '<>', $this->guestName())
                    ->orWhere(fn (Builder $any): Builder => $written($any, $others)))
                ->update([...$blank, 'first_name' => $this->guestName()]);
        }

        return $found + $this->eraseHistory(ParticipantStatusLogModel::query()
            ->whereIn('participant_id', ParticipantModel::query()->whereNotNull('anonymized_at')->select('id')));
    }

    /**
     * What stands where a name was. Stored, so every page, list and search shows it without knowing.
     */
    public function guestName(): string
    {
        return __('game-tables::personal_data.guest');
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, Carbon|null>
     */
    private function blank(array $columns, ?string $except = null): array
    {
        return [
            ...array_fill_keys(array_values(array_diff($columns, [$except])), null),
            'anonymized_at' => Carbon::now(),
        ];
    }
}
