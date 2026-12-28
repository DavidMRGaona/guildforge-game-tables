<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;

/**
 * One director per person (game-tables#450). Somebody may have two records on the same table or campaign,
 * one as main director and another as co-director: whoever reads the direction gets one of them, with
 * what both say. It is worked out when read, and nothing about it is ever stored.
 *
 * They are the same person when both records are of one account, there or deleted for good, or, without
 * an account, when both have the same address. Never by the name, which two people may share.
 */
final class DirectorsByPerson
{
    /**
     * @param  iterable<GameMasterModel>  $records  those that count: whoever is left out with one record may be there with another
     * @return list<GameMasterModel> each in the place of their highest record
     */
    public static function of(iterable $records): array
    {
        $people = [];

        foreach (iterator_to_array($records, preserve_keys: false) as $position => $record) {
            $people[self::personOf($record) ?? 'record:'.$record->id][$position] = $record;
        }

        $directors = [];

        foreach ($people as $theirs) {
            $highest = array_find_key($theirs, self::isMain(...)) ?? array_key_first($theirs);
            $directors[$highest] = count($theirs) === 1 ? $theirs[$highest] : self::joined($theirs[$highest], $theirs);
        }

        ksort($directors);

        return array_values($directors);
    }

    private static function personOf(GameMasterModel $record): ?string
    {
        if ($record->user_id !== null) {
            return 'account:'.$record->user_id;
        }

        if ($record->deleted_account_key !== null) {
            return 'deleted:'.$record->deleted_account_key;
        }

        $address = mb_strtolower(trim((string) $record->email));

        return $address !== '' ? 'address:'.$address : null;
    }

    private static function isMain(GameMasterModel $record): bool
    {
        return $record->role === GameMasterRole::Main;
    }

    /**
     * The highest role, a mail if either record wants it, and the name only if every record shows it.
     *
     * Whoever counts people reads neither column: nothing read is a name not shown and a mail not wanted.
     *
     * With the name hidden it is the record that hides it: the id of the one that shows it goes next to the
     * name on other pages. So may a title, which is left out when the records do not agree.
     *
     * @param  non-empty-array<int, GameMasterModel>  $records
     */
    private static function joined(GameMasterModel $highest, array $records): GameMasterModel
    {
        $hides = static fn (GameMasterModel $record): bool => ! $record->is_name_public;
        $wantsNoMail = static fn (GameMasterModel $record): bool => ! $record->notify_by_email;
        $hiding = array_find($records, $hides);
        $theyDisagree = $hiding !== null && ! array_all($records, $hides);

        $director = clone ($theyDisagree ? $hiding : $highest);
        $director->role = $highest->role;
        $director->custom_title = $theyDisagree ? null : $highest->custom_title;
        $director->notify_by_email = ! array_all($records, $wantsNoMail);

        // As if read like this: saving it writes nothing
        return $director->syncOriginal();
    }
}
