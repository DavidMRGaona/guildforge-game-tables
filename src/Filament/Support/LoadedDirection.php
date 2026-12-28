<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Support;

use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;

/**
 * The directors a form was filled with, kept as what saving it would write back, and whether that is still
 * what is stored (game-tables#452, #458). Only what the save writes counts: telling somebody that the
 * directors have changed when their form would undo nothing is worse than saying nothing.
 *
 * - The record's own directors: who they are, in what order and what their rows send.
 * - The ones a table takes from its campaign: only whether they are left out of it, and the visibility of
 *   the name of the ones a played session keeps. The campaign changing hands is no change to the table.
 *
 * @phpstan-type Loaded array{own: list<array{id: string, user_id: string|null, written: string, erased: bool}>, campaign: array<string, array{excluded: bool, name_public: bool|null}>}
 */
final readonly class LoadedDirection
{
    /** What the row of any director sends */
    private const array WRITTEN = ['user_id', 'role', 'custom_title', 'notify_by_email', 'is_name_public', 'notes'];

    /** And only the one of somebody without an account: with one, these fields are hidden */
    private const array WRITTEN_WITHOUT_ACCOUNT = ['first_name', 'last_name', 'email', 'phone'];

    /**
     * The row of a director in the form of a campaign or a table.
     *
     * @return array<string, mixed>
     */
    public static function row(GameMasterModel $director): array
    {
        return [
            'id' => $director->id,
            'gm_type' => $director->user_id !== null ? 'user' : 'external',
            'user_id' => $director->user_id,
            'first_name' => $director->first_name,
            'last_name' => $director->last_name,
            'email' => $director->email,
            'phone' => $director->phone,
            'role' => $director->role->value,
            'custom_title' => $director->custom_title,
            'notify_by_email' => $director->notify_by_email,
            'is_name_public' => $director->is_name_public,
            'notes' => $director->notes,
            'is_anonymized' => $director->isAnonymized(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows  as the form is filled with them
     * @return Loaded
     */
    public static function of(array $rows): array
    {
        $loaded = ['own' => [], 'campaign' => []];

        foreach ($rows as $row) {
            $id = self::text($row['id'] ?? null) ?? '';

            if (! empty($row['is_inherited'])) {
                $loaded['campaign'][$id] = self::fromTheCampaign($row);

                continue;
            }

            $userId = self::text($row['user_id'] ?? null);
            $fields = $userId === null ? [...self::WRITTEN, ...self::WRITTEN_WITHOUT_ACCOUNT] : self::WRITTEN;
            $loaded['own'][] = [
                'id' => $id,
                'user_id' => $userId,
                'written' => hash('sha256', json_encode(array_intersect_key($row, array_flip($fields)), JSON_THROW_ON_ERROR)),
                'erased' => ! empty($row['is_anonymized']),
            ];
        }

        return $loaded;
    }

    /**
     * @param  Loaded|null  $loaded  null when the form does not know: opened before this was kept
     * @param  Loaded  $now
     * @param  array<array<string, mixed>>  $onTheForm  the rows about to be saved
     */
    public static function hasChanged(?array $loaded, array $now, array $onTheForm): bool
    {
        return $loaded === null
            || self::ownHaveChanged($loaded['own'], $now['own'])
            || self::campaignOnesHaveChanged($loaded['campaign'], $now['campaign'], $onTheForm);
    }

    /**
     * Somebody whose data was erased meanwhile never takes it back, whatever an old form sends (StaysAnonymized).
     *
     * @param  list<array{id: string, user_id: string|null, written: string, erased: bool}>  $loaded
     * @param  list<array{id: string, user_id: string|null, written: string, erased: bool}>  $now
     */
    private static function ownHaveChanged(array $loaded, array $now): bool
    {
        if (array_column($loaded, 'id') !== array_column($now, 'id')) {
            return true;
        }

        return array_any($now, static function (array $is, int $place) use ($loaded): bool {
            $was = $loaded[$place];
            $erasedMeanwhile = $is['erased'] && ! $was['erased'];

            return $is['user_id'] !== $was['user_id'] || ($is['written'] !== $was['written'] && ! $erasedMeanwhile);
        });
    }

    /**
     * One who no longer comes from the campaign is passed over by the save, unless something was changed on
     * their row: that would be lost without a word.
     *
     * @param  array<string, array{excluded: bool, name_public: bool|null}>  $loaded
     * @param  array<string, array{excluded: bool, name_public: bool|null}>  $now
     * @param  array<array<string, mixed>>  $onTheForm
     */
    private static function campaignOnesHaveChanged(array $loaded, array $now, array $onTheForm): bool
    {
        $sent = [];
        foreach ($onTheForm as $row) {
            if (! empty($row['is_inherited'])) {
                $sent[self::text($row['id'] ?? null) ?? ''] = self::fromTheCampaign($row);
            }
        }

        return array_any($loaded, static function (array $was, string $id) use ($now, $sent): bool {
            $is = $now[$id] ?? $sent[$id] ?? $was;

            return $is['excluded'] !== $was['excluded']
                // Only the ones the form knew the session keeps send it
                || ($was['name_public'] !== null && $is['name_public'] !== $was['name_public']);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{excluded: bool, name_public: bool|null}
     */
    private static function fromTheCampaign(array $row): array
    {
        return [
            'excluded' => ! empty($row['excluded']),
            'name_public' => empty($row['is_kept']) ? null : ! empty($row['is_name_public']),
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
