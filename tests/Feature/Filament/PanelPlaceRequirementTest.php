<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\EditCampaign;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\EditGameTable;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel asks for where a table or campaign is played as the web does: the location in person,
 * the link online and at least one of the two when hybrid (or, for a campaign, without a format).
 */
final class PanelPlaceRequirementTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameSystemModel $gameSystem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([GameTableResource::class, CampaignResource::class], []);
        $this->actingAsPanelAdmin();
        $this->gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sistema de prueba',
            'slug' => 'sistema-de-prueba',
            'is_active' => true,
        ]);
    }

    public function test_an_in_person_table_needs_its_location(): void
    {
        $table = $this->table('in_person');

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->fillForm(['location' => ''])
            ->call('save')
            ->assertHasFormErrors(['location' => 'required']);
    }

    public function test_an_online_table_needs_its_link(): void
    {
        $table = $this->table('online');

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->fillForm(['online_url' => ''])
            ->call('save')
            ->assertHasFormErrors(['online_url' => 'required']);
    }

    public function test_a_hybrid_table_needs_one_of_the_two(): void
    {
        $table = $this->table('hybrid');

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->fillForm(['location' => '', 'online_url' => ''])
            ->call('save')
            ->assertHasFormErrors(['location' => 'required'])
            ->fillForm(['online_url' => 'https://example.com/mesa'])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_a_campaign_without_format_needs_one_of_the_two(): void
    {
        $campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'created_by' => auth()->id(),
            'title' => 'Campaña antigua',
            'slug' => 'campana-antigua',
            'status' => 'recruiting',
        ]);

        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])
            ->call('save')
            ->assertHasFormErrors(['location' => 'required'])
            ->fillForm(['location' => 'Local de la asociación'])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    private function table(string $format): GameTableModel
    {
        return GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'created_by' => auth()->id(),
            'title' => 'Mesa de prueba',
            'slug' => 'mesa-de-prueba',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => $format,
            'location' => 'Local de la asociación',
            'online_url' => 'https://example.com/mesa',
            'status' => 'scheduled',
            'min_players' => 2,
            'max_players' => 5,
            'language' => 'es',
            'experience_level' => 'none',
            'character_creation' => 'pre_generated',
        ]);
    }

    public function test_a_record_whose_link_was_emptied_is_still_edited(): void
    {
        $online = $this->table('online');
        $hybrid = $online->refresh()->replicate();
        $hybrid->fill(['id' => (string) Str::uuid(), 'slug' => 'otra', 'table_format' => 'hybrid', 'location' => null, 'online_url' => null])->save();
        $campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'created_by' => auth()->id(),
            'title' => 'Campaña en línea',
            'slug' => 'campana-en-linea',
            'status' => 'recruiting',
            'table_format' => 'online',
        ]);
        GameTableModel::query()->whereKey($online->id)->toBase()->update(['online_url' => null, 'location' => null]);

        foreach ([[EditGameTable::class, $online], [EditGameTable::class, $hybrid], [EditCampaign::class, $campaign]] as [$page, $record]) {
            Livewire::test($page, ['record' => $record->getRouteKey()])
                ->fillForm(['title' => 'Título nuevo'])
                ->call('save')
                ->assertHasNoFormErrors();
            $this->assertSame('Título nuevo', $record->refresh()->title);
        }

        // Another format asks for its place, as always
        Livewire::test(EditGameTable::class, ['record' => $hybrid->getRouteKey()])
            ->fillForm(['table_format' => 'online'])
            ->call('save')
            ->assertHasFormErrors(['online_url' => 'required'])
            ->fillForm(['table_format' => 'in_person'])
            ->call('save')
            ->assertHasFormErrors(['location' => 'required']);
    }

    public function test_an_open_form_never_brings_an_emptied_link_back(): void
    {
        $table = $this->table('online');
        $campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'created_by' => auth()->id(),
            'title' => 'Campaña en línea',
            'slug' => 'campana-en-linea',
            'status' => 'recruiting',
            'table_format' => 'online',
            'online_url' => 'https://example.com/campana',
            'participant_information' => 'Texto viejo',
        ]);
        $table->update(['participant_information' => 'Texto viejo']);

        foreach ([[EditGameTable::class, $table], [EditCampaign::class, $campaign]] as [$page, $record]) {
            $form = Livewire::test($page, ['record' => $record->getRouteKey()]);
            $record->newQuery()->whereKey($record->getKey())->toBase()->update(['online_url' => null, 'participant_information' => null]);

            // Saved twice: the form shows what is stored after the first one
            $form->fillForm(['title' => 'Título nuevo'])->call('save')->assertHasNoFormErrors();
            $form->fillForm(['title' => 'Título de ahora'])->call('save')->assertHasNoFormErrors();
            $record->refresh();
            $this->assertSame(['Título de ahora', null, null], [$record->title, $record->online_url, $record->participant_information]);

            $form->fillForm(['online_url' => 'https://example.com/nueva'])->call('save')->assertHasNoFormErrors();
            $this->assertSame('https://example.com/nueva', $record->refresh()->online_url);
        }
    }
}
