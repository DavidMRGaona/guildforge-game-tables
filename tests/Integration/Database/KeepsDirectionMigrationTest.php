<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\ModuleTestCase;

final class KeepsDirectionMigrationTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    /** The previous version knows nothing of kept rows, but does of whoever was left out */
    public function test_going_back_takes_the_kept_rows_away_and_leaves_the_exclusions(): void
    {
        $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_27_000001_add_keeps_direction_to_gametables_tables.php';
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));

        $service = $this->app->make(GameMasterServiceInterface::class);
        [$kept, $out, $own] = [$this->makeDirector(['first_name' => 'Ana']), $this->makeDirector(['first_name' => 'Eva']), $this->makeDirector(['first_name' => 'John'])];
        $campaign = $this->makeCampaign();
        $this->directCampaign($kept, $campaign);
        $this->directCampaign($out, $campaign);
        $played = $this->makeTable(['campaign_id' => $campaign->id, 'status' => 'completed']);
        $this->directTable($own, $played);
        $service->excludeFromTable($played->id, $out->id);
        $service->syncCampaignGameMasters($campaign->id, []);
        $this->assertEqualsCanonicalizing([$kept->id, $own->id], $played->refresh()->effective_game_masters->modelKeys());

        $migration->down();

        $this->assertFalse(Schema::hasColumn('gametables_tables', 'keeps_direction'));
        $rows = DB::table('gametables_table_gm')->where('game_table_id', $played->id)->get(['game_master_id', 'source', 'excluded']);
        $this->assertEqualsCanonicalizing(
            [[$out->id, 'inherited', true], [$own->id, 'local', false]],
            $rows->map(static fn (object $row): array => [$row->game_master_id, $row->source, (bool) $row->excluded])->all(),
        );

        $migration->up();

        $this->assertSame([$own->id], $played->refresh()->effective_game_masters->modelKeys());
    }
}
