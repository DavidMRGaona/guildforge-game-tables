<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

use Closure;

/**
 * Whether the accounts a change is about are still there: neither deactivated nor anonymized. The
 * callback runs in a transaction that holds them, so nobody leaves or comes back until it ends.
 *
 * Whoever gives an account a place holds it here first, and so does whoever takes its places away:
 * either the release finds the new place, or the sign-up finds the account gone. Always taken before a
 * campaign or a table, as an erasure takes it, so two changes never wait for each other.
 */
interface AccountPresenceInterface
{
    /**
     * @template T
     *
     * @param  list<string>  $userIds
     * @param  Closure(list<string>): T  $callback  given the accounts that are there
     * @return T
     */
    public function holding(array $userIds, Closure $callback): mixed;
}
