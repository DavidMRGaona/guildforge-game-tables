<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Unit\Infrastructure\Calendar;

use Modules\GameTables\Application\Services\GameTableQueryServiceInterface;
use Modules\GameTables\Infrastructure\Calendar\GameTableCalendarSource;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The calendar counts the games of an event inside its block with this label (#387).
 */
final class GameTableCalendarChildrenLabelTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    public function test_it_counts_one_game(): void
    {
        $this->app->setLocale('es');

        $this->assertSame('1 partida', $this->source()->childrenLabel(1));
    }

    public function test_it_counts_several_games(): void
    {
        $this->app->setLocale('es');

        $this->assertSame('2 partidas', $this->source()->childrenLabel(2));
    }

    public function test_it_follows_the_locale(): void
    {
        $this->app->setLocale('en');

        $this->assertSame('1 game', $this->source()->childrenLabel(1));
        $this->assertSame('3 games', $this->source()->childrenLabel(3));
    }

    private function source(): GameTableCalendarSource
    {
        return new GameTableCalendarSource($this->createStub(GameTableQueryServiceInterface::class));
    }
}
