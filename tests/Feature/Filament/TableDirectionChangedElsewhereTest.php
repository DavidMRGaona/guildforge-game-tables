<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\EditGameTable;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The form of a table never undoes what changed in its directors while it was open, nor what its own last
 * save did, and it never complains about what it would not touch (game-tables#458).
 */
final class TableDirectionChangedElsewhereTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use InteractsWithModulePanel;

    private const array FORM = ['title' => 'Antes', 'location' => 'Local', 'experience_level' => 'none', 'character_creation' => 'any'];

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private CampaignModel $campaign;

    /** Without an account, and in charge of the campaign and of the loose table */
    private GameMasterModel $anna;

    private GameTableModel $table;

    private GameTableModel $session;

    private GameMasterServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([GameTableResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.game-tables', []);
        $this->service = $this->app->make(GameMasterServiceInterface::class);
        $this->anna = $this->makeDirector(['first_name' => 'Anna']);
        $this->campaign = $this->makeCampaign(['location' => 'Local']);
        $this->directCampaign($this->anna, $this->campaign);
        $this->table = $this->makeTable(self::FORM);
        $this->directTable($this->anna, $this->table);
        $this->session = $this->makeTable([...self::FORM, 'campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session']);
    }

    public function test_a_form_opened_before_saves_nothing_and_says_why(): void
    {
        $second = $this->open($this->table);
        $this->setDirector($this->open($this->table), ['first_name' => 'Ana'])->call('save')->assertHasNoFormErrors();

        $this->assertRefused($second, $this->table);
        $this->assertSame(['Ana'], $this->table->localGameMasters()->pluck('first_name')->all());

        $this->assertSaves($this->open($this->table), $this->table);
        $this->assertSame(['Ana'], $this->table->localGameMasters()->pluck('first_name')->all());
    }

    /**
     * @return iterable<string, array{Closure(self): void}>
     */
    public static function changesToItsOwn(): iterable
    {
        yield 'what their row sends' => [static function (self $test): void {
            $test->anna->update(['custom_title' => 'Narradora']);
        }];
        yield 'somebody joins' => [static function (self $test): void {
            $test->service->addToTable($test->table->id, ['first_name' => 'John', 'role' => 'co_gm'], 1);
        }];
        yield 'somebody leaves' => [static function (self $test): void {
            $test->service->removeFromTable($test->table->id, $test->anna->id);
        }];
    }

    /**
     * @param  Closure(self): void  $change
     */
    #[DataProvider('changesToItsOwn')]
    public function test_any_change_to_its_own_directors_counts(Closure $change): void
    {
        $form = $this->open($this->table);
        $change($this);

        $this->assertRefused($form, $this->table);
    }

    public function test_so_does_their_order(): void
    {
        $john = $this->service->addToTable($this->table->id, ['first_name' => 'John', 'role' => 'co_gm'], 1);
        $form = $this->open($this->table);
        $this->table->gameMasters()->updateExistingPivot($this->anna->id, ['sort_order' => 2]);

        $this->assertRefused($form, $this->table);
        $this->assertSame([$john->id, $this->anna->id], $this->table->localGameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_leaving_somebody_out_meanwhile_counts(): void
    {
        $form = $this->open($this->session);
        $this->service->excludeFromTable($this->session->id, $this->anna->id);

        $this->assertRefused($form, $this->session);
        $this->assertDirectedBy([], $this->session);
    }

    public function test_and_so_does_bringing_them_back(): void
    {
        $this->service->excludeFromTable($this->session->id, $this->anna->id);
        $form = $this->open($this->session);
        $this->service->includeInTable($this->session->id, $this->anna->id);

        $this->assertRefused($form, $this->session);
        $this->assertDirectedBy(['Anna'], $this->session);
    }

    /** The one thing the form writes about somebody a played session keeps, besides leaving them out */
    public function test_hiding_the_name_of_somebody_it_keeps_counts(): void
    {
        $this->session->update(['status' => 'completed']);
        $this->service->addToCampaign($this->campaign->id, ['first_name' => 'John', 'role' => 'co_gm'], 1);
        $form = $this->open($this->session);
        $this->anna->update(['is_name_public' => false]);

        $this->assertRefused($form, $this->session);
        $this->assertFalse($this->anna->refresh()->is_name_public);
    }

    /**
     * @return iterable<string, array{Closure(self): void, list<string>, 2?: string}>
     */
    public static function changesToTheCampaign(): iterable
    {
        $joins = static function (self $test): void {
            $test->service->addToCampaign($test->campaign->id, ['first_name' => 'John', 'role' => 'co_gm'], 1);
        };
        $changesHands = static function (self $test): void {
            $test->service->syncCampaignGameMasters($test->campaign->id, [['first_name' => 'John', 'role' => 'main']]);
        };

        yield 'somebody joins' => [$joins, ['Anna', 'John']];
        yield 'it changes hands' => [$changesHands, ['John']];
        yield 'the data of a director' => [static function (self $test): void {
            $test->anna->update(['phone' => '600000000', 'custom_title' => 'Narradora', 'is_name_public' => false]);
        }, ['Anna']];
        // The session stops following it at that moment
        yield 'somebody joins once it was played' => [$joins, ['Anna'], 'completed'];
        yield 'it changes hands once it was played' => [$changesHands, ['Anna'], 'completed'];
    }

    /**
     * The save would not touch any of it.
     *
     * @param  Closure(self): void  $change
     * @param  list<string>  $directors
     */
    #[DataProvider('changesToTheCampaign')]
    public function test_what_changes_in_the_campaign_does_not_count(Closure $change, array $directors, string $status = 'scheduled'): void
    {
        $this->session->update(['status' => $status]);
        $form = $this->open($this->session);
        $change($this);

        $this->assertSaves($form, $this->session);
        $this->assertDirectedBy($directors, $this->session);
        $this->assertSaves($form, $this->session);
        $this->assertDirectedBy($directors, $this->session);
    }

    /** Whoever takes the row in the campaign takes the exclusions too, and the old form has nothing to say about them */
    public function test_nor_does_correcting_there_somebody_who_was_left_out(): void
    {
        $this->service->excludeFromTable($this->session->id, $this->anna->id);
        $form = $this->open($this->session);
        $this->service->syncCampaignGameMasters($this->campaign->id, [['id' => $this->anna->id, 'first_name' => 'Ana', 'role' => 'main']]);

        $this->assertSaves($form, $this->session);
        $this->assertDirectedBy([], $this->session);
    }

    /** It would be lost without a word */
    public function test_leaving_out_somebody_who_no_longer_directs_the_campaign_is_refused(): void
    {
        $form = $this->setDirector($this->open($this->session), ['excluded' => true]);
        $this->service->syncCampaignGameMasters($this->campaign->id, [['id' => $this->anna->id, 'first_name' => 'Ana', 'role' => 'main']]);

        $this->assertRefused($form, $this->session);
    }

    /** With an account their row does not send it, and the director may be changing it from the site */
    public function test_the_phone_of_a_director_with_an_account_does_not_count(): void
    {
        $luis = $this->makeDirector(['user_id' => UserModel::factory()->create()->id, 'role' => 'co_gm']);
        $this->directTable($luis, $this->table);
        $form = $this->open($this->table);
        $luis->update(['phone' => '600000000']);

        $this->assertSaves($form, $this->table);
        $this->assertSame('600000000', $luis->refresh()->phone);
    }

    /** The record of the first one still exists, since they direct a campaign */
    public function test_saving_again_does_not_bring_back_whoever_was_replaced(): void
    {
        $luis = UserModel::factory()->create();
        $form = $this->setDirector($this->open($this->table), ['gm_type' => 'user', 'user_id' => (string) $luis->id]);

        $this->assertSavesThreeTimes($form);

        $this->assertSame([(string) $luis->id], $this->table->localGameMasters()->pluck('user_id')->all());
        $this->assertSame(2, GameMasterModel::query()->count());
    }

    public function test_saving_again_makes_no_new_record_of_somebody_corrected(): void
    {
        $this->campaign->gameMasters()->detach($this->anna->id);

        $this->assertSavesThreeTimes($this->setDirector($this->open($this->table), ['first_name' => 'Ana']));

        $this->assertSame(['Ana'], GameMasterModel::query()->pluck('first_name')->all());
    }

    public function test_nor_of_somebody_added(): void
    {
        $form = $this->open($this->table);
        $form->set('data.gameMasters', [...$form->get('data.gameMasters'), 'new' => ['id' => null, 'gm_type' => 'external', 'first_name' => 'John', 'role' => 'co_gm', 'notify_by_email' => true, 'is_name_public' => true]]);

        $this->assertSavesThreeTimes($form);

        $this->assertSame(['Anna', 'John'], $this->table->localGameMasters()->pluck('first_name')->all());
        $this->assertSame(2, GameMasterModel::query()->count());
    }

    public function test_leaving_somebody_out_can_be_saved_and_undone_from_the_same_page(): void
    {
        $form = $this->open($this->session);

        $this->assertSaves($this->setDirector($form, ['excluded' => true]), $this->session);
        $this->assertDirectedBy([], $this->session);
        $this->assertSaves($this->setDirector($form, ['excluded' => false]), $this->session);
        $this->assertDirectedBy(['Anna'], $this->session);
    }

    /** The buttons of the page refresh some of its fields, never the rows of the directors */
    public function test_refreshing_other_fields_does_not_make_an_old_form_current(): void
    {
        $form = $this->open($this->table);
        $this->anna->update(['custom_title' => 'Narradora']);

        $form->callAction('unpublish');

        $this->assertRefused($form, $this->table);
        $this->assertSame('Narradora', $this->anna->refresh()->custom_title);
    }

    /** Compared once it is held. Asking for the campaign too would cross whoever changes it and then its sessions */
    public function test_the_table_is_held_before_it_is_compared_and_its_campaign_never(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $form = $this->open($this->session)->fillForm(['title' => 'Después']);

        $steps = $this->stepsOf(static function () use ($form): void {
            $form->call('save')->assertHasNoFormErrors();
        });

        $this->assertSame('held gametables_tables', array_first($steps));
        $this->assertContains('read or written', $steps);
        $this->assertNotContains('held gametables_campaigns', $steps);
    }

    /**
     * @return list<string> what the work does with tables, campaigns and their directors, in order
     */
    private function stepsOf(Closure $work): array
    {
        $steps = [];
        DB::listen(static function (QueryExecuted $query) use (&$steps): void {
            if (preg_match('/^select .* from "(gametables_(?:tables|campaigns))".* for (?:no key )?update$/', $query->sql, $match) === 1) {
                $steps[] = "held {$match[1]}";
            } elseif (preg_match('/gametables_(table|campaign)_gm|^update "gametables_/', $query->sql) === 1) {
                $steps[] = 'read or written';
            }
        });
        $work();

        return $steps;
    }

    /**
     * @param  Testable<EditGameTable>  $form
     */
    private function assertRefused(Testable $form, GameTableModel $table): void
    {
        $form->fillForm(['title' => 'Después'])->call('save')
            ->assertNotified(__('game-tables::messages.notifications.table_direction_changed_elsewhere'));

        $this->assertSame('Antes', $table->refresh()->title);
    }

    /**
     * @param  Testable<EditGameTable>  $form
     */
    private function assertSaves(Testable $form, GameTableModel $table): void
    {
        $title = 'Después de '.$table->refresh()->title;
        $form->fillForm(['title' => $title])->call('save')->assertHasNoFormErrors();

        $this->assertSame($title, $table->refresh()->title);
    }

    /**
     * The first one leaves the directors as the form says, and the others leave the very same records.
     *
     * @param  Testable<EditGameTable>  $form
     */
    private function assertSavesThreeTimes(Testable $form): void
    {
        $this->assertSaves($form, $this->table);
        $records = $this->table->localGameMasters()->pluck('gametables_game_masters.id')->all();

        // One by one: replacing somebody again and again would give the right one every other time
        foreach (['second', 'third'] as $time) {
            $this->assertSaves($form, $this->table);
            $this->assertSame($records, $this->table->localGameMasters()->pluck('gametables_game_masters.id')->all(), "The {$time} time");
        }
    }

    /**
     * @param  list<string>  $names
     */
    private function assertDirectedBy(array $names, GameTableModel $table): void
    {
        $this->assertSame($names, $table->refresh()->effective_game_masters->pluck('first_name')->all());
    }

    /**
     * @param  Testable<EditGameTable>  $form
     * @param  array<string, mixed>  $values
     * @return Testable<EditGameTable>
     */
    private function setDirector(Testable $form, array $values): Testable
    {
        $row = array_key_first($form->get('data.gameMasters'));

        foreach ($values as $field => $value) {
            $form->set("data.gameMasters.{$row}.{$field}", $value);
        }

        return $form;
    }

    /**
     * @return Testable<EditGameTable>
     */
    private function open(GameTableModel $table): Testable
    {
        return Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()]);
    }
}
