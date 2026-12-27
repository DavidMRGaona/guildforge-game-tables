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
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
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
        $this->person = (string) UserModel::factory()->create(['email' => self::EMAIL])->id;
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
