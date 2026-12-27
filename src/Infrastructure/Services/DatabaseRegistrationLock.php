<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Application\Services\RegistrationLockInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * A row lock on the table or the campaign, held until the transaction ends (PostgreSQL). The table's
 * is FOR NO KEY UPDATE, the one an erasure holds already when it releases a seat (ActivityLocks): every
 * registration is made under it, so nobody relies on keeping out those who only point at the table.
 * SQLite has no row locks: it runs one write transaction at a time, but a transaction only takes
 * the write lock at its first write, so the reads before it are not serialised. That is enough for
 * the test suite, not a guarantee; the guarantee is PostgreSQL's row lock.
 */
final readonly class DatabaseRegistrationLock implements RegistrationLockInterface
{
    public function forTable(string $gameTableId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($gameTableId, $callback): mixed {
            GameTableModel::query()->whereKey($gameTableId)->lock('for no key update')->value('id');

            return $callback();
        });
    }

    public function forCampaign(string $campaignId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($campaignId, $callback): mixed {
            CampaignModel::query()->whereKey($campaignId)->lockForUpdate()->value('id');

            return $callback();
        });
    }

    public function forParticipant(string $participantId, Closure $callback): mixed
    {
        return $this->forTableOf(ParticipantModel::query()->whereKey($participantId)->value('game_table_id'), $callback);
    }

    public function forCancellationToken(string $token, Closure $callback): mixed
    {
        return $this->forTableOf(ParticipantModel::query()->where('cancellation_token', $token)->value('game_table_id'), $callback);
    }

    /**
     * Without a participant there is nothing to lock: the callback reports it as not found.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function forTableOf(mixed $gameTableId, Closure $callback): mixed
    {
        if (! is_string($gameTableId)) {
            return DB::transaction($callback);
        }

        return $this->forTable($gameTableId, $callback);
    }
}
