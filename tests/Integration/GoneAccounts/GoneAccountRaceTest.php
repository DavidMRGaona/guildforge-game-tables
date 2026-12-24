<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\GoneAccounts;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\GameTables\Application\DTOs\RegisterParticipantDTO;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Exceptions\RegistrationNotAllowedException;
use Modules\GameTables\Domain\Exceptions\SeatsNotReleasedException;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Services\GoneAccountSeats;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Modules\GameTables\Tests\Support\TwoConnections;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An account leaving or coming back while its seats are released or given, on two real connections
 * (PostgreSQL only).
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class GoneAccountRaceTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use RefreshDatabase;
    use TwoConnections;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $user;

    private GameTableModel $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = UserModel::factory()->create();
        $this->table = $this->makeTable();
    }

    public function test_signing_up_waits_for_whoever_deactivates_the_account_and_is_then_refused(): void
    {
        $signUp = fn () => $this->app->make(RegistrationServiceInterface::class)->register(new RegisterParticipantDTO($this->table->id, $this->user->id, ParticipantRole::Player));
        $this->startChanging(CarbonImmutable::now());

        $this->assertWaitsFor('for no key update', $signUp);
        DB::commit();

        try {
            $this->onSecond($signUp);
            $this->fail('Signing up should have been refused');
        } catch (RegistrationNotAllowedException $exception) {
            $this->assertSame('account_unavailable', $exception->reason);
        }

        $this->assertSame(0, ParticipantModel::query()->count());
    }

    public function test_the_release_waits_for_a_restoration_and_then_takes_nothing_away(): void
    {
        $seat = $this->makeParticipant($this->table, ['user_id' => $this->user->id]);
        DB::table('users')->where('id', $this->user->id)->update(['deleted_at' => now()]);
        $release = fn () => $this->onSecond(fn () => $this->app->make(GoneAccountSeats::class)->release($this->user->id));
        $this->startChanging(null);

        try {
            $release();
            $this->fail('It did not wait');
        } catch (SeatsNotReleasedException) {
            $this->assertSame('confirmed', $seat->refresh()->status->value);
        }

        DB::commit();
        $release();

        $this->assertSame('confirmed', $seat->refresh()->status->value);
    }

    public function test_the_release_waits_for_the_table_and_reads_again_when_it_starts(): void
    {
        $seat = $this->makeParticipant($this->table, ['user_id' => $this->user->id]);
        DB::table('users')->where('id', $this->user->id)->update(['deleted_at' => now()]);
        $release = fn () => $this->app->make(GoneAccountSeats::class)->release($this->user->id);
        DB::beginTransaction();
        GameTableModel::query()->whereKey($this->table->id)->update(['status' => 'in_progress']);

        try {
            $this->onSecond($release);
            $this->fail('It did not wait');
        } catch (SeatsNotReleasedException) {
            $this->assertSame('confirmed', $seat->refresh()->status->value);
        }

        DB::commit();
        $this->onSecond($release);

        $this->assertSame('confirmed', $seat->refresh()->status->value);
    }

    public function test_two_releases_at_once_free_one_seat(): void
    {
        config()->set('modules.settings.game-tables.registration.waiting_list_enabled', true);
        $this->table->update(['max_players' => 1]);
        $seat = $this->makeParticipant($this->table, ['user_id' => $this->user->id]);
        $next = $this->makeParticipant($this->table, ['user_id' => UserModel::factory()->create()->id, 'status' => 'waiting_list', 'waiting_list_position' => 1]);
        $last = $this->makeParticipant($this->table, ['user_id' => UserModel::factory()->create()->id, 'status' => 'waiting_list', 'waiting_list_position' => 2]);
        DB::table('users')->where('id', $this->user->id)->update(['deleted_at' => now()]);
        $release = fn () => $this->app->make(GoneAccountSeats::class)->release($this->user->id);

        DB::beginTransaction();
        $release();

        try {
            $this->onSecond($release);
            $this->fail('It did not wait');
        } catch (SeatsNotReleasedException) {
            $this->addToAssertionCount(1);
        }

        DB::commit();
        $this->onSecond($release);

        $this->assertSame('cancelled', $seat->refresh()->status->value);
        $this->assertSame('confirmed', $next->refresh()->status->value);
        $this->assertSame('waiting_list', $last->refresh()->status->value);
    }

    /** Left uncommitted: its row lock stays held */
    private function startChanging(?CarbonImmutable $deletedAt): void
    {
        DB::beginTransaction();
        DB::table('users')->where('id', $this->user->id)->update(['deleted_at' => $deletedAt]);
    }
}
