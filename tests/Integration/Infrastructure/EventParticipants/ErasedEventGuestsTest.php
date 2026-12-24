<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Infrastructure\EventParticipants;

use App\Application\EventParticipants\DTOs\ErasedEventGuestDTO;
use App\Application\EventParticipants\DTOs\EventGuestDTO;
use App\Application\EventParticipants\DTOs\EventParticipantsDTO;
use App\Application\EventParticipants\Enums\EventParticipantsOutcome;
use App\Application\EventParticipants\Services\ErasedEventGuestsInterface;
use App\Application\EventParticipants\Services\EventParticipantsInterface;
use App\Application\EventParticipants\Services\EventParticipantSourceRegistryInterface;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GameTables\Domain\Repositories\ParticipantRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Domain\ValueObjects\ParticipantId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\PastGuestAnonymizer;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\EventParticipants\FakeEventParticipantSource;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A guest at several tables of an event is one person while their address is there, and goes on being
 * one once it is erased (core#1281). Read with the core's own reader, as a report does.
 */
final class ErasedEventGuestsTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    private const string ADDRESS = 'jane@example.test';

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->event = EventModel::factory()->create();
    }

    public function test_a_guest_at_several_tables_counts_once_as_each_table_is_erased(): void
    {
        $guests = $this->guestAtTables(4);
        $this->guest($this->eventTable(), 'john@example.test');
        $this->assertTotal(2);

        foreach ($guests as $guest) {
            $this->erase(ParticipantModel::query()->whereKey($guest->id));

            $this->assertTotal(2);
        }

        $this->assertSame([true, true, true, false], $this->marksOf($guests));
    }

    public function test_the_retention_period_erases_table_after_table_without_changing_the_total(): void
    {
        $this->guestAtTables(4);
        $this->guest($this->eventTable(), 'john@example.test');
        ParticipantModel::query()->toBase()->update(['created_at' => now()->subYear()]);

        $erased = $this->app->make(PastGuestAnonymizer::class)->endedBefore(now()->subDays(90)->toDateTimeImmutable());

        $this->assertSame(['guests' => 5, 'directors' => 0, 'failed' => 0], $erased);
        $this->assertTotal(2);
        $this->assertSame(3, $this->marked());
    }

    public function test_an_erasure_request_erases_every_table_at_once_without_changing_the_total(): void
    {
        $this->guestAtTables(4);
        $this->guest($this->eventTable(), 'john@example.test');

        $erased = $this->app->make(PersonalDataReaderInterface::class)->eraseFor(PersonalDataSubject::forEmail(self::ADDRESS));

        $this->assertSame([], $erased->failedSources);
        $this->assertTotal(2);
        $this->assertSame(3, $this->marked());
    }

    /** A table to come may still be cancelled, and the person would go with it */
    public function test_the_table_already_played_is_the_one_that_goes_on_counting(): void
    {
        $toCome = $this->eventTable(['status' => 'scheduled', 'starts_at' => now()->addDay()]);
        $guests = [$this->guest($toCome, self::ADDRESS), $this->guest($this->eventTable(), self::ADDRESS)];

        $this->erase($this->guests());

        $this->assertSame([true, false], $this->marksOf($guests));
        $toCome->update(['status' => 'cancelled']);
        $this->assertTotal(1);
    }

    public function test_a_guest_who_also_came_with_their_account_counts_as_the_account(): void
    {
        $account = UserModel::factory()->create(['email' => self::ADDRESS]);
        $this->makeParticipant($this->eventTable(), ['user_id' => $account->id]);
        $guests = $this->guestAtTables(2);
        $this->assertTotal(1);

        $this->erase($this->guests());

        $this->assertTotal(1);
        $this->assertSame([true, true], $this->marksOf($guests));
    }

    public function test_an_account_erased_with_what_it_signed_up_as_a_guest_counts_once(): void
    {
        $account = UserModel::factory()->create(['email' => self::ADDRESS]);
        $this->makeParticipant($this->eventTable(), ['user_id' => $account->id]);
        $this->guestAtTables(2);
        $this->assertTotal(1);

        $erased = $this->app->make(PersonalDataReaderInterface::class)
            ->eraseFor(PersonalDataSubject::forAccount((string) $account->id, self::ADDRESS));

        $this->assertSame([], $erased->failedSources);
        $this->assertTotal(1);
    }

    /** The place it withdraws is never the one that counts for the ones it keeps */
    public function test_a_place_the_erasure_withdraws_does_not_count_for_the_others(): void
    {
        $account = UserModel::factory()->create(['name' => 'Jane Doe', 'display_name' => 'Jane', 'email' => self::ADDRESS]);
        $played = $this->guest($this->eventTable(), self::ADDRESS);
        $toCome = $this->guest($this->eventTable(['status' => 'scheduled', 'starts_at' => now()->addDay()]), self::ADDRESS);
        $this->assertTotal(1);

        $this->app->make(PersonalDataReaderInterface::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id, self::ADDRESS));

        $this->assertSame('cancelled', $toCome->refresh()->status->value);
        $this->assertSame([false, false], $this->marksOf([$played, $toCome]));
        $this->assertTotal(1);
    }

    public function test_a_guest_of_two_events_counts_in_each(): void
    {
        $other = EventModel::factory()->create();
        $this->guestAtTables(2);
        $this->guest($this->eventTable(['event_id' => $other->id]), self::ADDRESS);
        $this->guest($this->eventTable(['event_id' => $other->id]), self::ADDRESS);

        $this->erase($this->guests());

        $this->assertTotal(1);
        $this->assertTotal(1, $other);
        $this->assertSame(2, $this->marked());
    }

    /** Another module still names the address, so the person counts there */
    public function test_a_guest_another_module_still_names_counts_there(): void
    {
        $fake = new FakeEventParticipantSource;
        $fake->set($this->event->id, new EventParticipantsDTO(guests: [new EventGuestDTO('registration', 'Jane', 'Jane@Example.test')]));
        $this->app->instance(FakeEventParticipantSource::class, $fake);
        $this->app->make(EventParticipantSourceRegistryInterface::class)->register(FakeEventParticipantSource::class);
        $guests = $this->guestAtTables(2);
        $this->assertTotal(1);

        $this->erase($this->guests());

        $this->assertTotal(1);
        $this->assertSame([true, true], $this->marksOf($guests));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function whoeverWasNotAGuestOfTheEvent(): array
    {
        return [
            'on the waiting list' => [['status' => 'waiting_list', 'waiting_list_position' => 1], []],
            'cancelled' => [['status' => 'cancelled'], []],
            'who did not come' => [['status' => 'no_show'], []],
            'a spectator' => [['role' => 'spectator'], []],
            'who never confirmed the address' => [['email_confirmed_at' => null], []],
            'with a mistyped address' => [['email' => 'jane-at-example'], []],
            'at a cancelled table' => [[], ['status' => 'cancelled']],
            'at a draft' => [[], ['status' => 'draft']],
            'at a table without an event' => [[], ['event_id' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $registration
     * @param  array<string, mixed>  $table
     */
    #[DataProvider('whoeverWasNotAGuestOfTheEvent')]
    public function test_only_the_guests_the_event_counted_are_asked_about(array $registration, array $table): void
    {
        $asked = $this->spyOnTheCore();
        $played = $this->guest($this->eventTable(), self::ADDRESS);
        $other = $this->guest($this->eventTable($table), self::ADDRESS, $registration);

        $this->erase(ParticipantModel::query()->whereKey($other->id));

        $this->assertSame([], $asked->calls);
        $this->assertNotNull($other->refresh()->anonymized_at);
        $this->assertSame([false, false], $this->marksOf([$played, $other]));
    }

    /** Asked before that, each row would find another one still named */
    public function test_the_core_is_asked_once_with_every_row_emptied(): void
    {
        $asked = $this->spyOnTheCore();
        $this->guestAtTables(3);

        $this->erase($this->guests());

        $this->assertCount(1, $asked->calls);
        $this->assertCount(3, $asked->calls[0]);
        $this->assertSame([[$this->event->id, self::ADDRESS]], array_values(array_unique(array_map(
            static fn (ErasedEventGuestDTO $guest): array => [$guest->eventId, $guest->email],
            $asked->calls[0],
        ), SORT_REGULAR)));
        $this->assertSame([0], $asked->addressesLeft);
    }

    public function test_more_guests_than_one_batch_takes_count_once_each(): void
    {
        foreach ([$this->eventTable(), $this->eventTable()] as $table) {
            ParticipantModel::query()->insert(array_map(static fn (int $number): array => [
                'id' => (string) Str::uuid(),
                'game_table_id' => $table->id,
                'email' => "guest-{$number}@example.test",
                'role' => 'player',
                'status' => 'confirmed',
                'email_confirmed_at' => now(),
            ], range(1, 501)));
        }
        $this->assertTotal(501);

        $this->erase($this->guests());

        $this->assertTotal(501);
        $this->assertSame(501, $this->marked());
    }

    public function test_every_table_keeps_its_players(): void
    {
        $guests = $this->guestAtTables(3);
        $participants = $this->app->make(ParticipantRepositoryInterface::class);
        $players = static fn (): array => array_map(
            static fn (ParticipantModel $guest): int => $participants->countConfirmedPlayers(new GameTableId($guest->game_table_id)),
            $guests,
        );
        $this->assertSame([1, 1, 1], $players());

        $this->erase($this->guests());

        $this->assertSame(2, $this->marked());
        $this->assertSame([1, 1, 1], $players());
    }

    public function test_erasing_again_changes_nothing(): void
    {
        $this->guestAtTables(3);
        $this->erase($this->guests());
        $rows = $this->rows();

        $this->travel(1)->days();
        $asked = $this->spyOnTheCore();
        $this->erase($this->guests());

        $this->assertEquals($rows, $this->rows());
        $this->assertSame([], $asked->calls);
        $this->assertTotal(1);
    }

    /** By a save that got past every guard */
    public function test_an_address_written_again_on_erased_rows_goes_and_the_marks_stay(): void
    {
        $guests = $this->guestAtTables(3);
        $this->erase($this->guests());
        $marks = $this->marksOf($guests);
        $writeAgain = fn (): int => $this->guests()->toBase()->update(['email' => self::ADDRESS]);

        $writeAgain();
        DB::transaction(fn (): int => $this->app->make(PersonalDataEraser::class)->eraseLeftovers());
        $this->assertSame($marks, $this->marksOf($guests));
        $this->assertTotal(1);

        $writeAgain();
        $this->erase($this->guests());
        $this->assertSame($marks, $this->marksOf($guests));
        $this->assertTotal(1);
    }

    /** Whoever read the registration before the erasure and saves it after does not know of the mark */
    public function test_a_registration_read_before_the_erasure_does_not_take_the_mark_away(): void
    {
        $guests = $this->guestAtTables(2);
        $participants = $this->app->make(ParticipantRepositoryInterface::class);
        $stale = array_map(static fn (ParticipantModel $guest) => $participants->findOrFail(new ParticipantId($guest->id)), $guests);
        $this->erase($this->guests());
        $marks = $this->marksOf($guests);

        foreach ($stale as $participant) {
            $participants->save($participant);
        }

        $this->assertSame($marks, $this->marksOf($guests));
        $this->assertTotal(1);
    }

    private function assertTotal(int $expected, ?EventModel $event = null): void
    {
        $read = $this->app->make(EventParticipantsInterface::class)->participantsOf(($event ?? $this->event)->id);

        $this->assertSame([EventParticipantsOutcome::Read, $expected], [$read->outcome, $read->totalCount()]);
    }

    /**
     * @param  Builder<ParticipantModel>  $guests
     */
    private function erase(Builder $guests): void
    {
        DB::transaction(fn (): int => $this->app->make(PersonalDataEraser::class)->eraseGuests($guests));
    }

    /**
     * @return Builder<ParticipantModel>
     */
    private function guests(): Builder
    {
        return ParticipantModel::query()->whereNull('user_id');
    }

    /**
     * The same guest, with a confirmed place at each table of the event.
     *
     * @return list<ParticipantModel>
     */
    private function guestAtTables(int $tables): array
    {
        return array_map(fn (): ParticipantModel => $this->guest($this->eventTable(), self::ADDRESS), range(1, $tables));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function guest(GameTableModel $table, string $email, array $overrides = []): ParticipantModel
    {
        return $this->makeParticipant($table, ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => $email, ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function eventTable(array $overrides = []): GameTableModel
    {
        return $this->makeTable(['event_id' => $this->event->id, 'status' => 'completed', 'starts_at' => now()->subYear(), ...$overrides]);
    }

    /**
     * @param  list<ParticipantModel>  $guests
     * @return list<bool>
     */
    private function marksOf(array $guests): array
    {
        return array_map(static fn (ParticipantModel $guest): bool => $guest->refresh()->counted_elsewhere, $guests);
    }

    private function marked(): int
    {
        return ParticipantModel::query()->where('counted_elsewhere', true)->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return array_values(DB::table('gametables_participants')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all());
    }

    /**
     * Stands for the core and keeps what it is asked, and how many rows hold an address by then.
     *
     * @return ErasedEventGuestsInterface&object{calls: list<list<ErasedEventGuestDTO>>, addressesLeft: list<int>}
     */
    private function spyOnTheCore(): ErasedEventGuestsInterface
    {
        $spy = new class implements ErasedEventGuestsInterface
        {
            /** @var list<list<ErasedEventGuestDTO>> */
            public array $calls = [];

            /** @var list<int> */
            public array $addressesLeft = [];

            public function countedAlready(array $guests): array
            {
                $this->calls[] = $guests;
                $this->addressesLeft[] = ParticipantModel::query()->whereNotNull('email')->count();

                return [];
            }
        };
        $this->app->instance(ErasedEventGuestsInterface::class, $spy);

        return $spy;
    }
}
