<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Support;

use Closure;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;

/**
 * Where a table or campaign is played, in the panel as on the web: the location in person, the
 * link online and at least one of the two when hybrid or without a format (TableFormat decides).
 */
final class PlaceRequirement
{
    /**
     * @return Closure(Get, ?Model): bool
     */
    public static function location(): Closure
    {
        return static function (Get $get, ?Model $record): bool {
            $url = $get('online_url');
            $format = self::format($get('table_format'));

            return TableFormat::needsLocation($format, is_string($url) ? $url : null) && ! self::alreadyMissing($format, $record);
        };
    }

    /**
     * @return Closure(Get, ?Model): bool
     */
    public static function onlineUrl(): Closure
    {
        return static function (Get $get, ?Model $record): bool {
            $format = self::format($get('table_format'));

            return TableFormat::needsOnlineUrl($format) && ! self::alreadyMissing($format, $record);
        };
    }

    private static function alreadyMissing(?TableFormat $format, ?Model $record): bool
    {
        return ($record instanceof GameTableModel || $record instanceof CampaignModel)
            && TableFormat::placeAlreadyMissing($format, $record->table_format, $record->online_url, $record->location);
    }

    private static function format(mixed $state): ?TableFormat
    {
        return $state instanceof TableFormat ? $state : TableFormat::tryFrom(is_string($state) ? $state : '');
    }
}
