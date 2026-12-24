<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Application\Services\AccountPresenceInterface;

/**
 * `FOR NO KEY UPDATE`, as the core holds an account it erases: it keeps out a deactivation, an
 * anonymization or a restoration, and not the foreign keys that point to it. By id, so two changes with
 * several accounts never cross. SQLite has no row locks.
 */
final readonly class LockedAccountPresence implements AccountPresenceInterface
{
    public function holding(array $userIds, Closure $callback): mixed
    {
        return DB::transaction(static function () use ($userIds, $callback): mixed {
            $held = UserModel::query()
                ->withTrashed()
                ->whereKey(array_values(array_unique($userIds)))
                ->orderBy('id')
                ->lock('for no key update')
                ->get(['id', 'anonymized_at', 'deleted_at']);

            return $callback(array_values($held
                ->filter(static fn (UserModel $account): bool => $account->deleted_at === null && $account->anonymized_at === null)
                ->map(static fn (UserModel $account): string => (string) $account->id)
                ->all()));
        });
    }
}
