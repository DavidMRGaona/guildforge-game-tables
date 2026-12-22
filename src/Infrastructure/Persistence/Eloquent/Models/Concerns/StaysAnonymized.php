<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A row whose personal data was erased never takes any again: a form opened before, or a sync that
 * read it before, would write the person back. The rest of what they save (status, order) goes on.
 *
 * @property Carbon|null $anonymized_at
 *
 * @phpstan-require-extends Model
 */
trait StaysAnonymized
{
    /**
     * The columns that hold personal data.
     *
     * @return list<string>
     */
    abstract public static function personalColumns(): array;

    protected static function bootStaysAnonymized(): void
    {
        static::saving(static function (self $model): void {
            $columns = [...self::personalColumns(), 'anonymized_at'];

            if (! $model->exists || ! $model->isDirty([...$columns, 'user_id'])) {
                return;
            }

            // The row as it is now, not as this instance read it: the erasure may have come in between.
            // Locked, so inside a transaction it cannot come before this save either.
            $stored = $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->toBase()->first($columns);

            if ($stored === null || $stored->anonymized_at === null) {
                return;
            }

            $sent = array_intersect_key($model->getDirty(), array_flip(self::personalColumns()));
            $model->setRawAttributes([...$model->getAttributes(), ...(array) $stored]);
            $model->syncOriginalAttributes($columns);

            if ($model->startsOver()) {
                $model->forceFill([...array_fill_keys($columns, null), ...$sent]);
            }
        });
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * Whether this save gives the row to somebody else, so its new data is not the erased person's.
     */
    protected function startsOver(): bool
    {
        return false;
    }
}
