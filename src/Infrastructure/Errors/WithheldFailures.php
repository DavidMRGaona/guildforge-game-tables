<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Errors;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Modules\GameTables\Domain\Exceptions\WithheldFailureException;
use Throwable;

/**
 * The only way this module reports a failure it has caught (game-tables#425). It still reaches the log and
 * the core's «Errores» page, but never with the names and addresses its message may carry.
 */
final class WithheldFailures
{
    /**
     * @param  string  $what  What could not be done: a fixed text, never a value
     * @param  array<string, string>  $ids  Ids only, by name
     */
    public static function report(Throwable $cause, string $what, array $ids): void
    {
        // Asked about the cause: what is not an error of the server does not become one here
        if (app(ExceptionHandler::class)->shouldReport($cause)) {
            report(WithheldFailureException::from($cause, $what, $ids));
        }
    }
}
