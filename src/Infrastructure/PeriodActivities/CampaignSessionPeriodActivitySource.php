<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PeriodActivities;

use App\Application\PeriodActivities\Contracts\PeriodActivitySourceInterface;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;

/**
 * Each session of a campaign, with the campaign when it is published, for the association's activity
 * report (core#1021).
 */
final readonly class CampaignSessionPeriodActivitySource implements PeriodActivitySourceInterface
{
    /** Stored by consumers with every activity: never changes. */
    public const string TYPE = 'game-tables.campaign_session';

    public function __construct(
        private TablePeriodActivities $tables,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('game-tables::messages.period_activities.campaign_session_label');
    }

    public function activities(ActivityPeriod $period): array
    {
        return $this->tables->campaignSessions($period);
    }
}
