<?php

declare(strict_types=1);

namespace Modules\GameTables\Jobs;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Domain\Events\ParticipantCancelled;
use Modules\GameTables\Domain\Events\ParticipantPromotedFromWaitingList;
use Modules\GameTables\Domain\Exceptions\SeatsNotReleasedException;
use Throwable;

/**
 * What has to be told of a seat released while its account was being erased (game-tables#418), once that
 * is final. Its events carry ids only, so nobody erased meanwhile is named.
 */
final class TellOfReleasedSeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  list<ParticipantCancelled|ParticipantPromotedFromWaitingList>  $events
     */
    public function __construct(
        private readonly string $participantId,
        private readonly array $events,
    ) {}

    /**
     * Nothing if the transaction is undone. One that cannot be queued is logged and goes no further:
     * the erasure is done, and must not look as if it had failed.
     *
     * @param  list<ParticipantCancelled|ParticipantPromotedFromWaitingList>  $events
     */
    public static function afterCommit(string $participantId, array $events): void
    {
        if ($events === []) {
            return;
        }

        DB::afterCommit(static function () use ($participantId, $events): void {
            try {
                app(Dispatcher::class)->dispatch(new self($participantId, $events));
            } catch (Throwable $exception) {
                Log::error('A released seat could not be told of', ['participant_id' => $participantId, 'exception' => $exception::class]);
            }
        });
    }

    public function handle(): void
    {
        try {
            // Everybody or nobody, so trying again tells nobody twice
            DB::transaction(function (): void {
                foreach ($this->events as $event) {
                    event($event);
                }
            });
        } catch (Throwable $exception) {
            // By its class only, as anything that fails here may carry a name or an address
            Log::warning('A released seat could not be told of yet', ['participant_id' => $this->participantId, 'exception' => $exception::class]);

            throw SeatsNotReleasedException::notTold($this->participantId);
        }
    }
}
