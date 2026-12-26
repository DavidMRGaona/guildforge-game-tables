<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * How the module names an account. Its account name (`users.name`), usually the person's own full name,
 * is for the team alone and has to be asked for as such (forTheTeam); everybody else reads the public
 * name, and without one no name at all (game-tables#437, which replaces the fallback of game-tables#283).
 */
final class AccountPublicName
{
    /**
     * The public name, null without one: whoever asks decides what to say then.
     */
    public static function of(UserModel $account): ?string
    {
        return self::clean($account->display_name);
    }

    /**
     * How a list names somebody to whoever directs: the public name, or that they have none.
     */
    public static function labelOf(UserModel $account): string
    {
        // An anonymized account goes by the name the site gave it, which is nobody's
        return $account->anonymized_at !== null ? $account->name : self::label($account->display_name);
    }

    public static function label(?string $publicName): string
    {
        return self::clean($publicName) ?? (string) __('game-tables::messages.no_public_name');
    }

    /**
     * The labels of several accounts in one read, keyed by account id; unknown ids are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public static function labelsFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $labels = [];

        foreach (UserModel::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'name', 'display_name', 'anonymized_at']) as $account) {
            $labels[(string) $account->id] = self::labelOf($account);
        }

        return $labels;
    }

    /**
     * Only for the panel: the public name, or the account name when there is none.
     */
    public static function forTheTeam(UserModel $account): string
    {
        return PublicName::orAccountName($account->display_name, $account->name);
    }

    private static function clean(?string $publicName): ?string
    {
        return $publicName === null || PublicName::isMissing($publicName) ? null : trim($publicName);
    }
}
