<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ContentWarningModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\PastGuestAnonymizer;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CampaignsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\InvitationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Modules\GameTables\Tests\Support\TwoConnections;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An erasure takes the campaigns, then the tables and only then what hangs from them, on two real
 * connections (PostgreSQL only): in any other order it and whoever edits one of them, or another
 * erasure, end up waiting for each other, and the database cancels one (game-tables#396).
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class ErasureLocksTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use RefreshDatabase;
    use TwoConnections;

    /** In the order the core runs them: by their key */
    private const array SOURCES = [
        CampaignsPersonalDataSource::class,
        CreationsPersonalDataSource::class,
        DirectorsPersonalDataSource::class,
        InvitationsPersonalDataSource::class,
        ParticipantsPersonalDataSource::class,
    ];

    private const string HOLD = 'order by "id" asc for no key update';

    private const string EMAIL = 'ana@example.test';

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private string $person;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->person = (string) UserModel::factory()->create(['name' => 'Ana Ruiz', 'email' => self::EMAIL])->id;
    }

    public function test_every_source_waits_for_a_campaign_and_a_table_before_it_writes_anything(): void
    {
        $campaign = $this->makeCampaign(['created_by' => $this->person]);
        $table = $this->makeTable(['created_by' => $this->person]);

        foreach (self::SOURCES as $source) {
            foreach ([$campaign, $table] as $held) {
                $this->whileSomebodyChanges($held, fn () => $this->assertWaitsFor(self::HOLD, fn () => $this->erase([$source])));
            }

            $this->onSecond(fn () => $this->erase([$source]));
        }
    }

    public function test_the_erasure_waits_for_whatever_it_writes_on(): void
    {
        $free = [];

        foreach ($this->whatIsTheirs() as $what => $record) {
            $this->whileSomebodyChanges($record, function () use ($what, &$free): void {
                try {
                    // The second source, since the first one writes nothing for an address alone
                    $this->onSecond(fn () => $this->erase([CreationsPersonalDataSource::class]));
                    $free[] = $what;
                } catch (QueryException $exception) {
                    $this->assertStringContainsString(self::HOLD, $exception->getSql(), $what);
                }
            });
        }

        $this->assertSame([], $free);
    }

    public function test_somebody_elses_campaigns_and_tables_are_left_free(): void
    {
        $campaign = $this->makeCampaign();
        $table = $this->makeTable(['campaign_id' => $campaign->id]);
        $this->directCampaign($this->makeDirector(['user_id' => UserModel::factory()->create()->id]), $campaign);
        $this->makeParticipant($table, ['first_name' => 'Luis', 'email' => 'luis@example.test']);

        $this->whileSomebodyChanges($campaign, function () use ($table): void {
            GameTableModel::query()->whereKey($table->id)->update(['location' => 'Sala 2']);
            $this->onSecond(fn () => $this->erase(self::SOURCES));
        });

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_nothing_that_hangs_from_a_campaign_or_a_table_is_written_before_they_are_all_held(): void
    {
        $this->writeThePersonEverywhere();

        $order = $this->rowsTakenBy(fn () => $this->erase(self::SOURCES));

        $this->assertSame(['gametables_campaigns', 'gametables_tables'], array_slice($order, 0, 2));
        $this->assertEqualsCanonicalizing([
            'gametables_campaign_join_requests',
            'gametables_game_masters',
            'gametables_campaign_invitations',
            'gametables_participants',
            'gametables_participant_status_log',
        ], array_values(array_filter(array_slice($order, 2), static fn (string $table): bool => str_starts_with($table, 'gametables_'))));
    }

    /**
     * A stronger lock on a row already held waits for whoever points at it, and they may be waiting for
     * this one to save it.
     */
    public function test_no_row_is_asked_for_a_stronger_lock_later(): void
    {
        $this->writeThePersonEverywhere();
        $seat = $this->guestSeatOfTheAccount();
        $proposal = ['created_by' => $this->person, 'is_published' => false, 'frontend_creation_status' => 'draft'];
        $tables = [$this->makeTable([...$proposal, 'status' => 'draft']), $this->makeTable([...$proposal, 'status' => 'draft'])];
        $campaigns = [$this->makeCampaign($proposal), $this->makeCampaign($proposal)];
        // Goes too, since its only session does
        $tables[] = $this->makeTable([...$proposal, 'status' => 'draft', 'campaign_id' => $campaigns[1]->id]);

        $locks = $this->rowsLockedBy(fn () => $this->erase(self::SOURCES));

        $this->assertSame('cancelled', $seat->refresh()->status->value);
        $this->assertSame(0, GameTableModel::query()->whereKey(array_column($tables, 'id'))->count() + CampaignModel::query()->whereKey(array_column($campaigns, 'id'))->count());

        $first = [];
        foreach ($locks as [$row, $strength]) {
            $first[$row] ??= $strength;
            $this->assertFalse($first[$row] === 'no key update' && $strength === 'update', $row);
        }

        // Moving a table into a campaign takes the table first: a campaign that is deleted comes after them all
        $order = array_keys($first);
        $lastTable = array_key_last(array_filter($order, static fn (string $row): bool => str_starts_with($row, 'gametables_tables')));
        $this->assertNotNull($lastTable);
        foreach ($campaigns as $campaign) {
            $this->assertGreaterThan($lastTable, array_search('gametables_campaigns '.$campaign->id, $order, true));
        }
    }

    public function test_a_seat_is_released_while_somebody_only_points_at_its_table(): void
    {
        $seat = $this->guestSeatOfTheAccount();
        $warning = ContentWarningModel::query()->create(['id' => (string) Str::uuid(), 'name' => 'violencia', 'slug' => 'violencia', 'label' => 'Violencia', 'severity' => 'mild', 'is_active' => true]);

        // As the panel does before it saves the table itself
        DB::beginTransaction();
        GameTableModel::query()->findOrFail($seat->game_table_id)->contentWarnings()->attach($warning->id);
        $this->onSecond(fn () => $this->erase(self::SOURCES));
        GameTableModel::query()->whereKey($seat->game_table_id)->update(['location' => 'Sala 2']);
        DB::commit();

        $this->assertSame('cancelled', $seat->refresh()->status->value);
    }

    public function test_the_retention_period_takes_what_a_director_ran_before_their_record(): void
    {
        $director = $this->makeDirector(['first_name' => 'Ana']);
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);
        $this->directTable($director, $this->makeTable(['starts_at' => CarbonImmutable::parse('2020-01-01 18:00:00')]));
        $this->travelTo(CarbonImmutable::now()->addYears(3));

        $order = $this->rowsTakenBy(fn () => $this->app->make(PastGuestAnonymizer::class)->endedBefore(CarbonImmutable::now()->subDays(90)));

        $this->assertNotNull($director->refresh()->anonymized_at);
        $this->assertSame(['gametables_campaigns', 'gametables_tables', 'gametables_game_masters'], $order);
    }

    public function test_an_account_deleted_for_good_gives_up_what_it_ran_before_its_records(): void
    {
        $director = $this->makeDirector(['user_id' => $this->person, 'phone' => '600 000 000']);
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);

        $this->whileSomebodyChanges($campaign, fn () => $this->assertWaitsFor(
            self::HOLD,
            fn () => DB::transaction(fn () => UserModel::query()->findOrFail($this->person)->forceDelete()),
        ));

        $this->assertSame('600 000 000', $director->refresh()->phone);

        $order = $this->rowsTakenBy(fn () => DB::transaction(fn () => UserModel::query()->findOrFail($this->person)->forceDelete()));

        $this->assertSame(['users', 'gametables_campaigns', 'gametables_tables', 'gametables_game_masters'], array_values(array_intersect($order, ['users', 'gametables_campaigns', 'gametables_tables', 'gametables_game_masters'])));
        $this->assertNull($director->refresh()->phone);
    }

    public function test_two_people_who_direct_what_the_other_created_are_erased_one_after_the_other(): void
    {
        $other = UserModel::factory()->create(['email' => 'luis@example.test']);
        $luis = PersonalDataSubject::forAccount((string) $other->id, 'luis@example.test');
        foreach ([[$this->person, $luis->userId()], [$luis->userId(), $this->person]] as [$creator, $directedBy]) {
            $this->directTable($this->makeDirector(['user_id' => $directedBy]), $this->makeTable(['created_by' => $creator, 'participant_information' => 'Mi móvil']));
        }

        DB::beginTransaction();
        $this->erase(self::SOURCES);
        $this->assertWaitsFor(self::HOLD, fn () => $this->erase(self::SOURCES, $luis));
        DB::commit();
        $this->onSecond(fn () => $this->erase(self::SOURCES, $luis));

        $this->assertSame(0, GameTableModel::query()->whereNotNull('participant_information')->count());
    }

    /**
     * The table is written first and the campaign checked after, the opposite order: were the erasure
     * to keep the campaign from being pointed at, each would wait for the other.
     */
    public function test_a_session_moves_into_a_campaign_the_erasure_holds(): void
    {
        $campaign = $this->makeCampaign(['created_by' => $this->person]);
        $elsewhere = $this->makeTable();

        DB::beginTransaction();
        $this->erase(self::SOURCES);
        $this->onSecond(fn () => GameTableModel::query()->findOrFail($elsewhere->id)->update(['campaign_id' => $campaign->id]));
        DB::commit();

        $this->assertSame($campaign->id, $elsewhere->refresh()->campaign_id);
    }

    /** The campaign first and then its sessions, as an erasure takes them: they wait for each other in turn */
    public function test_changing_the_direction_takes_the_campaign_and_then_what_was_played(): void
    {
        $campaign = $this->makeCampaign();
        $director = $this->makeDirector(['user_id' => $this->person]);
        $this->directCampaign($director, $campaign);
        $played = [$this->makeTable(['campaign_id' => $campaign->id, 'status' => 'completed']), $this->makeTable(['campaign_id' => $campaign->id, 'status' => 'completed'])];
        $change = fn () => $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($campaign->id, []);

        DB::beginTransaction();
        $this->erase(self::SOURCES);
        $this->assertWaitsFor('for no key update', $change);
        DB::rollBack();

        $order = $this->rowsTakenBy($change);
        $this->assertSame(['gametables_campaigns', 'gametables_tables'], array_slice($order, 0, 2));
        foreach ($played as $session) {
            $this->assertSame([$director->id], $session->refresh()->effective_game_masters->modelKeys());
        }
    }

    /** Before reading who directs it: the second of two people saving starts from what the first one left */
    public function test_saving_the_direction_waits_for_the_campaign_even_when_nothing_changes(): void
    {
        $campaign = $this->makeCampaign();
        $save = fn () => $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($campaign->id, []);

        $this->whileSomebodyChanges($campaign, fn () => $this->assertWaitsFor('from "gametables_campaigns"', $save));

        $this->assertSame(['gametables_campaigns'], $this->rowsTakenBy($save));
    }

    public function test_deleting_a_campaign_takes_it_with_the_lock_it_needs_and_then_what_was_played(): void
    {
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $this->person]), $campaign);
        $session = $this->makeTable(['campaign_id' => $campaign->id, 'status' => 'completed']);

        $locks = $this->rowsLockedBy(fn () => $campaign->delete());

        $this->assertSame([['gametables_campaigns '.$campaign->id, 'update'], ['gametables_tables '.$session->id, 'no key update']], $locks);
    }

    private function playedUnderThePerson(): GameTableModel
    {
        $campaign = $this->makeCampaign();
        $director = $this->makeDirector(['user_id' => $this->person]);
        $this->directCampaign($director, $campaign);
        $played = $this->makeTable(['campaign_id' => $campaign->id, 'status' => 'completed']);
        $this->app->make(GameMasterServiceInterface::class)->removeFromCampaign($campaign->id, $director->id);

        return $played;
    }

    private function whileSomebodyChanges(CampaignModel|GameTableModel $record, Closure $then): void
    {
        DB::beginTransaction();
        $record->newQuery()->whereKey($record->id)->update(['location' => 'Sala 2']);
        $then();
        DB::rollBack();
    }

    /**
     * @param  list<class-string>  $sources
     */
    private function erase(array $sources, ?PersonalDataSubject $subject = null): void
    {
        $subject ??= PersonalDataSubject::forAccount($this->person, self::EMAIL);

        DB::transaction(function () use ($sources, $subject): void {
            foreach ($sources as $source) {
                $this->app->make($source)->eraseFor($subject);
            }
        });
    }

    /**
     * The tables whose rows the work locks or writes, each one where it is first taken.
     *
     * @return list<string>
     */
    private function rowsTakenBy(Closure $work): array
    {
        $taken = [];
        DB::listen(static function (QueryExecuted $query) use (&$taken): void {
            if (preg_match('/^(?:update|delete from|insert into) "(\w+)"|^select .*? from "(\w+)".* for (?:no key )?update$/', $query->sql, $match) === 1) {
                $taken[] = $match[2] ?? $match[1];
            }
        });
        $work();

        return array_values(array_unique($taken));
    }

    /**
     * Every row a query locks, each time it does, with how strongly. The query is asked again without
     * its lock to know which rows they were.
     *
     * @return list<array{string, string}>
     */
    private function rowsLockedBy(Closure $work): array
    {
        $locked = [];
        DB::listen(static function (QueryExecuted $query) use (&$locked): void {
            if (preg_match('/^(select .*? from "(\w+)".*) for (update|no key update)$/', $query->sql, $match) !== 1) {
                return;
            }

            foreach (DB::select($match[1], $query->bindings) as $row) {
                $locked[] = [$match[2].' '.$row->id, $match[3]];
            }
        });
        $work();

        return $locked;
    }

    /** One the erasure releases: it carries the name and the address of the account */
    private function guestSeatOfTheAccount(): ParticipantModel
    {
        return $this->makeParticipant($this->makeTable(), ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => self::EMAIL]);
    }

    private function invite(string $email, ?string $inviter): CampaignModel
    {
        $campaign = $this->makeCampaign();
        CampaignInvitationModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $campaign->id,
            'email' => $email,
            'invited_by_user_id' => $inviter,
            'inviter_name' => 'Ana',
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(14),
            'send_count' => 1,
            'last_sent_at' => now(),
        ]);

        return $campaign;
    }

    /**
     * One record for each way a campaign or a table is theirs, and no other
     *
     * @return array<string, CampaignModel|GameTableModel>
     */
    private function whatIsTheirs(): array
    {
        $directed = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $this->person]), $directed);
        $external = $this->makeTable();
        $this->directTable($this->makeDirector(['first_name' => 'Ana', 'email' => ' Ana@Example.test']), $external);
        $excluded = $this->makeTable();
        $excluded->gameMasters()->attach($this->makeDirector(['user_id' => $this->person])->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 0]);
        $played = $this->makeTable();
        $this->makeParticipant($played, ['user_id' => $this->person]);
        $playedAsGuest = $this->makeTable();
        $this->makeParticipant($playedAsGuest, ['first_name' => 'Ana', 'email' => ' Ana@Example.test']);
        $remembered = $this->makeTable();
        ParticipantModel::query()->whereKey($this->makeParticipant($remembered, ['user_id' => $this->person])->id)->delete();
        $asked = $this->makeCampaign();
        CampaignJoinRequestModel::query()->create(['id' => (string) Str::uuid(), 'campaign_id' => $asked->id, 'user_id' => $this->person, 'status' => 'pending', 'message' => 'Soy Ana']);

        return [
            'a campaign they created' => $this->makeCampaign(['created_by' => $this->person]),
            'a table they created' => $this->makeTable(['created_by' => $this->person]),
            'a campaign they direct' => $directed,
            'a session of a campaign they direct' => $this->makeTable(['campaign_id' => $directed->id]),
            'a table they direct without an account' => $external,
            'a table they were taken off as director' => $excluded,
            'a played session of a campaign they no longer direct' => $this->playedUnderThePerson(),
            'a table they play at' => $played,
            'a table they play at as a guest' => $playedAsGuest,
            'a table whose history alone remembers them' => $remembered,
            'a table that writes to their address' => $this->makeTable(['notification_email' => ' Ana@Example.test']),
            'a campaign they asked to join' => $asked,
            'a campaign they invited to' => $this->invite('otra@example.test', $this->person),
            'a campaign they are invited to' => $this->invite(' Ana@Example.test', null),
        ];
    }

    private function writeThePersonEverywhere(): void
    {
        $this->whatIsTheirs();
        // A reason, or the history of an account has nothing to erase
        DB::table('gametables_participant_status_log')->update(['reason' => 'Habla con Ana']);
        DB::table('gametables_game_masters')->update(['notes' => 'Soy Ana']);
    }
}
