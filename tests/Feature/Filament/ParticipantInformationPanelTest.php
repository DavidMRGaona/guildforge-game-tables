<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Domain\Text\ParticipantInformation;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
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
 * «Información para los inscritos» in the panel (game-tables#376): whoever manages a single table
 * or a campaign changes it there; a session has none of its own; the change is logged without the text.
 */
final class ParticipantInformationPanelTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameSystemModel $system;

    private UserModel $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([GameTableResource::class, CampaignResource::class]);
        $this->admin = $this->actingAsPanelAdmin();
        config()->set('modules.settings.game-tables', []);
        Notification::fake();

        $this->system = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sistema de prueba',
            'slug' => 'sistema-de-prueba',
            'is_active' => true,
        ]);
    }

    public function test_a_single_table_s_text_is_changed_and_logged_without_it(): void
    {
        $table = $this->table();
        $log = Log::spy();

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->assertFormFieldVisible('participant_information')
            ->fillForm(['participant_information' => "Sala 3.\r\nLlama al timbre."])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame("Sala 3.\r\nLlama al timbre.", $table->refresh()->participant_information);
        $log->shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'Participant information changed'
            && $context === ['actor_id' => $this->admin->id, 'game_table_id' => $table->id]);
    }

    public function test_a_change_from_the_site_while_the_form_is_open_is_kept(): void
    {
        $table = $this->table(['participant_information' => 'Texto viejo']);
        $form = Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()]);

        // The author changes it from the site meanwhile; the panel saves something else
        GameTableModel::query()->whereKey($table->id)->update(['participant_information' => 'Texto nuevo de la web']);
        $form->fillForm(['title' => 'Otro título'])->call('save')->assertHasNoFormErrors();

        $table->refresh();
        $this->assertSame('Texto nuevo de la web', $table->participant_information);
        $this->assertSame('Otro título', $table->title);

        // Saved again, the text of the site still stands
        $form->fillForm(['title' => 'Un título más'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Texto nuevo de la web', $table->refresh()->participant_information);

        // Changed in the panel, it is written
        $form->fillForm(['participant_information' => 'Texto del panel'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Texto del panel', $table->refresh()->participant_information);
    }

    public function test_a_campaign_keeps_a_change_from_the_site_too(): void
    {
        $campaign = $this->campaign();
        $form = Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()]);

        CampaignModel::query()->whereKey($campaign->id)->update(['participant_information' => 'Desde la web']);
        $form->call('save')->assertHasNoFormErrors();

        $this->assertSame('Desde la web', $campaign->refresh()->participant_information);
    }

    public function test_the_panel_counts_a_line_break_once(): void
    {
        $table = $this->table();

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->fillForm(['participant_information' => str_repeat("a\r\n", intdiv(ParticipantInformation::MAX_LENGTH, 2))])
            ->call('save')
            ->assertHasNoFormErrors()
            ->fillForm(['participant_information' => str_repeat('a', ParticipantInformation::MAX_LENGTH + 1)])
            ->call('save')
            ->assertHasFormErrors(['participant_information']);
    }

    public function test_a_session_has_no_field_of_its_own(): void
    {
        $campaign = $this->campaign();
        $table = $this->table(['campaign_id' => $campaign->id, 'table_type' => 'campaign_session']);

        Livewire::test(EditGameTable::class, ['record' => $table->getRouteKey()])
            ->assertFormFieldHidden('participant_information');
    }

    public function test_a_campaign_s_text_is_changed_in_the_panel(): void
    {
        $campaign = $this->campaign();

        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])
            ->assertFormFieldVisible('participant_information')
            ->fillForm(['participant_information' => 'Canal de voz: https://example.org/voz'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Canal de voz: https://example.org/voz', $campaign->refresh()->participant_information);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function table(array $attributes = []): GameTableModel
    {
        return GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->admin->id,
            'title' => 'Mesa de prueba',
            'slug' => 'mesa-de-prueba-'.Str::lower(Str::random(5)),
            'starts_at' => '2030-01-10 18:00:00',
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'location' => 'Local de la asociación',
            'status' => 'draft',
            'min_players' => 1,
            'max_players' => 5,
            'language' => 'es',
            'experience_level' => 'none',
            'character_creation' => 'pre_generated',
            ...$attributes,
        ]);
    }

    private function campaign(): CampaignModel
    {
        return CampaignModel::create([
            'location' => 'Local de la asociación',
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->admin->id,
            'title' => 'Campaña de prueba',
            'slug' => Str::lower(Str::random(10)),
            'frequency' => 'weekly',
            'status' => 'recruiting',
            'max_players' => 5,
            'accepts_new_players' => true,
            'is_published' => true,
        ]);
    }
}
