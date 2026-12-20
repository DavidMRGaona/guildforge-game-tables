<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Application\Services\TimezoneServiceInterface;

/**
 * The table the panel's preview shows (game-tables#376): a made-up one a week from today at 18:00
 * in the display time zone, never a real table or person.
 */
final readonly class ParticipantMailSample
{
    public const string TABLE_ID = '00000000-0000-7000-8000-000000000376';

    public const string CAMPAIGN_ID = '00000000-0000-7000-8000-000000000377';

    public const string SLUG = 'ejemplo';

    public const string CANCELLATION_TOKEN = 'ejemplo';

    private function __construct(
        public string $name,
        public string $table,
        public string $campaign,
        public string $date,
        public string $location,
        public string $reason,
    ) {}

    public static function make(): self
    {
        $timezone = app(TimezoneServiceInterface::class);
        $day = $timezone->today()->modify('+7 days')->format('Y-m-d');

        return new self(
            name: __('game-tables::emails.editable.sample.name'),
            table: __('game-tables::emails.editable.sample.table'),
            campaign: __('game-tables::emails.editable.sample.campaign'),
            date: $timezone->format($timezone->fromDisplayWallTime($day.' 18:00')),
            location: __('game-tables::emails.editable.sample.location'),
            reason: __('game-tables::emails.editable.sample.reason'),
        );
    }
}
