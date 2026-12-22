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
            if (! $model->exists || $model->getRawOriginal('anonymized_at') === null || $model->startsOver()) {
                return;
            }

            foreach ([...self::personalColumns(), 'anonymized_at'] as $column) {
                $model->setAttribute($column, $model->getRawOriginal($column));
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
