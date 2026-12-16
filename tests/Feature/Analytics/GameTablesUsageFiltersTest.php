<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Analytics;

use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\GenreCatalogInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Tests\Support\Analytics\UsageFilterTestCase;

/**
 * The filters of the public lists (core#944): the catalogue's slugs and keys, closed lists and the
 * open event filter. The deep link to a campaign is not a filter.
 */
final class GameTablesUsageFiltersTest extends UsageFilterTestCase
{
    protected ?string $moduleName = 'game-tables';

    public function test_the_table_lists_declare_their_filters(): void
    {
        GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema de ejemplo', 'slug' => 'sistema-de-ejemplo', 'is_active' => true]);
        GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema retirado', 'slug' => 'sistema-retirado', 'is_active' => false]);

        foreach (['GameTables/Index', 'GameTables/Calendar'] as $page) {
            $this->assertUsageFilters($page, [
                'system' => $this->activeSystemSlugs(),
                'genre' => $this->activeGenreKeys(),
                'format' => ['in_person', 'online', 'hybrid'],
                'status' => ['scheduled', 'full', 'in_progress', 'completed', 'cancelled'],
                'event' => null,
            ]);
        }
    }

    public function test_the_campaign_list_declares_its_filters_without_a_format(): void
    {
        GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema de ejemplo', 'slug' => 'sistema-de-ejemplo', 'is_active' => true]);

        $this->assertUsageFilters('Campaigns/Index', [
            'system' => $this->activeSystemSlugs(),
            'genre' => $this->activeGenreKeys(),
            'status' => ['recruiting', 'active', 'on_hold', 'completed'],
            'event' => null,
        ]);
    }

    public function test_no_other_page_declares_filters(): void
    {
        $this->assertNoUsageFilters('GameTables/Show');
        $this->assertNoUsageFilters('Campaigns/Show');
    }

    /**
     * @return list<string>
     */
    private function activeSystemSlugs(): array
    {
        return array_values(array_map(
            strval(...),
            GameSystemModel::query()->where('is_active', true)->pluck('slug')->all(),
        ));
    }

    /**
     * @return list<string>
     */
    private function activeGenreKeys(): array
    {
        return array_map(
            static fn ($genre): string => $genre->key,
            app(GenreCatalogInterface::class)->active(),
        );
    }
}
