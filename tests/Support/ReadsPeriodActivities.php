<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Support;

use App\Application\PeriodActivities\Contracts\PeriodActivitySourceInterface;
use App\Application\PeriodActivities\DTOs\ActivityPeopleDTO;
use App\Application\PeriodActivities\DTOs\PeriodActivityDTO;
use App\Application\PeriodActivities\DTOs\PeriodActivitySourceResultDTO;
use App\Application\PeriodActivities\Services\PeriodActivitiesInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Time\StorageTimezoneResolver;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Tests\Support\Time\UsesUtcStorage;

/**
 * What a source of period activities tells about 2026, asked directly or through the core's reader.
 */
trait ReadsPeriodActivities
{
    use UsesUtcStorage;

    abstract protected function periodActivitySource(): PeriodActivitySourceInterface;

    /** The only activity the source has in 2026 */
    private function only(): PeriodActivityDTO
    {
        $activities = $this->periodActivitySource()->activities($this->year());
        $this->assertCount(1, $activities);

        return $activities[0];
    }

    /** What a consumer gets, once the core has looked every account up again */
    private function readByTheCore(): PeriodActivitySourceResultDTO
    {
        $result = $this->app->make(PeriodActivitiesInterface::class)->activities($this->year())->find($this->periodActivitySource()->type());
        $this->assertNotNull($result);

        return $result;
    }

    private function onlyReadByTheCore(): PeriodActivityDTO
    {
        $result = $this->readByTheCore();
        $this->assertTrue($result->isRead());
        $this->assertCount(1, $result->activities);

        return $result->activities[0];
    }

    /**
     * @param  list<UserModel>  $accounts
     */
    private function assertPeople(array $accounts, int $guests, ?ActivityPeopleDTO $people, int $unidentified = 0): void
    {
        $this->assertNotNull($people);
        $this->assertEqualsCanonicalizing(array_map(static fn (UserModel $account): string => (string) $account->id, $accounts), $people->userIds);
        $this->assertSame([$guests, $unidentified], [$people->guests, $people->unidentified]);
    }

    /**
     * No query of the source may name a column that holds somebody's data, nor ask for every column,
     * and accounts are not looked up at all. The source must have people in 2026 to read.
     */
    private function assertReadsNobodysData(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->assertNotSame([], $this->periodActivitySource()->activities($this->year()));
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
        }

        $all = implode("\n", $queries);
        $this->assertStringContainsString('"gametables_participants"', $all);
        $this->assertStringContainsString('"gametables_game_masters"', $all);
        $this->assertStringNotContainsString('*', $all);
        $this->assertStringNotContainsString('"users"', $all);

        foreach ([...ParticipantModel::personalColumns(), ...GameMasterModel::personalColumns()] as $column) {
            $this->assertStringNotContainsString('"'.$column.'"', $all);
        }
    }

    private function year(): ActivityPeriod
    {
        return new ActivityPeriod($this->at('2026-01-01 00:00'), $this->at('2027-01-01 00:00'));
    }

    private function at(string $wallTime): DateTimeImmutable
    {
        return $this->app->make(TimezoneServiceInterface::class)->fromDisplayWallTime($wallTime);
    }

    private function storeInMadrid(): void
    {
        $this->useUtcStorage();
        DB::table('settings')->where('key', StorageTimezoneResolver::SETTING_KEY)->update(['value' => 'Europe/Madrid']);
        (new StorageTimezoneResolver)->apply($this->app);
    }
}
