<?php

declare(strict_types=1);

namespace Modules\GameTables\Domain\Enums;

enum TableFormat: string
{
    case InPerson = 'in_person';
    case Online = 'online';
    case Hybrid = 'hybrid';

    /**
     * Where a table or campaign is played must be told: the location in person, the link online,
     * and at least one of the two when hybrid or, for a campaign saved before its format was
     * stored, without a format (the location is asked for while there is no link).
     */
    public static function needsLocation(?self $format, ?string $onlineUrl): bool
    {
        return $format === self::InPerson
            || ($format !== self::Online && ($onlineUrl === null || trim($onlineUrl) === ''));
    }

    public static function needsOnlineUrl(?self $format): bool
    {
        return $format === self::Online;
    }

    /**
     * Whether something stored lacks the place its format asks for, and keeps that format: its link may
     * have been emptied with the data of whoever wrote it. Saving anything else of it asks for no new one.
     */
    public static function placeAlreadyMissing(?self $format, ?self $storedFormat, ?string $storedOnlineUrl, ?string $storedLocation): bool
    {
        if ($format !== $storedFormat || trim((string) $storedOnlineUrl) !== '') {
            return false;
        }

        return $format === self::Online || ($format === self::Hybrid && trim((string) $storedLocation) === '');
    }

    public function label(): string
    {
        return match ($this) {
            self::InPerson => __('game-tables::messages.enums.table_format.in_person'),
            self::Online => __('game-tables::messages.enums.table_format.online'),
            self::Hybrid => __('game-tables::messages.enums.table_format.hybrid'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::InPerson => 'heroicon-o-user-group',
            self::Online => 'heroicon-o-computer-desktop',
            self::Hybrid => 'heroicon-o-arrows-right-left',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::InPerson => 'success',
            self::Online => 'info',
            self::Hybrid => 'warning',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
