<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeInterface;

/**
 * How the module's personal data sources write values: instants as ISO 8601 for the JSON file and
 * in the display zone for the readable page, and words instead of blanks and booleans.
 */
final readonly class ExportText
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    public function iso(?DateTimeInterface $instant): ?string
    {
        return $this->timezone->iso($instant);
    }

    public function when(?DateTimeInterface $instant): string
    {
        return $instant instanceof DateTimeInterface ? $this->timezone->format($instant) : $this->none();
    }

    public function text(?string $value): string
    {
        return $value === null || trim($value) === '' ? $this->none() : $value;
    }

    public function yesNo(bool $value): string
    {
        return __('game-tables::personal_data.values.'.($value ? 'yes' : 'no'));
    }

    /**
     * @param  list<string>  $values
     */
    public function join(array $values): string
    {
        return $values === [] ? $this->none() : implode(', ', $values);
    }

    /**
     * Label => value, without the fields that hold nothing: a page of blanks tells nobody anything.
     *
     * @param  array<string, string>  $fields  by the key of their label
     * @return array<string, string>
     */
    public function fields(array $fields): array
    {
        $labelled = [];

        foreach ($fields as $key => $value) {
            if ($value !== $this->none()) {
                $labelled[(string) __('game-tables::personal_data.fields.'.$key)] = $value;
            }
        }

        return $labelled;
    }

    private function none(): string
    {
        return __('game-tables::personal_data.values.none');
    }
}
