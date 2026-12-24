<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PeriodActivities;

use App\Application\PeriodActivities\Contracts\PeriodActivitySourceInterface;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;

/**
 * The tables played on their own, for the association's activity report (core#1021). Those of a
 * campaign are told by CampaignSessionPeriodActivitySource.
 */
final readonly class TablePeriodActivitySource implements PeriodActivitySourceInterface
{
    /** Stored by consumers with every activity: never changes. */
    public const string TYPE = 'game-tables.table';

    public function __construct(
        private TablePeriodActivities $tables,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('game-tables::messages.period_activities.table_label');
    }

    public function activities(ActivityPeriod $period): array
    {
        return $this->tables->onTheirOwn($period);
    }
}
