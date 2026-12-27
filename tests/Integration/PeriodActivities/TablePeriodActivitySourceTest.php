<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PeriodActivities;

use App\Application\PeriodActivities\Contracts\PeriodActivitySourceInterface;
use App\Application\PeriodActivities\DTOs\PeriodActivityDTO;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PeriodActivities\AttendanceBasis;
use App\Domain\PeriodActivities\Exceptions\InvalidPeriodActivityException;
use App\Domain\PeriodActivities\PeriodActivityAccess;
use App\Domain\PeriodActivities\PeriodActivityKind;
use App\Domain\PeriodActivities\PeriodActivityRule;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Infrastructure\PeriodActivities\TablePeriodActivitySource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Modules\GameTables\Tests\Support\ReadsPeriodActivities;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PeriodActivities\PeriodActivitySourceTestCase;

/**
 * Tables on their own as activities of a period (core#1021), with who played and who ran them.
 */
final class TablePeriodActivitySourceTest extends PeriodActivitySourceTestCase
{
    use BuildsTablesAndCampaigns;
    use ReadsPeriodActivities;

    protected ?string $moduleName = 'game-tables';

    protected function periodActivitySource(): PeriodActivitySourceInterface
    {
        return $this->app->make(TablePeriodActivitySource::class);
    }

    protected function createPeriodActivity(DateTimeImmutable $startsAt): string
    {
        $table = $this->table(['starts_at' => $startsAt]);
        $this->makeParticipant($table, ['user_id' => UserModel::factory()->create()->id]);
        $this->makeParticipant($table, ['first_name' => 'Jane', 'email' => 'jane@example.test']);
        $this->directTable($this->makeDirector(['user_id' => UserModel::factory()->create()->id]), $table);
        $this->directTable($this->makeDirector(['first_name' => 'John']), $table);

        return $table->id;
    }

    protected function createUncountedPeriodActivity(DateTimeImmutable $startsAt): string
    {
        return $this->table(['starts_at' => $startsAt, 'status' => 'cancelled'])->id;
    }

