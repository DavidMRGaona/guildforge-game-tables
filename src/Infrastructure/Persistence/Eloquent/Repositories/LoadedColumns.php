<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeInterface;
use WeakMap;

/**
 * The columns an entity had when it was read, so saving it writes only what its caller changed.
 * Writing the whole row would bring back whatever was taken out of it in between: a text emptied
 * when somebody's data was erased, or a row deleted with it.
 */
final class LoadedColumns
{
    /** @var WeakMap<object, array<string, mixed>>|null */
    private static ?WeakMap $loaded = null;

    /**
     * @param  array<string, mixed>  $columns
     */
    public static function remember(object $entity, array $columns): void
    {
        self::$loaded ??= new WeakMap;
        self::$loaded[$entity] = $columns;
    }

    /**
     * @param  array<string, mixed>  $columns  as the entity is now
     * @return array<string, mixed>|null null for an entity never read from the database: a new one
     */
    public static function changed(object $entity, array $columns): ?array
    {
        $loaded = self::$loaded[$entity] ?? null;

        if ($loaded === null) {
            return null;
        }

        return array_filter(
            $columns,
            static fn (mixed $value, string $column): bool => self::comparable($value) !== self::comparable($loaded[$column] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private static function comparable(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format('U.u') : $value;
    }
}
