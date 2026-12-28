<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\CreateCampaign;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\EditCampaign;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\EditGameTable;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Changing who directs a campaign from the panel, with and without correcting what was played, and the
 * form of a session that keeps its own direction (game-tables#417).
 */
final class PlayedSessionDirectionPanelTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $luis;

    private GameMasterModel $ofAna;

    private CampaignModel $campaign;

    private GameTableModel $played;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([CampaignResource::class, GameTableResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.game-tables', []);
        $this->luis = UserModel::factory()->create();
        $this->ofAna = $this->makeDirector(['user_id' => UserModel::factory()->create()->id]);
        $this->campaign = $this->makeCampaign(['location' => 'Local']);
        $this->directCampaign($this->ofAna, $this->campaign);
        $this->played = $this->makeTable(['campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session', 'location' => 'Local', 'experience_level' => 'none', 'character_creation' => 'pre_generated', 'status' => 'completed', 'starts_at' => now()->subWeek()]);
    }

    public function test_the_box_is_off_and_what_was_played_keeps_its_director(): void
    {
        $this->putLuisOnTheRowOfAna()->assertFormSet([CampaignResource::CORRECT_PLAYED_SESSIONS => false])->call('save')->assertHasNoFormErrors();

        $this->assertSame([(string) $this->luis->id], $this->campaign->gameMasters()->pluck('user_id')->all());
        $this->assertSame([$this->ofAna->id], $this->played->refresh()->effective_game_masters->modelKeys());
    }

    public function test_ticked_it_corrects_what_was_played_and_goes_back_to_off(): void
    {
        $this->putLuisOnTheRowOfAna()
            ->fillForm([CampaignResource::CORRECT_PLAYED_SESSIONS => true])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertFormSet([CampaignResource::CORRECT_PLAYED_SESSIONS => false]);

        $this->assertSame([(string) $this->luis->id], $this->played->refresh()->effective_game_masters->pluck('user_id')->all());
    }

    public function test_the_box_shows_only_while_it_would_change_something(): void
    {
        $this->editCampaign()->assertFormFieldIsVisible(CampaignResource::CORRECT_PLAYED_SESSIONS);

        $this->putLuisOnTheRowOfAna()->call('save')->assertFormFieldIsHidden(CampaignResource::CORRECT_PLAYED_SESSIONS);
        Livewire::test(CreateCampaign::class)->assertFormFieldIsHidden(CampaignResource::CORRECT_PLAYED_SESSIONS);
    }

    public function test_the_form_of_a_session_shows_whom_it_keeps_and_lets_them_be_left_out(): void
    {
        $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($this->campaign->id, [['user_id' => $this->luis->id, 'role' => 'main']]);

        $form = $this->editSession()->assertSee(__('game-tables::messages.fields.kept_from_campaign'))
            ->assertDontSee(__('game-tables::messages.fields.inherited_from_campaign'));
        $this->assertSame([$this->ofAna->id], array_column($form->get('data.gameMasters'), 'id'));

        $form->call('save')->assertHasNoFormErrors();
        $this->assertSame([$this->ofAna->id], $this->played->refresh()->effective_game_masters->modelKeys());

        // Saving fills the rows again
        $row = array_key_first($form->get('data.gameMasters'));
        $form->set("data.gameMasters.{$row}.excluded", true)->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $this->played->refresh()->effective_game_masters->modelKeys());
        $this->assertSame([[$this->ofAna->id, true]], array_map(static fn (array $gm): array => [$gm['id'], $gm['excluded']], array_values($this->editSession()->get('data.gameMasters'))));
    }

    /** Taking the row off the form would change nothing: they are left out instead */
    public function test_only_the_directors_of_the_session_itself_can_be_taken_off_its_form(): void
    {
        $own = $this->makeDirector(['first_name' => 'John']);
        $this->directTable($own, $this->played);
        $this->assertDeletable([$own->id]);

        $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($this->campaign->id, [['user_id' => $this->luis->id, 'role' => 'main']]);
        $this->assertDeletable([$own->id]);

        // Moved on the form to another campaign, they no longer come from the one it shows
        $form = $this->editSession();
        $this->played->refresh();
        $other = $this->makeTable(['campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session', 'location' => 'Local']);
        $form = Livewire::test(EditGameTable::class, ['record' => $other->getRouteKey()])->set('data.campaign_id', $this->makeCampaign()->id);
        $this->assertCount(1, $this->deletable($form));
    }

    /**
     * @param  list<string>  $directorIds
     */
    private function assertDeletable(array $directorIds): void
    {
        $form = $this->editSession();
        $rows = $form->get('data.gameMasters');

        $this->assertCount(2, $rows);
        $this->assertSame($directorIds, array_map(static fn (string $key): string => $rows[$key]['id'], $this->deletable($form)));
    }

    /**
     * @param  Testable<EditGameTable>  $form
     * @return list<string> the keys of the rows with a bin
     */
    private function deletable(Testable $form): array
    {
        $repeater = $form->instance()->getSchema('form')?->getFlatFields(withHidden: true)['gameMasters'] ?? null;
        $this->assertInstanceOf(Repeater::class, $repeater);

        return array_values(array_filter(
            array_map(strval(...), array_keys($form->get('data.gameMasters'))),
            static fn (string $key): bool => $repeater->getAction('delete')?->arguments(['item' => $key])->isVisible() ?? false,
        ));
    }

    /** Off the campaign, nowhere else shows their row */
    public function test_the_name_of_whom_a_session_keeps_can_be_hidden_from_its_form(): void
    {
        $form = $this->editSession();
        $row = array_key_first($form->get('data.gameMasters'));
        $form->assertFormFieldIsDisabled("gameMasters.{$row}.is_name_public");
        $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($this->campaign->id, [['user_id' => $this->luis->id, 'role' => 'main']]);

        $form = $this->editSession();
        $row = array_key_first($form->get('data.gameMasters'));
        $form->set("data.gameMasters.{$row}.is_name_public", false)->call('save')->assertHasNoFormErrors();

        $this->assertFalse($this->ofAna->refresh()->is_name_public);
        $this->assertSame([$this->ofAna->id], $this->played->refresh()->effective_game_masters->modelKeys());
    }

    public function test_somebody_left_out_of_a_session_can_be_brought_back(): void
    {
        $service = $this->app->make(GameMasterServiceInterface::class);
        $service->excludeFromTable($this->played->id, $this->ofAna->id);
        $form = $this->editSession();
        $row = array_key_first($form->get('data.gameMasters'));

        $form->set("data.gameMasters.{$row}.excluded", false)->call('save')->assertHasNoFormErrors();

        $this->assertSame([$this->ofAna->id], $this->played->refresh()->effective_game_masters->modelKeys());
    }

    /** The bin shows once the campaign is cleared, and whoever is taken off with it is gone (game-tables#453) */
    public function test_a_session_taken_out_of_its_campaign_keeps_only_whoever_stays_on_its_form(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $form = $this->takeOff($this->clearCampaign($this->editSession()), $luis);

        $form->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna]);
        $this->assertSame([$this->ofAna->id, $luis->id], $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all(), 'They still direct the campaign');

        // Out of the campaign, whoever it keeps is left out with the switch, no longer with the bin
        $form->call('save')->assertHasNoFormErrors()->call('save')->assertHasNoFormErrors();
        $this->assertPlayedKeeps([$this->ofAna]);
        $this->assertSame([], $this->deletable($form));
    }

    public function test_it_keeps_all_of_them_when_nobody_is_taken_off(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);

        $this->clearCampaign($this->editSession())->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna, $luis]);
    }

    public function test_everybody_can_be_taken_off(): void
    {
        $this->takeOff($this->clearCampaign($this->editSession()), $this->ofAna)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([]);
    }

    /** Never on the form, so nobody took them off it */
    public function test_somebody_the_form_never_showed_is_kept(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $form = $this->editSession();
        $john = $this->alsoDirects(['first_name' => 'John']);

        $this->takeOff($this->clearCampaign($form), $luis)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna, $john]);
    }

    /** Its campaign changed hands with the form open: the session keeps the ones the form shows */
    public function test_one_that_already_kept_its_direction_loses_whoever_is_taken_off_too(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $form = $this->editSession();
        $this->app->make(GameMasterServiceInterface::class)->removeFromCampaign($this->campaign->id, $this->ofAna->id);

        $this->takeOff($this->clearCampaign($form), $luis)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna]);
    }

    /** The bin is for a session that leaves: back on its campaign, it follows it as before */
    public function test_nobody_is_taken_off_a_session_that_stays_on_its_campaign(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);

        $this->takeOff($this->clearCampaign($this->editSession()), $luis)
            ->set('data.campaign_id', $this->campaign->id)
            ->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna, $luis]);
        $this->assertFalse($this->played->keeps_direction);
    }

    /** With the form open they leave the campaign, so their bin shows without clearing it: the session kept them */
    public function test_whoever_left_the_campaign_meanwhile_can_be_taken_off_without_clearing_it(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $form = $this->editSession();
        $this->app->make(GameMasterServiceInterface::class)->removeFromCampaign($this->campaign->id, $luis->id);

        $this->takeOff($form, $luis)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna]);
        $this->assertSame($this->campaign->id, $this->played->campaign_id);
    }

    /** John joins with the form open, so the session keeps the other two, who still direct the campaign */
    public function test_whoever_still_directs_the_campaign_is_not_taken_off_a_session_that_stays_on_it(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        [$withoutRows, $chosenAgain] = [$this->editSession(), $this->editSession()];
        $this->app->make(GameMasterServiceInterface::class)->addToCampaign($this->campaign->id, ['first_name' => 'John', 'role' => 'co_gm'], 2);

        $withoutRows->set('data.gameMasters', [])->call('save')->assertHasNoFormErrors();
        $this->assertPlayedKeeps([$this->ofAna, $luis]);

        $this->takeOff($this->clearCampaign($chosenAgain), $luis)
            ->set('data.campaign_id', $this->campaign->id)
            ->call('save')->assertHasNoFormErrors();
        $this->assertPlayedKeeps([$this->ofAna, $luis]);
    }

    /** Each save starts from the directors the one before left on the form */
    public function test_somebody_taken_off_once_is_kept_when_another_campaign_brings_them_back(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $other = $this->makeCampaign(['location' => 'Local']);
        $this->directCampaign($luis, $other);
        $form = $this->takeOff($this->clearCampaign($this->editSession()), $luis);

        $form->set('data.campaign_id', $other->id)->call('save')->assertHasNoFormErrors();
        $this->assertPlayedKeeps([$luis]);

        $this->clearCampaign($form)->call('save')->assertHasNoFormErrors();
        $this->assertPlayedKeeps([$luis]);
    }

    /** Taken off before the last save, and never on the form since */
    public function test_nor_is_somebody_who_joins_that_campaign_later_taken_off_again(): void
    {
        $luis = $this->alsoDirects(['user_id' => $this->luis->id]);
        $other = $this->makeCampaign(['location' => 'Local']);
        $this->directCampaign($this->ofAna, $other);
        $form = $this->takeOff($this->clearCampaign($this->editSession()), $luis);
        $form->set('data.campaign_id', $other->id)->call('save')->assertHasNoFormErrors();
        $other->gameMasters()->attach($luis->id, ['sort_order' => 1]);

        $this->clearCampaign($form)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna, $luis]);
    }

    /** They have no bin, so a form without their row is not somebody taking them off */
    public function test_the_ones_it_keeps_stay_when_their_row_is_missing(): void
    {
        $this->played->update(['campaign_id' => null, 'table_type' => 'one_shot']);

        $this->editSession()->set('data.gameMasters', [])->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna]);
    }

    /** The buttons of the page read the directors again, and the form does not show the new ones */
    public function test_refreshing_other_fields_takes_nobody_off(): void
    {
        $form = $this->editSession();
        $john = $this->alsoDirects(['first_name' => 'John']);
        $form->instance()->refreshFormData(['status']);

        $this->clearCampaign($form)->call('save')->assertHasNoFormErrors();

        $this->assertPlayedKeeps([$this->ofAna, $john]);
    }

    /**
     * @param  array<string, mixed>  $who
     */
    private function alsoDirects(array $who): GameMasterModel
    {
        $director = $this->makeDirector($who);
        $this->campaign->gameMasters()->attach($director->id, ['sort_order' => $this->campaign->gameMasters()->count()]);

        return $director;
    }

    /**
     * Without a campaign it is no longer a session, so the form asks for the type.
     *
     * @param  Testable<EditGameTable>  $form
     * @return Testable<EditGameTable>
     */
    private function clearCampaign(Testable $form): Testable
    {
        return $form->set('data.campaign_id')->set('data.table_type', 'one_shot');
    }

    /**
     * Clicks their bin.
     *
     * @param  Testable<EditGameTable>  $form
     * @return Testable<EditGameTable>
     */
    private function takeOff(Testable $form, GameMasterModel $director): Testable
    {
        $row = array_find_key($form->get('data.gameMasters'), static fn (array $row): bool => $row['id'] === $director->id);
        $this->assertContains((string) $row, $this->deletable($form));

        return $form->callAction(TestAction::make('delete')->schemaComponent('gameMasters')->arguments(['item' => $row]));
    }

    /**
     * @param  list<GameMasterModel>  $directors
     */
    private function assertPlayedKeeps(array $directors): void
    {
        $this->assertSame(array_column($directors, 'id'), $this->played->refresh()->effective_game_masters->modelKeys());
    }

    /**
     * @return Testable<EditCampaign>
     */
    private function putLuisOnTheRowOfAna(): Testable
    {
        $form = $this->editCampaign();
        $row = array_key_first($form->get('data.gameMasters'));

        return $form->set("data.gameMasters.{$row}.user_id", (string) $this->luis->id);
    }

    /**
     * @return Testable<EditCampaign>
     */
    private function editCampaign(): Testable
    {
        return Livewire::test(EditCampaign::class, ['record' => $this->campaign->getRouteKey()]);
    }

    /**
     * @return Testable<EditGameTable>
     */
    private function editSession(): Testable
    {
        return Livewire::test(EditGameTable::class, ['record' => $this->played->getRouteKey()]);
    }
}