    public function test_a_table_says_what_when_and_where_it_was_played(): void
    {
        $event = EventModel::factory()->create();
        $table = $this->table([
            'title' => 'La cripta olvidada',
            'starts_at' => $this->at('2026-05-16 17:00'),
            'duration_minutes' => 210,
            'location' => 'Centro cívico',
            'event_id' => $event->id,
        ]);

        $activity = $this->only();

        $this->assertSame('game-tables.table', $this->periodActivitySource()->type());
        $this->assertSame($table->id, $activity->id);
        $this->assertSame(PeriodActivityKind::GameSession, $activity->kind);
        $this->assertSame('La cripta olvidada', $activity->title);
        $this->assertSame($this->at('2026-05-16 17:00')->getTimestamp(), $activity->startsAt->getTimestamp());
        $this->assertSame($this->at('2026-05-16 20:30')->getTimestamp(), $activity->endsAt?->getTimestamp());
        $this->assertSame('Centro cívico', $activity->place);
        $this->assertSame((string) $event->id, $activity->eventId);
        $this->assertSame([$table->game_system_id, 'Sistema de prueba'], [$activity->gameSystem?->id, $activity->gameSystem?->name]);
        $this->assertNull($activity->campaign);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function neverHeld(): iterable
    {
        yield 'a draft' => [['status' => 'draft']];
        yield 'cancelled' => [['status' => 'cancelled']];
        yield 'not published' => [['is_published' => false]];
        yield 'completed and withdrawn' => [['status' => 'completed', 'is_published' => false]];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('neverHeld')]
    public function test_what_the_site_does_not_list_is_not_an_activity(array $attributes): void
    {
        $this->table($attributes);

        $this->assertSame([], $this->periodActivitySource()->activities($this->year()));
    }

    public function test_a_campaign_session_is_told_by_its_own_source(): void
    {
        $this->table(['campaign_id' => $this->makeCampaign()->id]);

        $this->assertSame([], $this->periodActivitySource()->activities($this->year()));
    }

    public function test_players_with_an_account_and_guests_attended_a_completed_table(): void
    {
        [$ana, $luis] = [$this->account(), $this->account()];
        $table = $this->table(['status' => 'completed']);
        $this->makeParticipant($table, ['user_id' => $ana->id]);
        $this->makeParticipant($table, ['user_id' => $luis->id]);
        $this->makeParticipant($table, ['first_name' => 'Jane', 'email' => 'jane@example.test']);

        $attendance = $this->only()->attendance;

        $this->assertSame(AttendanceBasis::Actual, $attendance->basis);
        $this->assertPeople([$ana, $luis], 1, $attendance->people);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statusesBeforeTheEnd(): iterable
    {
        yield 'scheduled' => ['scheduled'];
        yield 'full' => ['full'];
        yield 'in progress' => ['in_progress'];
    }

    #[DataProvider('statusesBeforeTheEnd')]
    public function test_until_it_is_completed_only_who_had_a_seat_is_known(string $status): void
    {
        $ana = $this->account();
        $table = $this->table(['status' => $status]);
        $this->makeParticipant($table, ['user_id' => $ana->id]);
        $this->makeParticipant($table, ['first_name' => 'Jane']);

        $attendance = $this->only()->attendance;

        $this->assertSame(AttendanceBasis::ConfirmedRegistrations, $attendance->basis);
        $this->assertPeople([$ana], 1, $attendance->people);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function countedStatuses(): iterable
    {
        yield 'completed' => ['completed'];
        yield 'not completed' => ['in_progress'];
    }

    #[DataProvider('countedStatuses')]
    public function test_no_shows_spectators_and_whoever_had_no_seat_did_not_attend(string $status): void
    {
        $table = $this->table(['status' => $status]);
        foreach (['no_show', 'pending', 'waiting_list', 'cancelled', 'rejected', 'expired'] as $without) {
            $this->makeParticipant($table, ['user_id' => $this->account()->id, 'status' => $without]);
            $this->makeParticipant($table, ['first_name' => 'Jane', 'status' => $without]);
        }
        $this->makeParticipant($table, ['user_id' => $this->account()->id, 'role' => 'spectator']);
        $this->makeParticipant($table, ['first_name' => 'John', 'role' => 'spectator']);

        // Nobody is a known 0, never an unknown attendance
        $this->assertPeople([], 0, $this->only()->attendance->people);
    }

    /** The place held for an email nobody confirmed yet lapses on its own: it is no registration */
    public function test_a_guest_who_never_confirmed_the_email_does_not_count(): void
    {
        $table = $this->table(['status' => 'scheduled']);
        $this->makeParticipant($table, ['email' => 'unconfirmed@example.test', 'email_confirmed_at' => null, 'confirmation_mode' => 'hold']);
        $this->makeParticipant($table, ['email' => 'jane@example.test']);

        $this->assertPeople([], 1, $this->only()->attendance->people);
    }

    /** Registrations are counted, not whom a mail can reach */
    public function test_the_figure_stays_when_the_data_of_the_guests_is_erased(): void
    {
        $ana = $this->account();
        $table = $this->table(['status' => 'completed']);
        $this->makeParticipant($table, ['user_id' => $ana->id]);
        $this->makeParticipant($table, ['first_name' => 'Jane', 'email' => 'jane@example.test']);
        $this->makeParticipant($table, ['first_name' => 'John', 'email' => 'john@example.test']);
        $this->makeParticipant($table, ['first_name' => 'Mary', 'email' => null]);
        $this->assertPeople([$ana], 3, $this->only()->attendance->people);

        $erased = $this->app->make(PersonalDataReaderInterface::class)->eraseFor(PersonalDataSubject::forEmail('jane@example.test'));
        $this->assertSame([], $erased->failedSources);
        $this->assertPeople([$ana], 3, $this->only()->attendance->people);

        $this->app->make(PersonalDataEraser::class)->eraseGuests(ParticipantModel::query());
        $this->assertSame(0, ParticipantModel::query()->whereNotNull('email')->count());
        $this->assertPeople([$ana], 3, $this->only()->attendance->people);
    }

    /** Through the core's reader, as a report gets it */
    public function test_the_figures_stay_when_accounts_are_deactivated_or_anonymized(): void
    {
        [$active, $deactivated, $anonymized] = [$this->account(), $this->account(), $this->account()];
        [$director, $goneDirector] = [$this->account(), $this->account()];
        $table = $this->table(['status' => 'completed']);
        foreach ([$active, $deactivated, $anonymized] as $player) {
            $this->makeParticipant($table, ['user_id' => $player->id]);
        }
        foreach ([$director, $goneDirector] as $account) {
            $this->directTable($this->makeDirector(['user_id' => $account->id]), $table);
        }
        $before = $this->onlyReadByTheCore();
        $this->assertSame([3, 2], [$before->attendance->people?->count(), $before->volunteers?->count()]);

        $deactivated->delete();
        $director->delete();
        $this->app->make(UserServiceInterface::class)->anonymize((string) $anonymized->id);
        $this->app->make(UserServiceInterface::class)->anonymize((string) $goneDirector->id);

        $after = $this->onlyReadByTheCore();
        $this->assertNotNull($after->attendance->people);
        $this->assertNotNull($after->volunteers);
        $this->assertSame([3, 2], [$after->attendance->people->count(), $after->volunteers->count()]);
        $this->assertEqualsCanonicalizing([(string) $active->id, (string) $deactivated->id], $after->attendance->people->userIds);
        $this->assertSame([0, 1], [$after->attendance->people->guests, $after->attendance->people->unidentified]);
        $this->assertSame([(string) $director->id], $after->volunteers->userIds);
        $this->assertSame([0, 1], [$after->volunteers->guests, $after->volunteers->unidentified]);
    }

    /**
     * Somebody ran it, and nobody wrote down who: a report would tell a 0 as a fact. No type of table says
     * that nobody runs it.
     */
    #[DataProvider('tableTypes')]
    public function test_who_ran_a_table_with_no_director_written_down_is_not_known(string $type): void
    {
        $this->makeParticipant($this->table(['table_type' => $type, 'status' => 'completed']), ['user_id' => $this->account()->id]);

        $this->assertNull($this->only()->volunteers);
        $activity = $this->onlyReadByTheCore();
        $this->assertNull($activity->volunteers);
        $this->assertSame(1, $activity->attendance->people?->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tableTypes(): iterable
    {
        foreach (TableType::cases() as $type) {
            yield $type->value => [$type->value];
        }
    }

    /** Taking the only director away tells who did not run it, never that nobody did */
    public function test_who_ran_a_table_is_not_known_once_its_only_director_is_taken_away(): void
    {
        $director = $this->makeDirector(['user_id' => $this->account()->id]);
        $table = $this->table();
        $this->directTable($director, $table);
        $this->assertSame(1, $this->only()->volunteers?->count());

        $table->gameMasters()->detach($director->id);

        $this->assertNull($this->only()->volunteers);
    }

    /** Only a figure is ever shown, so whoever hides their name counts, and whoever has no account */
    public function test_whoever_runs_the_table_volunteers_even_with_a_hidden_name_or_no_account(): void
    {
        [$shown, $hidden] = [$this->account(), $this->account()];
        $table = $this->table();
        $this->directTable($this->makeDirector(['user_id' => $shown->id]), $table);
        $this->directTable($this->makeDirector(['user_id' => $hidden->id, 'is_name_public' => false, 'role' => 'co_gm']), $table);
        $this->directTable($this->makeDirector(['first_name' => 'John', 'email' => 'john@example.test']), $table);
        $this->directTable($this->makeDirector(['first_name' => 'Jane', 'is_name_public' => false]), $table);

        $activity = $this->only();

        $this->assertPeople([$shown, $hidden], 2, $activity->volunteers);
        $this->assertPeople([], 0, $activity->attendance->people);
    }

    public function test_directors_without_an_account_count_the_same_once_their_data_is_erased(): void
    {
        $director = $this->makeDirector(['first_name' => 'John', 'email' => 'john@example.test']);
        $this->directTable($director, $this->table());

        $this->app->make(PersonalDataEraser::class)->eraseExternalDirectors($director->newQuery());

        $this->assertNull($director->refresh()->email);
        $this->assertPeople([], 1, $this->only()->volunteers);
    }

    /**
     * The record of the director outlives the account, so the figure does not go down: they took part, and
     * whether they were a member is not known. Never somebody without an account, as an external director is.
     */
    public function test_a_director_whose_account_was_deleted_counts_as_unidentified(): void
    {
        $account = $this->account();
        $table = $this->table();
        $this->directTable($this->makeDirector(['user_id' => $account->id]), $table);
        $this->directTable($this->makeDirector(['first_name' => 'John', 'role' => 'co_gm']), $table);

        $account->forceDelete();

        $this->assertPeople([], 1, $this->only()->volunteers, unidentified: 1);
    }

    /** The core's reader hands it on as it is */
    public function test_a_report_gets_the_director_of_a_deleted_account_as_unidentified(): void
    {
        $account = $this->account();
        $this->directTable($this->makeDirector(['user_id' => $account->id]), $this->table());

        $account->forceDelete();

        $this->assertPeople([], 0, $this->onlyReadByTheCore()->volunteers, unidentified: 1);
    }

    public function test_two_records_of_a_deleted_account_volunteer_once_and_those_of_two_accounts_twice(): void
    {
        [$ana, $luis] = [$this->account(), $this->account()];
        $table = $this->table();
        $this->directTable($this->makeDirector(['user_id' => $ana->id]), $table);
        $this->directTable($this->makeDirector(['user_id' => $ana->id, 'role' => 'co_gm']), $table);
        $this->directTable($this->makeDirector(['user_id' => $luis->id, 'role' => 'co_gm']), $table);

        $ana->forceDelete();
        $this->assertPeople([$luis], 0, $this->only()->volunteers, unidentified: 1);

        $luis->forceDelete();
        $this->assertPeople([], 0, $this->only()->volunteers, unidentified: 2);
    }

    public function test_an_anonymized_account_deleted_later_still_counts_as_unidentified(): void
    {
        $account = $this->account();
        $this->directTable($this->makeDirector(['user_id' => $account->id]), $this->table());
        $this->app->make(UserServiceInterface::class)->anonymize((string) $account->id);

        UserModel::withTrashed()->findOrFail($account->id)->forceDelete();

        $this->assertPeople([], 0, $this->only()->volunteers, unidentified: 1);
    }

    public function test_an_account_with_two_director_records_volunteers_once(): void
    {
        $ana = $this->account();
        $table = $this->table();
        $this->directTable($this->makeDirector(['user_id' => $ana->id]), $table);
        $this->directTable($this->makeDirector(['user_id' => $ana->id, 'role' => 'co_gm']), $table);

        $this->assertPeople([$ana], 0, $this->only()->volunteers);
    }

    #[DataProvider('countedStatuses')]
    public function test_whoever_runs_the_table_and_holds_a_seat_too_is_a_volunteer_alone(string $status): void
    {
        [$director, $player] = [$this->account(), $this->account()];
        $table = $this->table(['status' => $status]);
        $this->directTable($this->makeDirector(['user_id' => $director->id, 'is_name_public' => false]), $table);
        $this->makeParticipant($table, ['user_id' => $director->id]);
        $this->makeParticipant($table, ['user_id' => $player->id]);

        $activity = $this->only();

        $this->assertPeople([$director], 0, $activity->volunteers);
        $this->assertPeople([$player], 0, $activity->attendance->people);
    }

    /** Running one table takes nothing away from playing at another */
    public function test_whoever_runs_a_table_attends_the_ones_they_play(): void
    {
        $ana = $this->account();
        $this->directTable($this->makeDirector(['user_id' => $ana->id]), $this->table(['starts_at' => $this->at('2026-05-16 10:00')]));
        $this->makeParticipant($this->table(['starts_at' => $this->at('2026-05-16 17:00')]), ['user_id' => $ana->id]);

        [$ran, $played] = $this->periodActivitySource()->activities($this->year());

        $this->assertPeople([$ana], 0, $ran->volunteers);
        $this->assertPeople([], 0, $ran->attendance->people);
        $this->assertNull($played->volunteers);
        $this->assertPeople([$ana], 0, $played->attendance->people);
    }

    public function test_no_name_nor_address_is_even_read(): void
    {
        $this->createPeriodActivity($this->at('2026-05-16 17:00'));

        $this->assertReadsNobodysData();
    }

    /**
     * @return iterable<string, array{string, PeriodActivityAccess}>
     */
    public static function registrationTypes(): iterable
    {
        yield 'everyone' => ['everyone', PeriodActivityAccess::Open];
        yield 'members only' => ['members_only', PeriodActivityAccess::MembersOnly];
        yield 'by invitation' => ['invite', PeriodActivityAccess::InviteOnly];
    }

    #[DataProvider('registrationTypes')]
    public function test_its_registrations_tell_who_could_take_part(string $registrationType, PeriodActivityAccess $access): void
    {
        $this->table(['registration_type' => $registrationType]);

        $this->assertSame($access, $this->only()->access);
    }

    /**
     * @return iterable<string, array{string, ?string, ?string, ?string}>
     */
    public static function places(): iterable
    {
        yield 'in person' => ['in_person', 'Centro cívico', null, 'Centro cívico'];
        yield 'in person without a place' => ['in_person', null, null, null];
        yield 'online' => ['online', null, 'https://example.test/sala', 'En línea'];
        yield 'online with a blank place' => ['online', '  ', null, 'En línea'];
        yield 'online with a place' => ['online', 'Centro cívico', null, 'Centro cívico'];
        yield 'hybrid' => ['hybrid', 'Centro cívico', 'https://example.test/sala', 'Centro cívico'];
        yield 'hybrid without a place: some played somewhere nobody wrote down' => ['hybrid', null, 'https://example.test/sala', null];
    }

    #[DataProvider('places')]
    public function test_the_place_is_the_one_the_site_shows(string $format, ?string $location, ?string $onlineUrl, ?string $place): void
    {
        $this->table(['table_format' => $format, 'location' => $location, 'online_url' => $onlineUrl]);

        $this->assertSame($place, $this->only()->place);
    }

    public function test_an_online_table_is_told_in_the_language_of_the_site(): void
    {
        $this->table(['table_format' => 'online']);
        $this->app->setLocale('en');

        $this->assertSame('Online', $this->only()->place);
        $this->assertSame('Games', $this->periodActivitySource()->label());
    }

    /** The module keeps no prices, and what the event costs is not what its tables do */
    public function test_the_price_is_unknown_never_free(): void
    {
        $this->table(['event_id' => EventModel::factory()->create(['member_price' => '5.00', 'non_member_price' => '8.00'])->id]);

        $this->assertNull($this->only()->price);
    }

    /** A duration is time that goes by, so the hour lived twice in October does not shorten it */
    public function test_the_end_is_right_across_the_clock_change_with_storage_in_madrid(): void
    {
        $this->storeInMadrid();
        $this->table(['starts_at' => new DateTimeImmutable('2026-10-25 01:30 +02:00'), 'duration_minutes' => 120]);

        $activity = $this->only();

        $this->assertSame((new DateTimeImmutable('2026-10-25 01:30 +02:00'))->getTimestamp(), $activity->startsAt->getTimestamp());
        $this->assertSame((new DateTimeImmutable('2026-10-25 02:30 +01:00'))->getTimestamp(), $activity->endsAt?->getTimestamp());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function impossibleDurations(): iterable
    {
        yield 'an end before the start' => [-30];
        yield 'no duration' => [0];
    }

    #[DataProvider('impossibleDurations')]
    public function test_an_end_that_cannot_be_told_is_unknown_and_costs_no_other_table(int $minutes): void
    {
        $this->table(['starts_at' => $this->at('2026-05-16 10:00'), 'duration_minutes' => $minutes]);
        $this->table(['starts_at' => $this->at('2026-05-16 17:00')]);

        $result = $this->readByTheCore();

        $this->assertTrue($result->isRead());
        $this->assertCount(2, $result->activities);
        $this->assertNull($result->activities[0]->endsAt);
        $this->assertNotNull($result->activities[1]->endsAt);
    }

    /** With storage in UTC, 2026 starts for people an hour before it does in the database */
    public function test_a_table_on_new_years_eve_belongs_to_the_year_it_starts_in(): void
    {
        $this->useUtcStorage();
        $last = $this->table(['starts_at' => $this->at('2026-12-31 23:30')]);
        $this->table(['starts_at' => $this->at('2027-01-01 00:30')]);
        $first = $this->table(['starts_at' => $this->at('2026-01-01 00:15')]);
        $this->table(['starts_at' => $this->at('2025-12-31 23:45')]);

        $activities = $this->periodActivitySource()->activities($this->year());

        $this->assertSame([$first->id, $last->id], array_map(static fn (PeriodActivityDTO $activity): string => $activity->id, $activities));
        $this->assertSame('2025-12-31 23:15', $activities[0]->startsAt->format('Y-m-d H:i'));
    }

    public function test_a_table_that_cannot_be_told_fails_the_source_by_its_id(): void
    {
        $this->table();
        $broken = $this->table();
        GameTableModel::query()->whereKey($broken->id)->toBase()->update(['title' => ' ']);

        try {
            $this->periodActivitySource()->activities($this->year());
            $this->fail('An activity needs a title.');
        } catch (InvalidPeriodActivityException $exception) {
            $this->assertSame($broken->id, $exception->activityId);
            $this->assertSame(PeriodActivityRule::BlankTitle, $exception->rule);
        }

        // Never a year without tables
        $this->assertFalse($this->readByTheCore()->isRead());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function table(array $attributes = []): GameTableModel
    {
        return $this->makeTable(['starts_at' => $this->at('2026-05-16 17:00'), ...$attributes]);
    }

    private function account(): UserModel
    {
        return UserModel::factory()->create();
    }
}
