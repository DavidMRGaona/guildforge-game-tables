<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use WeakMap;

/**
 * An account deleted for good leaves its director's records behind: the foreign key only empties
 * `user_id`. They are erased and marked right then, while it is still known whose they were
 * (game-tables#421). Deactivating an account changes nothing.
 *
 * A failure goes up, so whoever deletes the account hears of it. Outside a transaction the account is
 * gone all the same, and its records stay as they were, without a mark.
 */
final class ForgetsDirectorsOfDeletedAccounts
{
    /** @var WeakMap<UserModel, list<string>>|null */
    private static ?WeakMap $recordsOfDeleted = null;

    public static function register(): void
    {
        // Read before: once the account is gone nothing tells its records from anybody else's
        UserModel::forceDeleting(static function (UserModel $user): void {
            /** @var list<string> $ids */
            $ids = GameMasterModel::query()->where('user_id', $user->id)->pluck('id')->all();
            self::$recordsOfDeleted ??= new WeakMap;
            self::$recordsOfDeleted[$user] = $ids;

            if ($ids !== []) {
                // The foreign key writes on the records as the account goes: the account and what they
                // direct, before them. Only of use when whoever deletes it runs in a transaction, and
                // only for what they direct: the rest of the account's foreign keys follow no order.
                // FOR UPDATE, which deleting the account needs
                UserModel::query()->withTrashed()->whereKey($user->id)->lockForUpdate()->value('id');
                app(ActivityLocks::class)->holdDirectedBy($ids);
            }
        });

        UserModel::forceDeleted(static function (UserModel $user): void {
            $ids = self::$recordsOfDeleted[$user] ?? [];
            unset(self::$recordsOfDeleted[$user]);

            if ($ids !== []) {
                DB::transaction(static function () use ($ids): void {
                    app(ActivityLocks::class)->holdDirectedBy($ids);
                    app(PersonalDataEraser::class)->eraseDirectorRecordsOfDeletedAccount($ids);
                });
            }
        });
    }
}
