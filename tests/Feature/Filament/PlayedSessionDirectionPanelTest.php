<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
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
        $row = array_key_first($form->get('data.gameMasters'));
        $this->assertSame([$this->ofAna->id], array_column($form->get('data.gameMasters'), 'id'));

        $form->call('save')->assertHasNoFormErrors();
        $this->assertSame([$this->ofAna->id], $this->played->refresh()->effective_game_masters->modelKeys());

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
