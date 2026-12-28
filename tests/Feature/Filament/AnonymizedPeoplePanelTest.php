<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\EditCampaign;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\EditGameTable;
use Modules\GameTables\Filament\Resources\GameTableResource\RelationManagers\ParticipantsRelationManager;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Somebody whose data was erased never comes back: not from a form that was already open, nor from
 * the sync of a table's or a campaign's directors.
 */
final class AnonymizedPeoplePanelTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([GameTableResource::class, CampaignResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.game-tables', []);
    }

    public function test_an_edit_form_opened_before_the_erasure_does_not_bring_the_guest_back(): void
    {
        $table = $this->makeTable();
        $guest = $this->makeParticipant($table, ['first_name' => 'Ana', 'email' => 'ana@example.test', 'phone' => '600000000']);
        $list = Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $table, 'pageClass' => EditGameTable::class])
            ->mountAction(TestAction::make('edit')->table($guest))
            ->assertActionMounted(TestAction::make('edit')->table($guest));

        $this->eraseGuest('ana@example.test');
        $list->setActionData(['first_name' => 'Ana', 'email' => 'ana@example.test', 'notes' => 'Vuelve'])
            ->callMountedAction()
            ->assertNotified(__('game-tables::personal_data.panel.participant_not_editable'));

        $this->assertAnonymousGuest($guest);
    }

    public function test_the_registration_of_an_erased_guest_does_not_open_to_be_edited(): void
    {
        $table = $this->makeTable();
        $guest = $this->makeParticipant($table, ['first_name' => 'Ana', 'email' => 'ana@example.test']);
        $this->eraseGuest('ana@example.test');

        Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $table, 'pageClass' => EditGameTable::class])
            ->assertSee('Invitado/a')
            ->mountAction(TestAction::make('edit')->table($guest->refresh()))
            ->assertNotified(__('game-tables::personal_data.panel.participant_not_editable'))
            ->assertActionNotMounted();
    }

    public function test_whatever_saves_the_registration_the_rest_changes_and_the_person_does_not(): void
    {
        $guest = $this->makeParticipant($this->makeTable(), ['first_name' => 'Ana', 'email' => 'ana@example.test']);
        $this->eraseGuest('ana@example.test');

        ParticipantModel::query()->findOrFail($guest->id)->update(['first_name' => 'Ana', 'email' => 'ana@example.test', 'notes' => 'Vuelve', 'status' => 'no_show']);

        $this->assertAnonymousGuest($guest);
        $this->assertSame('no_show', $guest->refresh()->status->value);
    }

    public function test_a_table_form_opened_before_the_erasure_keeps_the_director_without_the_person(): void
    {
        $table = $this->makeTable(['location' => 'Local', 'experience_level' => 'none', 'character_creation' => 'any']);
        $director = $this->externalDirector();
        $this->directTable($director, $table);
        $form = Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()]);

        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $form->fillForm(['title' => 'Título nuevo'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Título nuevo', $table->refresh()->title);
        $this->assertAnonymousDirector($director);
        $this->assertSame([$director->id], $table->localGameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_a_form_opened_after_the_erasure_says_so_and_keeps_the_director(): void
    {
        $campaign = $this->makeCampaign(['location' => 'Local']);
        $director = $this->externalDirector();
        $this->directCampaign($director, $campaign);
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));

        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])
            ->assertSee(__('game-tables::personal_data.panel.director_notice'))
            ->fillForm(['title' => 'Título nuevo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertAnonymousDirector($director);
        $this->assertSame([$director->id], $campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
    }

    /** Its account deleted for good: without a name, saving the form would take the director off the table */
    public function test_saving_a_table_keeps_the_director_whose_account_was_deleted(): void
    {
        $table = $this->makeTable(['location' => 'Local', 'experience_level' => 'none', 'character_creation' => 'any']);
        $account = UserModel::factory()->create();
        $director = $this->makeDirector(['user_id' => $account->id, 'phone' => '600000000']);
        $this->directTable($director, $table);
        $account->forceDelete();
        $key = $director->refresh()->deleted_account_key;

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->assertSee(__('game-tables::personal_data.panel.director_notice'))
            ->fillForm(['title' => 'Título nuevo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Título nuevo', $table->refresh()->title);
        $this->assertAnonymousDirector($director);
        $this->assertNotNull($key);
        $this->assertSame($key, $director->deleted_account_key);
        $this->assertSame([$director->id], $table->localGameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_a_form_opened_before_the_erasure_does_not_bring_the_address_of_the_notices_back(): void
    {
        $table = $this->makeTable(['location' => 'Local', 'experience_level' => 'none', 'character_creation' => 'any', 'notification_email' => 'ana@example.test']);
        $form = Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()]);

        $this->app->make(CreationsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $form->fillForm(['title' => 'Título nuevo'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Título nuevo', null], [$table->refresh()->title, $table->notification_email]);

        // One typed now is saved, and so is taking it away
        $form->fillForm(['notification_email' => 'club@example.test'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('club@example.test', $table->refresh()->notification_email);
        $form->fillForm(['notification_email' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($table->refresh()->notification_email);
    }

    public function test_a_row_read_before_the_erasure_does_not_write_the_person_back(): void
    {
        $guest = $this->makeParticipant($this->makeTable(), ['first_name' => 'Ana', 'email' => 'ana@example.test']);
        $director = $this->externalDirector();
        $readGuest = ParticipantModel::query()->findOrFail($guest->id);
        $readDirector = GameMasterModel::query()->findOrFail($director->id);
        $this->eraseGuest('ana@example.test');
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));

        $readGuest->update(['last_name' => 'García López', 'notes' => 'Vuelve', 'status' => 'no_show']);
        $readDirector->update(['phone' => '611111111', 'role' => 'co_gm']);

        $this->assertAnonymousGuest($guest);
        $this->assertNull($guest->last_name);
        $this->assertSame('no_show', $guest->status->value);
        $this->assertAnonymousDirector($director);
        $this->assertSame('co_gm', $director->role->value);
    }

    public function test_the_author_of_a_draft_cannot_write_the_codirector_back_from_the_site(): void
    {
        $author = UserModel::factory()->create();
        $table = $this->makeTable(['created_by' => $author->id, 'status' => 'draft', 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $director = $this->externalDirector(['role' => 'co_gm']);
        $this->directTable($director, $table);
        $rows = $this->app->make(FrontendCreationServiceInterface::class)->getDraftGameMasters($table->id, (string) $author->id);

        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $this->app->make(GameMasterServiceInterface::class)->syncTableGameMasters($table->id, $rows);

        $this->assertAnonymousDirector($director);
    }

    public function test_an_account_can_take_the_place_of_an_erased_director(): void
    {
        $director = $this->externalDirector();
        [$table, $elsewhere] = [$this->makeTable(), $this->makeTable()];
        $this->directTable($director, $table);
        $this->directTable($director, $elsewhere);
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $account = UserModel::factory()->create(['display_name' => 'Marta']);

        $this->app->make(GameMasterServiceInterface::class)->syncTableGameMasters($table->id, [['id' => $director->id, 'user_id' => $account->id, 'phone' => '611111111', 'role' => 'main']]);

        $marta = $table->localGameMasters()->sole();
        $this->assertSame(['Marta', '611111111'], [$marta->display_name, $marta->phone]);
        $this->assertNull($marta->anonymized_at);
        $this->assertSame([$director->id], $elsewhere->localGameMasters()->pluck('gametables_game_masters.id')->all());
        $this->assertAnonymousDirector($director);
    }

    /** Whatever writes on the record itself: an account on it starts from there */
    public function test_an_erased_record_given_to_an_account_takes_its_data(): void
    {
        $director = $this->externalDirector();
        $this->directTable($director, $this->makeTable());
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $account = UserModel::factory()->create(['display_name' => 'Marta']);

        $director->refresh()->update(['user_id' => $account->id, 'phone' => '611111111']);

        $director->refresh();
        $this->assertSame(['Marta', '611111111', null], [$director->display_name, $director->phone, $director->first_name]);
        $this->assertNull($director->anonymized_at);
    }

    public function test_deleting_the_registration_of_a_guest_takes_the_name_out_of_its_history(): void
    {
        $table = $this->makeTable();
        $guest = $this->makeParticipant($table, ['first_name' => 'Ana', 'email' => 'ana@example.test', 'status' => 'cancelled']);

        Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $table, 'pageClass' => EditGameTable::class])
            ->callAction(TestAction::make('delete')->table($guest));

        $this->assertModelMissing($guest);
        $this->assertDatabaseHas('gametables_participant_status_log', ['game_table_id' => $table->id, 'guest_name' => 'Invitado/a', 'to_status' => 'cancelled']);
        $this->assertDatabaseMissing('gametables_participant_status_log', ['guest_name' => 'Ana']);
    }

    private function eraseGuest(string $email): void
    {
        $this->app->make(ParticipantsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail($email));
    }

    private function assertAnonymousGuest(ParticipantModel $guest): void
    {
        $guest->refresh();
        $this->assertSame('Invitado/a', $guest->first_name);
        $this->assertNull($guest->email);
        $this->assertNull($guest->phone);
        $this->assertNull($guest->notes);
        $this->assertNotNull($guest->anonymized_at);
    }

    private function assertAnonymousDirector(GameMasterModel $director): void
    {
        $director->refresh();
        $this->assertSame('Invitado/a', $director->first_name);
        $this->assertNull($director->email);
        $this->assertNull($director->phone);
        $this->assertNotNull($director->anonymized_at);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function externalDirector(array $overrides = []): GameMasterModel
    {
        return $this->makeDirector(['first_name' => 'Ana', 'last_name' => 'García', 'email' => 'ana@example.test', 'phone' => '600000000', ...$overrides]);
    }
}
