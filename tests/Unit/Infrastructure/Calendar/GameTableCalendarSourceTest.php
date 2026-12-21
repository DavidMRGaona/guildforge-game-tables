<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Unit\Infrastructure\Calendar;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use App\Application\Calendar\DTOs\CalendarEntryReferenceDTO;
use App\Domain\Calendar\Enums\CalendarSourceColor;
use DateTimeImmutable;
use Modules\GameTables\Application\DTOs\GameTableListDTO;
use Modules\GameTables\Application\Services\GameTableQueryServiceInterface;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Infrastructure\Calendar\GameTableCalendarSource;
use Tests\TestCase;

final class GameTableCalendarSourceTest extends TestCase
{
    public function test_source_type_is_game_table(): void
    {
        $source = new GameTableCalendarSource($this->createStub(GameTableQueryServiceInterface::class));

        $this->assertSame('game-table', $source->sourceType());
    }

    public function test_color_is_accent(): void
    {
        $source = new GameTableCalendarSource($this->createStub(GameTableQueryServiceInterface::class));

        $this->assertSame(CalendarSourceColor::Accent, $source->color());
    }

    public function test_find_by_date_range_maps_dto_to_calendar_entry(): void
    {
        $dto = $this->makeListDTO([
            'id' => 'table-1',
            'title' => 'Epic Adventure',
            'slug' => 'epic-adventure',
            'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
            'durationMinutes' => 120,
        ]);

        $queryService = $this->createMock(GameTableQueryServiceInterface::class);
        $queryService->expects($this->once())
            ->method('getUpcomingTables')
            ->willReturn([$dto]);

        $source = new GameTableCalendarSource($queryService);

        $entries = $source->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        $this->assertCount(1, $entries);

        /** @var CalendarEntryDTO $entry */
        $entry = $entries[0];

        $this->assertSame('table-1', $entry->id);
        $this->assertSame('game-table', $entry->sourceType);
        $this->assertSame('Epic Adventure', $entry->title);
        $this->assertEquals(new DateTimeImmutable('2026-09-15 10:00:00'), $entry->start);
        $this->assertEquals(new DateTimeImmutable('2026-09-15 12:00:00'), $entry->end);
        $this->assertSame('/mesas/epic-adventure', $entry->url);
    }

    public function test_find_entry_maps_the_listed_table(): void
    {
        $queryService = $this->createMock(GameTableQueryServiceInterface::class);
        $queryService->expects($this->once())
            ->method('findPubliclyListed')
            ->with('table-1')
            ->willReturn($this->makeListDTO([
                'id' => 'table-1',
                'title' => 'Epic Adventure',
                'slug' => 'epic-adventure',
                'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
                'durationMinutes' => 120,
            ]));

        $entry = (new GameTableCalendarSource($queryService))->findEntry('table-1');

        $this->assertInstanceOf(CalendarEntryDTO::class, $entry);
        $this->assertSame('table-1', $entry->id);
        $this->assertEquals(new DateTimeImmutable('2026-09-15 12:00:00'), $entry->end);
        $this->assertSame('/mesas/epic-adventure', $entry->url);
    }

    public function test_find_entry_is_null_when_the_table_is_not_listed(): void
    {
        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('findPubliclyListed')->willReturn(null);

        $this->assertNull((new GameTableCalendarSource($queryService))->findEntry('table-1'));
    }

