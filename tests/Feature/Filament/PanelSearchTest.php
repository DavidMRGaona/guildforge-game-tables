<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Filament;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource as FilamentResource;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\ListCampaigns;
use Modules\GameTables\Filament\Resources\ContentWarningResource;
use Modules\GameTables\Filament\Resources\GameSystemResource;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\ListGameTables;
use Modules\GameTables\Filament\Resources\GenreResource;
use Modules\GameTables\Filament\Resources\PublisherResource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ContentWarningModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GenreModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\PublisherModel;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel search (Cmd/Ctrl+K) finds tables and campaigns by title and the catalogs by name
 * (game-tables#373), each with what tells two results apart.
 */
final class PanelSearchTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $admin;

    private GameSystemModel $system;

    protected function setUp(): void
    {
        parent::setUp();

        // Every resource the module ships, so a new one cannot escape the convention test
        /** @var list<class-string<FilamentResource>> $resources */
        $resources = array_map(
            static fn (string $file): string => 'Modules\\GameTables\\Filament\\Resources\\'.basename($file, '.php'),
            glob(dirname(__DIR__, 3).'/src/Filament/Resources/*Resource.php') ?: [],
        );
        $this->assertContains(GameTableResource::class, $resources);
        $this->registerOnAdminPanel($resources);
        $this->admin = $this->actingAsPanelAdmin();
        $this->system = $this->gameSystem('Sistema de prueba');
    }

    public function test_every_resource_says_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\GameTables\\');
    }

    public function test_a_table_is_found_by_its_title_with_its_date_and_system(): void
    {
        $startsAt = CarbonImmutable::parse('2027-03-05 18:30:00');
        GameTableModel::create($this->tableAttributes('La tumba del dragón', ['starts_at' => $startsAt]));

        $result = $this->only($this->search('tumba'), GameTableResource::class);

        $this->assertSame('La tumba del dragón', $this->title($result));
        $this->assertSame([
            __('game-tables::messages.fields.start_time') => app(TimezoneServiceInterface::class)->format($startsAt),
            __('game-tables::messages.fields.game_system') => 'Sistema de prueba',
        ], $result->details);
    }

    public function test_a_campaign_is_found_by_its_title_with_its_system_and_status(): void
    {
        $this->campaign('Crónicas del norte');

        $result = $this->only($this->search('norte'), CampaignResource::class);

        $this->assertSame('Crónicas del norte', $this->title($result));
        $this->assertSame([
            __('game-tables::messages.fields.game_system') => 'Sistema de prueba',
            __('game-tables::messages.fields.campaign_status') => CampaignStatus::Recruiting->label(),
        ], $result->details);
    }

    public function test_the_catalogs_are_found_by_name(): void
    {
        PublisherModel::create(['id' => (string) Str::uuid(), 'name' => 'Editorial Estrella', 'slug' => 'editorial-estrella', 'is_active' => true]);
        GenreModel::create(['id' => (string) Str::uuid(), 'key' => 'terror-cosmico', 'name' => 'Terror cósmico', 'is_active' => true]);
        ContentWarningModel::create(['id' => (string) Str::uuid(), 'name' => 'Arañas rojas', 'slug' => 'aranas-rojas', 'label' => 'Aracnofobia', 'severity' => 'mild', 'is_active' => true]);

        $this->assertSame(['Editorial Estrella'], $this->titles($this->search('Estrella'), PublisherResource::class));
        $this->assertSame(['Sistema de prueba'], $this->titles($this->search('Sistema de prueba'), GameSystemResource::class));
        $this->assertSame(['Terror cósmico'], $this->titles($this->search('cósmico'), GenreResource::class));
        $this->assertSame(['Arañas rojas'], $this->titles($this->search('Arañas rojas'), ContentWarningResource::class));
    }

    public function test_whoever_may_only_view_tables_lands_on_the_list_searched_by_the_title(): void
    {
        $this->actingAs($this->editorWithPermissions(['gametables:gametables.view_any']));
        $table = GameTableModel::create($this->tableAttributes('La tumba del dragón'));

        $result = $this->only($this->search('tumba'), GameTableResource::class);

        $this->assertSame(GameTableResource::getUrl('index', ['search' => 'La tumba del dragón']), $result->url);
        Livewire::test(ListGameTables::class)
            ->searchTable('La tumba del dragón')
            ->assertCanSeeTableRecords([$table]);
    }

    public function test_whoever_may_only_view_campaigns_lands_on_the_list_searched_by_the_title(): void
    {
        $this->actingAs($this->editorWithPermissions(['gametables:campaigns.view_any']));
        $campaign = $this->campaign('Crónicas del norte');

        $result = $this->only($this->search('norte'), CampaignResource::class);

        $this->assertSame(CampaignResource::getUrl('index', ['search' => 'Crónicas del norte']), $result->url);
        Livewire::test(ListCampaigns::class)
            ->searchTable('Crónicas del norte')
            ->assertCanSeeTableRecords([$campaign]);
    }

    public function test_the_game_system_is_loaded_once_for_every_table_found(): void
    {
        GameTableModel::create($this->tableAttributes('La tumba del dragón'));
        GameTableModel::create($this->tableAttributes('La tumba del lich'));

        DB::enableQueryLog();
        $found = $this->titles($this->search('tumba'), GameTableResource::class);
        $systemQueries = array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains((string) $query['query'], 'from "gametables_game_systems" where "gametables_game_systems"."id" in'),
        );

        $this->assertCount(2, $found);
        $this->assertCount(1, $systemQueries);
    }

    public function test_nobody_without_the_module_permissions_finds_anything(): void
    {
        $this->actingAs($this->editorWithPermissions(['events.view_any']));
        GameTableModel::create($this->tableAttributes('La tumba del dragón'));
        $this->campaign('Crónicas del norte');

        $this->assertSame([], $this->titles($this->search('tumba'), GameTableResource::class));
        $this->assertSame([], $this->titles($this->search('norte'), CampaignResource::class));
    }

    private function gameSystem(string $name): GameSystemModel
    {
        return GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function tableAttributes(string $title, array $overrides = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->admin->id,
            'title' => $title,
            'slug' => Str::slug($title),
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'status' => TableStatus::Scheduled->value,
            'min_players' => 1,
            'max_players' => 5,
            'language' => 'es',
            'registration_type' => 'everyone',
            'auto_confirm' => true,
            'is_published' => true,
            ...$overrides,
        ];
    }

    private function campaign(string $title): CampaignModel
    {
        return CampaignModel::create([
            'location' => 'Local de la asociación',
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->admin->id,
            'title' => $title,
            'slug' => Str::slug($title),
            'frequency' => 'weekly',
            'status' => 'recruiting',
            'max_players' => 5,
            'accepts_new_players' => true,
            'is_published' => true,
        ]);
    }

    /**
     * @return array<string, list<GlobalSearchResult>>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $groups = [];

        foreach ($results->getCategories() as $group => $groupResults) {
            $groups[(string) $group] = array_values(array_filter(
                $groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults,
                static fn (mixed $result): bool => $result instanceof GlobalSearchResult,
            ));
        }

        return $groups;
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string  $resource
     * @return list<GlobalSearchResult>
     */
    private function group(array $results, string $resource): array
    {
        return $results[mb_ucfirst($resource::getPluralModelLabel())] ?? [];
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string  $resource
     * @return list<string>
     */
    private function titles(array $results, string $resource): array
    {
        return array_map($this->title(...), $this->group($results, $resource));
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string  $resource
     */
    private function only(array $results, string $resource): GlobalSearchResult
    {
        $group = $this->group($results, $resource);
        $this->assertCount(1, $group);

        return $group[0];
    }

    private function title(GlobalSearchResult $result): string
    {
        return $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title;
    }
}
