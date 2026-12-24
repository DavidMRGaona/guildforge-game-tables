<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Exceptions;

use RuntimeException;

/**
 * Some place of an account that is gone could not be released, so its job runs again. It says whose and
 * how many, never why: what failed may carry somebody's data, and each cause is logged by its class.
 */
final class SeatsNotReleasedException extends RuntimeException
{
    public static function of(string $userId, int $failed): self
    {
        return new self(sprintf('%d places of the account %s could not be released.', $failed, $userId));
    }
}
