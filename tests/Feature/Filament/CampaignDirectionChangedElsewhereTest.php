<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\EditCampaign;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Two people with the form of the same campaign open: the one who saves second never undoes what the
 * first one changed in who directs it (game-tables#452).
 */
final class CampaignDirectionChangedElsewhereTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private CampaignModel $campaign;

    private GameMasterModel $anna;

    private GameTableModel $pending;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([CampaignResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.game-tables', []);
        $this->anna = $this->makeDirector(['first_name' => 'Anna']);
        $this->campaign = $this->makeCampaign(['title' => 'Antes', 'location' => 'Local']);
        $this->directCampaign($this->anna, $this->campaign);
        $this->pending = $this->makeTable(['campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session']);
        $this->app->make(GameMasterServiceInterface::class)->excludeFromTable($this->pending->id, $this->anna->id);
    }

    public function test_a_form_opened_before_saves_nothing_and_says_why(): void
    {
        $first = $this->open();
        $second = $this->open();
        $this->setDirector($first, ['first_name' => 'Ana'])->call('save')->assertHasNoFormErrors();

        $second->fillForm(['title' => 'Después'])->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));

        $this->assertDirectedOnlyBy('Ana');
        $this->assertSame('Antes', $this->campaign->refresh()->title);
    }

    /** Asking again changes nothing: the page has to be loaded again, and then it saves */
    public function test_it_goes_on_refusing_until_the_form_is_opened_again(): void
    {
        $second = $this->open();
        $this->setDirector($this->open(), ['first_name' => 'Ana'])->call('save');

        $second->call('save')->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));
        $this->assertDirectedOnlyBy('Ana');

        $this->open()->fillForm(['title' => 'Después'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Después', $this->campaign->refresh()->title);
        $this->assertDirectedOnlyBy('Ana');
    }

    /**
     * @return iterable<string, array{Closure(self): void}>
     */
    public static function changesElsewhere(): iterable
    {
        yield 'a detail of a director' => [static function (self $test): void {
            $test->anna->update(['custom_title' => 'Narradora']);
        }];
        yield 'somebody joins' => [static function (self $test): void {
            $test->directCampaign($test->makeDirector(['first_name' => 'John', 'role' => 'co_gm']), $test->campaign);
        }];
        yield 'somebody leaves' => [static function (self $test): void {
            $test->campaign->gameMasters()->detach($test->anna->id);
        }];
    }

    /**
     * @param  Closure(self): void  $change
     */
    #[DataProvider('changesElsewhere')]
    public function test_any_change_in_who_directs_it_counts(Closure $change): void
    {
        $form = $this->open();
        $change($this);

        $form->fillForm(['title' => 'Después'])->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));

        $this->assertSame('Antes', $this->campaign->refresh()->title);
    }

    public function test_the_order_of_the_directors_counts(): void
    {
        $john = $this->makeDirector(['first_name' => 'John', 'role' => 'co_gm']);
        $this->campaign->gameMasters()->attach($john->id, ['sort_order' => 1]);
        $form = $this->open();
        $this->campaign->gameMasters()->updateExistingPivot($this->anna->id, ['sort_order' => 2]);

        $form->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));

        $this->assertSame([$john->id, $this->anna->id], $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
    }

    /** Refused before the form is read, or the file would stay in the store with nothing that uses it */
    public function test_an_image_chosen_on_a_form_that_is_refused_is_not_uploaded(): void
    {
        Storage::fake('images');
        $form = $this->open()->fillForm(['image_public_id' => UploadedFile::fake()->image('portada.jpg')]);
        $this->anna->update(['custom_title' => 'Narradora']);

        $form->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));
        $this->assertSame(0, $this->storedImages());

        // The same image on a form that is up to date is
        $this->open()->fillForm(['image_public_id' => UploadedFile::fake()->image('portada.jpg')])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $this->storedImages());
    }

    private function storedImages(): int
    {
        return count(Storage::disk('images')->allFiles());
    }

    /** Nobody changed who directs it, and the erased data does not come back */
    public function test_erasing_the_data_of_a_director_does_not_count(): void
    {
        $this->anna->update(['email' => 'anna@example.test']);
        $form = $this->open();
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('anna@example.test'));

        $form->fillForm(['title' => 'Después'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Después', $this->campaign->refresh()->title);
        $this->assertNull($this->anna->refresh()->email);
        $this->assertSame([$this->anna->id], $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_changes_to_anything_else_do_not_count(): void
    {
        $form = $this->open();
        $this->open()->fillForm(['description' => 'Otra'])->call('save')->assertHasNoFormErrors();

        $form->fillForm(['title' => 'Después'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Después', $this->campaign->refresh()->title);
    }

    /** The second save starts from what the first one left, the new record included */
    public function test_saving_twice_from_the_same_page_keeps_what_the_first_one_did(): void
    {
        $form = $this->setDirector($this->open(), ['first_name' => 'Ana'])->call('save')->assertHasNoFormErrors();
        $ana = $this->assertDirectedOnlyBy('Ana');

        $form->fillForm(['title' => 'Después'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Después', $this->campaign->refresh()->title);
        $this->assertTrue($ana->is($this->assertDirectedOnlyBy('Ana')));
    }

    /** The record of the first one still exists, since they direct something else */
    public function test_saving_twice_does_not_bring_back_whoever_was_replaced(): void
    {
        $this->directCampaign($this->anna, $this->makeCampaign());
        $luis = UserModel::factory()->create();

        $this->setDirector($this->open(), ['gm_type' => 'user', 'user_id' => (string) $luis->id])
            ->call('save')->assertHasNoFormErrors()
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame([(string) $luis->id], $this->campaign->gameMasters()->pluck('user_id')->all());
    }

    public function test_a_director_added_from_the_page_is_not_added_twice(): void
    {
        $form = $this->open();
        $form->set('data.gameMasters', [...$form->get('data.gameMasters'), 'new' => ['id' => null, 'gm_type' => 'external', 'first_name' => 'John', 'role' => 'co_gm', 'notify_by_email' => true, 'is_name_public' => true]])
            ->call('save')->assertHasNoFormErrors();
        $directors = $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all();

        $form->call('save')->assertHasNoFormErrors();

        $this->assertCount(2, $directors);
        $this->assertSame($directors, $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
    }

    /** The buttons of the page refresh some of its fields, never the rows of the directors */
    public function test_refreshing_other_fields_does_not_make_an_old_form_current(): void
    {
        $this->campaign->forceFill(['frontend_creation_status' => 'pending_review', 'is_published' => false])->save();
        $form = $this->open();
        $this->anna->update(['custom_title' => 'Narradora']);

        $form->callAction('approveModeration')->call('save')
            ->assertNotified(__('game-tables::messages.notifications.campaign_direction_changed_elsewhere'));

        $this->assertSame('Narradora', $this->anna->refresh()->custom_title);
    }

    /** Compared once the campaign is held, or two people saving at once would both be up to date */
    public function test_the_campaign_is_held_before_it_is_compared(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $form = $this->open()->fillForm(['title' => 'Después']);

        $steps = $this->stepsOf(static function () use ($form): void {
            $form->call('save')->assertHasNoFormErrors();
        });

        $this->assertSame('held', array_first($steps));
        $this->assertContains('read or written', $steps);
    }

    /**
     * @return list<string> what the work does with the campaigns and their directors, in order
     */
    private function stepsOf(Closure $work): array
    {
        $steps = [];
        DB::listen(static function (QueryExecuted $query) use (&$steps): void {
            if (str_contains($query->sql, 'from "gametables_campaigns"') && str_contains($query->sql, 'for no key update')) {
                $steps[] = 'held';
            } elseif (str_contains($query->sql, 'gametables_campaign_gm') || str_starts_with($query->sql, 'update "gametables_')) {
                $steps[] = 'read or written';
            }
        });
        $work();

        return $steps;
    }

    /**
     * @param  Testable<EditCampaign>  $form
     * @param  array<string, mixed>  $values
     * @return Testable<EditCampaign>
     */
    private function setDirector(Testable $form, array $values): Testable
    {
        $row = array_key_first($form->get('data.gameMasters'));

        foreach ($values as $field => $value) {
            $form->set("data.gameMasters.{$row}.{$field}", $value);
        }

        return $form;
    }

    private function assertDirectedOnlyBy(string $name): GameMasterModel
    {
        $directors = $this->campaign->gameMasters()->get();

        $this->assertSame([$name], $directors->pluck('first_name')->all());
        $this->assertSame([], $this->pending->refresh()->effective_game_masters->modelKeys(), 'Still out of the session');

        return $directors->firstOrFail();
    }

    /**
     * @return Testable<EditCampaign>
     */
    private function open(): Testable
    {
        return Livewire::test(EditCampaign::class, ['record' => $this->campaign->getRouteKey()]);
    }
}