    public function test_find_by_date_range_discards_entries_with_null_starts_at(): void
    {
        $dto = $this->makeListDTO([
            'slug' => 'no-start-date',
            'startsAt' => null,
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $source = new GameTableCalendarSource($queryService);

        $entries = $source->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        $this->assertCount(0, $entries);
    }

    public function test_find_by_date_range_discards_entries_with_null_slug(): void
    {
        $dto = $this->makeListDTO([
            'slug' => null,
            'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $source = new GameTableCalendarSource($queryService);

        $entries = $source->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        $this->assertCount(0, $entries);
    }

    public function test_find_by_date_range_details_include_expected_keys(): void
    {
        $dto = $this->makeListDTO([
            'slug' => 'pathfinder-session',
            'gameSystemName' => 'Pathfinder',
            'currentPlayers' => 3,
            'maxPlayers' => 6,
            'status' => TableStatus::Scheduled,
            'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
            'synopsis' => 'A perilous journey through the Mwangi Expanse.',
            'location' => 'Local de la asociación',
            'imagePublicId' => 'game-tables/2026/09/cover',
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $source = new GameTableCalendarSource($queryService);

        $entries = $source->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        $details = $entries[0]->details;

        $this->assertSame('Pathfinder', $details['gameSystemName']);
        $this->assertSame(3, $details['currentPlayers']);
        $this->assertSame(6, $details['maxPlayers']);
        $this->assertFalse($details['isFull']);
        $this->assertSame('scheduled', $details['status']);
        $this->assertSame([], $details['tags']);
        $this->assertSame('A perilous journey through the Mwangi Expanse.', $details['description']);
        $this->assertSame('Local de la asociación', $details['location']);
        $this->assertSame('game-tables/2026/09/cover', $details['imagePublicId']);
        $this->assertArrayNotHasKey('memberPrice', $details);
        $this->assertArrayNotHasKey('nonMemberPrice', $details);
    }

    public function test_details_fall_back_to_empty_description_and_null_media_when_table_has_none(): void
    {
        $dto = $this->makeListDTO([
            'synopsis' => null,
            'location' => null,
            'imagePublicId' => null,
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $details = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0]->details;

        $this->assertSame('', $details['description']);
        $this->assertNull($details['location']);
        $this->assertNull($details['imagePublicId']);
    }

    public function test_details_meta_lists_system_game_master_players_and_format_in_order(): void
    {
        $dto = $this->makeListDTO([
            'gameSystemName' => 'Pathfinder',
            'mainGameMasterName' => 'Alice',
            'currentPlayers' => 3,
            'maxPlayers' => 6,
            'tableFormat' => TableFormat::Online,
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $meta = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0]->details['meta'];

        $this->assertSame([
            ['icon' => 'dice', 'label' => __('game-tables::messages.calendar.meta.game_system'), 'value' => 'Pathfinder'],
            ['icon' => 'user', 'label' => __('game-tables::messages.calendar.meta.game_master'), 'value' => 'Alice'],
            ['icon' => 'users', 'label' => __('game-tables::messages.calendar.meta.players'), 'value' => '3/6'],
            ['icon' => 'monitor', 'label' => __('game-tables::messages.calendar.meta.format'), 'value' => TableFormat::Online->label()],
        ], $meta);
    }

    public function test_details_meta_marks_players_as_full_when_table_is_full(): void
    {
        $dto = $this->makeListDTO([
            'currentPlayers' => 6,
            'maxPlayers' => 6,
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $meta = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0]->details['meta'];

        $players = array_first(array_filter($meta, fn (array $row): bool => $row['icon'] === 'users'));

        $this->assertSame('6/6 · '.__('game-tables::messages.enums.table_status.full'), $players['value']);
    }

    // «Completa» set by hand: full whatever seats are left free (#184)
    public function test_a_table_marked_full_is_full_with_its_seats_still_counted(): void
    {
        $dto = $this->makeListDTO([
            'status' => TableStatus::Full,
            'currentPlayers' => 2,
            'maxPlayers' => 6,
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $details = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0]->details;

        $players = array_first(array_filter($details['meta'], fn (array $row): bool => $row['icon'] === 'users'));

        $this->assertTrue($details['isFull']);
        $this->assertSame('2/6 · '.__('game-tables::messages.enums.table_status.full'), $players['value']);
    }

    public function test_details_meta_skips_rows_without_a_value(): void
    {
        $dto = $this->makeListDTO([
            'gameSystemName' => '',
            'mainGameMasterName' => '',
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $meta = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0]->details['meta'];

        $this->assertSame(['users', 'monitor'], array_column($meta, 'icon'));
    }

    public function test_find_by_date_range_marks_details_as_full_when_current_players_reach_max(): void
    {
        $dto = $this->makeListDTO([
            'slug' => 'full-table',
            'currentPlayers' => 6,
            'maxPlayers' => 6,
            'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
        ]);

        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$dto]);

        $source = new GameTableCalendarSource($queryService);

        $entries = $source->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        $this->assertTrue($entries[0]->details['isFull']);
    }

    // A table of an event hangs from that event in the calendar (#387)
    public function test_an_entry_of_a_table_with_an_event_hangs_from_that_event(): void
    {
        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$this->makeListDTO(['eventId' => 'event-1'])]);

        $entry = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0];

        $this->assertInstanceOf(CalendarEntryReferenceDTO::class, $entry->parent);
        $this->assertSame('event', $entry->parent->sourceType);
        $this->assertSame('event-1', $entry->parent->id);
    }

    public function test_a_looked_up_entry_of_a_table_with_an_event_hangs_from_that_event(): void
    {
        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('findPubliclyListed')->willReturn($this->makeListDTO(['eventId' => 'event-1']));

        $entry = (new GameTableCalendarSource($queryService))->findEntry('table-1');

        $this->assertInstanceOf(CalendarEntryDTO::class, $entry);
        $this->assertSame('event-1', $entry->parent?->id);
    }

    public function test_an_entry_of_a_table_without_an_event_hangs_from_nothing(): void
    {
        $queryService = $this->createStub(GameTableQueryServiceInterface::class);
        $queryService->method('getUpcomingTables')->willReturn([$this->makeListDTO(['eventId' => null])]);

        $entry = (new GameTableCalendarSource($queryService))->findByDateRange(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        )[0];

        $this->assertNull($entry->parent);
    }

    public function test_children_icon_is_the_dice(): void
    {
        $source = new GameTableCalendarSource($this->createStub(GameTableQueryServiceInterface::class));

        $this->assertSame('dice', $source->childrenIcon());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeListDTO(array $overrides = []): GameTableListDTO
    {
        $defaults = [
            'id' => 'table-1',
            'title' => 'Default Table',
            'slug' => 'default-table',
            'gameSystemName' => 'Dungeons & Dragons',
            'startsAt' => new DateTimeImmutable('2026-09-15 10:00:00'),
            'durationMinutes' => 180,
            'tableFormat' => TableFormat::InPerson,
            'tableType' => TableType::OneShot,
            'status' => TableStatus::Scheduled,
            'location' => 'Sala 1',
            'onlineUrl' => null,
            'minPlayers' => 2,
            'maxPlayers' => 6,
            'currentPlayers' => 2,
            'isPublished' => true,
            'mainGameMasterName' => 'Game Master',
            'eventId' => null,
            'eventTitle' => null,
            'imagePublicId' => null,
            'synopsis' => null,
        ];

        $data = array_merge($defaults, $overrides);

        return new GameTableListDTO(
            id: $data['id'],
            title: $data['title'],
            slug: $data['slug'],
            gameSystemName: $data['gameSystemName'],
            startsAt: $data['startsAt'],
            durationMinutes: $data['durationMinutes'],
            tableFormat: $data['tableFormat'],
            tableType: $data['tableType'],
            status: $data['status'],
            location: $data['location'],
            onlineUrl: $data['onlineUrl'],
            minPlayers: $data['minPlayers'],
            maxPlayers: $data['maxPlayers'],
            currentPlayers: $data['currentPlayers'],
            isPublished: $data['isPublished'],
            mainGameMasterName: $data['mainGameMasterName'],
            eventId: $data['eventId'],
            eventTitle: $data['eventTitle'],
            imagePublicId: $data['imagePublicId'],
            synopsis: $data['synopsis'],
        );
    }
}
