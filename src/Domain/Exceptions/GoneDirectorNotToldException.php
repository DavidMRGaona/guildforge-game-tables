<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Exceptions;

use RuntimeException;

/**
 * The staff could not be told that a director is gone, so the job runs again. Never why: what failed
 * may carry somebody's data, and the cause is logged by its class.
 */
final class GoneDirectorNotToldException extends RuntimeException
{
    public static function of(string $userId): self
    {
        return new self(sprintf('The staff could not be told of what the account %s directs.', $userId));
    }
}
