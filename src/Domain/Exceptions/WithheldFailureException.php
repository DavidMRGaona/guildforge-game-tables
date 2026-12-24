<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Something that failed after the change it followed was already saved, told without its cause's message
 * (game-tables#425): that of a query carries the values it was writing, and that of a mail server the
 * address. It says what was being done, the ids and the class and code of the cause, which it does not
 * keep as its previous exception, since the log writes those too.
 */
final class WithheldFailureException extends RuntimeException
{
    /**
     * @param  string  $what  What could not be done: a fixed text, never a value
     * @param  array<string, string>  $ids  Ids only, by name
     */
    public static function from(Throwable $cause, string $what, array $ids): self
    {
        $about = implode(', ', array_map(static fn (string $name, string $id): string => $name.' '.$id, array_keys($ids), $ids));

        $failure = new self($what.($about === '' ? '' : " ({$about})").': '.self::className($cause).self::code($cause));
        [$failure->file, $failure->line] = self::ownFrame($cause);

        return $failure;
    }

    /** An anonymous class is named after the path of its file: only what comes before it */
    private static function className(Throwable $cause): string
    {
        return explode("\0", $cause::class)[0];
    }

    private static function code(Throwable $cause): string
    {
        // A string in the exceptions of a database (SQLSTATE), an integer in the others
        /** @var int|string $code */
        $code = $cause->getCode();

        return in_array($code, [0, '', '0'], true) ? '' : " [{$code}]";
    }

    /**
     * The line of the site's own code that failed, as the core's «Errores» page looks for it: there,
     * two faults reported from the same place stay apart.
     *
     * @return array{string, int}
     */
    private static function ownFrame(Throwable $cause): array
    {
        foreach ([['file' => $cause->getFile(), 'line' => $cause->getLine()], ...$cause->getTrace()] as $frame) {
            if (isset($frame['file'], $frame['line']) && ! str_contains($frame['file'], '/vendor/')) {
                return [$frame['file'], $frame['line']];
            }
        }

        return [$cause->getFile(), $cause->getLine()];
    }
}
