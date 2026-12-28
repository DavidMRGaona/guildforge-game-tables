<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Console;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event as ScheduledTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Application\Services\GameTableServiceInterface;
use Modules\GameTables\Console\Commands\AnonymizeGuestsCommand;
use Modules\GameTables\Console\Commands\ExpireGuestRegistrationsCommand;
use Modules\GameTables\Console\Commands\PruneCampaignInvitationsCommand;
use Modules\GameTables\Console\Commands\PruneParticipantStatusLogCommand;
use Modules\GameTables\Console\Commands\SendTableRemindersCommand;
use Modules\GameTables\Console\Commands\UpdateTableStatusesCommand;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;
use Tests\Support\Time\UsesUtcStorage;

/**
 * Guests and external directors lose their names once what they took part in is past the retention
 * period: 90 days in these tests, counted from noon of the 1st of December 2026.
 */
final class AnonymizeGuestsCommandTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;
    use UsesUtcStorage;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The module is booted after the console application exists
        $this->app->make(Kernel::class)->registerCommand($this->app->make(AnonymizeGuestsCommand::class));
        config()->set('modules.settings.game-tables', []);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
        $this->policy(FakeRetentionPolicy::defaults());
    }

    public function test_the_guests_of_a_table_past_the_period_lose_their_data_and_keep_their_seat(): void
    {
        $table = $this->tableEndedDaysAgo(91);
        $guest = $this->guest($table);
        $member = $this->makeParticipant($table, ['user_id' => UserModel::factory()->create()->id, 'notes' => 'Llevo pizza']);

        $this->runCommand('Anonymized 1 guest registration(s) and 0 external director(s), failed 0.');

        $guest->refresh();
        $this->assertSame('Invitado/a', $guest->display_name);
        foreach (['last_name', 'email', 'phone', 'notes', 'cancellation_token', 'fingerprint'] as $column) {
            $this->assertNull($guest->getAttribute($column), $column);
        }
        $this->assertSame('confirmed', $guest->status->value);
        $this->assertSame(['Invitado/a'], ParticipantStatusLogModel::query()->where('participant_id', $guest->id)->pluck('guest_name')->all());
        $this->assertSame('Llevo pizza', $member->refresh()->notes, 'An account keeps its registrations while it exists.');
        $this->assertNull($member->anonymized_at);
    }

    public function test_a_table_within_the_period_is_left_alone(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(89));

        $this->runCommand();

        $this->assertSame('Ana', $guest->refresh()->first_name);
    }

    public function test_the_period_counts_from_the_end_of_the_table_not_from_its_start(): void
    {
        // Ninety days since it started, less than ninety since it ended
        $guest = $this->guest($this->makeTable(['starts_at' => now()->subDays(90)->subHour(), 'duration_minutes' => 240, 'status' => 'completed']));

        $this->runCommand();

        $this->assertSame('Ana', $guest->refresh()->first_name);
    }

    public function test_a_table_nobody_marked_as_completed_has_ended_all_the_same(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91, ['status' => 'scheduled']));

        $this->runCommand();

        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_a_cancelled_table_counts_from_its_cancellation(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-01 12:00:00'));
        $table = $this->makeTable(['starts_at' => CarbonImmutable::parse('2026-12-20 18:00:00')]);
        $guest = $this->guest($table);
        $this->app->make(GameTableServiceInterface::class)->cancel($table->id);
        $this->assertSame('2026-08-01 12:00:00', $table->refresh()->cancelled_at?->format('Y-m-d H:i:s'));

        $this->travelTo(CarbonImmutable::parse('2026-10-30 11:00:00'));
        // Something else saved on it does not put the period off
        GameTableModel::query()->findOrFail($table->id)->update(['location' => 'Sala 2']);
        $this->runCommand();
        $this->assertSame('Ana', $guest->refresh()->first_name);

        $this->travelTo(CarbonImmutable::parse('2026-10-31 12:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_a_table_cancelled_before_the_moment_was_kept_counts_from_its_last_change_or_its_end(): void
    {
        $future = $this->guest($this->oldCancelledTable(['starts_at' => now()->addMonth()], updatedDaysAgo: 91));
        $recent = $this->guest($this->oldCancelledTable(['starts_at' => now()->addMonth()], updatedDaysAgo: 10));
        // Edited yesterday, but its time was over long ago
        $edited = $this->guest($this->oldCancelledTable(['starts_at' => now()->subDays(200)], updatedDaysAgo: 1));

        $this->runCommand();

        $this->assertSame('Invitado/a', $future->refresh()->first_name);
        $this->assertSame('Ana', $recent->refresh()->first_name);
        $this->assertSame('Invitado/a', $edited->refresh()->first_name);
    }

    public function test_the_history_of_a_registration_staff_deleted_loses_the_name_too(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91));
        ParticipantStatusLogModel::query()->update(['reason' => 'Ana no puede venir']);
        ParticipantModel::query()->whereKey($guest->id)->delete();

        $this->runCommand();

        $this->assertDatabaseHas('gametables_participant_status_log', ['participant_id' => null, 'guest_name' => 'Invitado/a', 'reason' => null]);
        $this->assertDatabaseMissing('gametables_participant_status_log', ['guest_name' => 'Ana García']);
    }

    /** Being written on what they directed never starts their period again (game-tables#417) */
    public function test_an_external_director_a_played_session_keeps_waits_for_its_end_alone(): void
    {
        $director = $this->externalDirector();
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);
        $played = $this->tableEndedDaysAgo(91, ['campaign_id' => $campaign->id]);
        $this->app->make(GameMasterServiceInterface::class)->removeFromCampaign($campaign->id, $director->id);

        $this->runCommand('Anonymized 0 guest registration(s) and 1 external director(s), failed 0.');

        $this->assertSame(['Invitado/a'], $played->refresh()->effective_game_masters->pluck('first_name')->all());
    }

    public function test_an_external_director_waits_until_everything_they_direct_is_over(): void
    {
        $director = $this->externalDirector();
        $this->directTable($director, $this->tableEndedDaysAgo(200));
        $last = $this->tableEndedDaysAgo(50);
        $this->directTable($director, $last);

        $this->runCommand();
        $this->assertSame('Ana', $director->refresh()->first_name);

        $this->travelTo(now()->addDays(41));
        $this->runCommand('Anonymized 0 guest registration(s) and 1 external director(s), failed 0.');

        $director->refresh();
        $this->assertSame('Invitado/a', $director->display_name);
        $this->assertNull($director->email);
        $this->assertNull($director->phone);
        $this->assertNull($director->notes);
        $this->assertTrue($last->localGameMasters()->whereKey($director->id)->exists());
    }

    public function test_a_campaign_nobody_closes_is_over_a_year_after_its_last_session(): void
    {
        // Over on the 1st of September 2026, so its 90 days end on the 30th of November
        $past = $this->directorOfOpenCampaign('2025-08-31 08:00:00');
        $within = $this->directorOfOpenCampaign('2025-09-03 08:00:00');
        $playing = $this->directorOfOpenCampaign('2025-01-10 08:00:00', '2026-12-20 18:00:00');

        $this->runCommand();

        $this->assertSame('Invitado/a', $past->refresh()->first_name);
        $this->assertSame('Ana', $within->refresh()->first_name);
        $this->assertSame('Ana', $playing->refresh()->first_name, 'A session to come keeps it going.');
        $this->assertSame(['on_hold'], CampaignModel::query()->distinct()->toBase()->pluck('status')->all());
    }

    public function test_a_campaign_reopened_today_does_not_lose_its_director_tonight(): void
    {
        $campaign = $this->makeCampaign(['status' => 'completed']);
        $this->makeTable(['campaign_id' => $campaign->id, 'starts_at' => CarbonImmutable::parse('2025-06-10 18:00:00'), 'status' => 'completed']);
        CampaignModel::query()->whereKey($campaign->id)->toBase()->update(['ended_at' => '2025-06-11 10:00:00', 'updated_at' => '2025-06-11 10:00:00']);
        $director = $this->externalDirector();
        $this->directCampaign($director, $campaign);

        CampaignModel::query()->findOrFail($campaign->id)->update(['status' => 'active']);
        $this->runCommand();
        $this->assertSame('Ana', $director->refresh()->first_name);

        // A year after it was reopened (1 December 2027) plus the 90 days
        $this->travelTo(CarbonImmutable::parse('2028-02-29 11:00:00'));
        $this->runCommand();
        $this->assertSame('Ana', $director->refresh()->first_name);

        $this->travelTo(CarbonImmutable::parse('2028-02-29 13:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $director->refresh()->first_name);
    }

    public function test_a_director_given_today_to_something_long_over_waits_their_own_period(): void
    {
        $idle = $this->makeCampaign(['status' => 'on_hold']);
        $closed = $this->makeCampaign(['status' => 'completed']);
        CampaignModel::query()->toBase()->update(['ended_at' => '2024-01-01 10:00:00', 'updated_at' => '2024-01-01 10:00:00']);
        $onIdle = $this->externalDirector();
        $this->directCampaign($onIdle, $idle, since: '2026-12-01 09:00:00');
        $onClosed = $this->externalDirector();
        $this->directCampaign($onClosed, $closed, since: '2026-12-01 09:00:00');
        $onTable = $this->externalDirector();
        $this->directTable($onTable, $this->tableEndedDaysAgo(500), since: '2026-12-01 09:00:00');
        // Somebody else written on a record that was there for years
        $rewritten = $this->externalDirector(writtenAt: '2026-12-01 09:00:00');
        $this->directTable($rewritten, $this->tableEndedDaysAgo(500));

        $this->runCommand();
        foreach ([$onIdle, $onClosed, $onTable, $rewritten] as $director) {
            $this->assertSame('Ana', $director->refresh()->first_name);
        }

        $this->travelTo(CarbonImmutable::parse('2027-03-02 12:00:00'));
        $this->runCommand();
        $this->assertSame('Ana', $onIdle->refresh()->first_name, 'An open campaign waits a year more.');
        foreach ([$onClosed, $onTable, $rewritten] as $director) {
            $this->assertSame('Invitado/a', $director->refresh()->first_name);
        }

        $this->travelTo(CarbonImmutable::parse('2028-03-02 12:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $onIdle->refresh()->first_name);
    }

    public function test_a_time_moved_into_the_past_counts_from_the_day_it_was_moved(): void
    {
        $table = $this->makeTable(['starts_at' => CarbonImmutable::parse('2026-12-20 18:00:00')]);
        $guest = $this->guest($table);
        // The year mistyped
        $table->update(['starts_at' => CarbonImmutable::parse('2025-12-20 18:00:00')]);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 11:00:00'));
        $this->runCommand();
        $this->assertSame('Ana', $guest->refresh()->first_name);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 13:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_a_cancellation_undone_counts_from_the_day_it_was_undone(): void
    {
        $table = $this->oldCancelledTable(['starts_at' => now()->subDays(200)], updatedDaysAgo: 200);
        $guest = $this->guest($table);
        $table->update(['status' => 'scheduled']);

        $this->runCommand();
        $this->assertSame('Ana', $guest->refresh()->first_name);

        $this->travelTo(now()->addDays(91));
        $this->runCommand();
        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_moving_a_table_to_come_or_saving_something_else_never_lengthens_the_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-01 12:00:00'));
        $table = $this->makeTable(['starts_at' => CarbonImmutable::parse('2026-08-10 18:00:00')]);
        $guest = $this->guest($table);
        $table->update(['starts_at' => CarbonImmutable::parse('2026-08-20 18:00:00')]);

        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00'));
        $table->update(['synopsis' => 'Corregida', 'status' => 'completed']);
        $this->travelTo(CarbonImmutable::parse('2026-11-19 12:00:00'));
        $this->runCommand();

        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_a_guest_written_down_today_at_an_old_table_waits_their_own_period(): void
    {
        $table = $this->tableEndedDaysAgo(500);
        $old = $this->guest($table);
        $new = $this->makeParticipant($table, ['first_name' => 'Luis', 'email' => 'luis@example.test']);

        $this->runCommand();

        $this->assertSame('Invitado/a', $old->refresh()->first_name);
        $this->assertSame('Luis', $new->refresh()->first_name);
        $this->assertSame(['Luis'], ParticipantStatusLogModel::query()->where('participant_id', $new->id)->pluck('guest_name')->all());
    }

    public function test_data_written_back_on_an_erased_row_goes_and_the_day_it_was_erased_stays(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91));
        $director = $this->externalDirector();
        $this->directTable($director, $this->tableEndedDaysAgo(91));
        $this->runCommand();
        $clean = $this->guest($this->tableEndedDaysAgo(91));
        $this->travelTo(now()->addDay());
        $this->runCommand();
        $cleanBefore = $clean->refresh()->getAttributes();
        $erasedAt = $guest->refresh()->anonymized_at;
        // As a save that got past every guard would leave them
        ParticipantModel::query()->whereKey($guest->id)->toBase()->update(['first_name' => 'Ana', 'phone' => '600 000 000']);
        ParticipantStatusLogModel::query()->where('participant_id', $guest->id)->toBase()->update(['guest_name' => 'Ana García']);
        GameMasterModel::query()->whereKey($director->id)->toBase()->update(['email' => 'ana@example.test']);

        $this->travelTo(now()->addDay());
        $this->runCommand();

        $guest->refresh();
        $this->assertSame(['Invitado/a', null], [$guest->first_name, $guest->phone]);
        $this->assertEquals($erasedAt, $guest->anonymized_at);
        $this->assertNull($director->refresh()->email);
        $this->assertDatabaseMissing('gametables_participant_status_log', ['guest_name' => 'Ana García']);
        $this->assertSame($cleanBefore, $clean->refresh()->getAttributes());
    }

    public function test_with_utc_storage_and_a_clock_change_the_period_keeps_the_time_of_day(): void
    {
        config()->set('app.display_timezone', 'Europe/Madrid');
        $this->useUtcStorage();
        // Ends at 22:00 in Madrid (20:00 UTC in summer time); 90 days later Madrid is on winter time
        $this->travelTo(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $table = $this->makeTable(['starts_at' => CarbonImmutable::parse('2026-09-20 18:00:00', 'Europe/Madrid'), 'duration_minutes' => 240]);
        $this->assertSame('2026-09-20 16:00:00', DB::table('gametables_tables')->where('id', $table->id)->value('starts_at'));
        $guest = $this->guest($table);

        // 22:00 in Madrid is 21:00 UTC now: at 20:30 UTC ninety times 24 hours have passed, not ninety days
        $this->travelTo(CarbonImmutable::parse('2026-12-19 20:30:00', 'UTC'));
        $this->runCommand();
        $this->assertSame('Ana', $guest->refresh()->first_name);

        $this->travelTo(CarbonImmutable::parse('2026-12-19 21:01:00', 'UTC'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
        $this->assertSame('2026-12-19 21:01:00', DB::table('gametables_participants')->where('id', $guest->id)->value('anonymized_at'));
    }

    public function test_an_open_campaign_without_sessions_counts_from_its_last_change(): void
    {
        $past = $this->directorOfOpenCampaign();
        $this->travelTo(CarbonImmutable::parse('2028-02-28 12:00:00'));
        $this->runCommand();
        $this->assertSame('Ana', $past->refresh()->first_name);

        $this->travelTo(CarbonImmutable::parse('2028-03-02 12:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $past->refresh()->first_name);
    }

    public function test_a_table_no_longer_cancelled_forgets_when_it_was(): void
    {
        $table = $this->makeTable(['status' => 'cancelled']);
        $this->assertNotNull($table->refresh()->cancelled_at);

        $table->update(['status' => 'scheduled']);

        $this->assertNull($table->refresh()->cancelled_at);
    }

    public function test_two_guests_of_one_table_lose_their_address_without_clashing(): void
    {
        $table = $this->tableEndedDaysAgo(91);
        $this->guest($table);
        $second = $this->makeParticipant($table, ['first_name' => 'Luis', 'email' => 'luis@example.test']);
        ParticipantModel::query()->whereKey($second->id)->toBase()->update(['created_at' => '2020-01-01 10:00:00']);

        $this->runCommand('Anonymized 2 guest registration(s) and 0 external director(s), failed 0.');
    }

    public function test_the_guests_of_a_session_go_even_if_its_campaign_is_still_open(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91, ['campaign_id' => $this->makeCampaign()->id]));

        $this->runCommand();

        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_a_campaign_counts_from_when_it_was_closed_and_from_its_last_session(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-01 12:00:00'));
        $director = $this->externalDirector();
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);
        $this->makeTable(['campaign_id' => $campaign->id, 'starts_at' => CarbonImmutable::parse('2026-08-20 18:00:00')]);
        $campaign->update(['status' => 'completed']);
        $this->assertNotNull($campaign->refresh()->ended_at);

        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00'));
        $this->runCommand();
        $this->assertSame('Ana', $director->refresh()->first_name, 'Its last session is within the period.');

        $this->travelTo(CarbonImmutable::parse('2026-11-19 12:00:00'));
        $this->runCommand();
        $this->assertSame('Invitado/a', $director->refresh()->first_name);
    }

    public function test_a_campaign_reopened_forgets_when_it_was_closed(): void
    {
        $campaign = $this->makeCampaign(['status' => 'completed']);
        $this->assertNotNull($campaign->refresh()->ended_at);

        CampaignModel::query()->findOrFail($campaign->id)->update(['status' => 'active']);

        $this->assertNull($campaign->refresh()->ended_at);
    }

    public function test_an_external_director_left_on_nothing_counts_from_the_last_change(): void
    {
        $old = $this->externalDirector();
        GameMasterModel::query()->whereKey($old->id)->toBase()->update(['updated_at' => now()->subDays(91)]);
        $recent = $this->externalDirector(writtenAt: '2026-11-20 10:00:00');

        $this->runCommand();

        $this->assertSame('Invitado/a', $old->refresh()->first_name);
        $this->assertSame('Ana', $recent->refresh()->first_name);
    }

    public function test_the_director_record_of_an_account_is_left_alone(): void
    {
        $director = $this->externalDirector(['user_id' => UserModel::factory()->create()->id]);
        $this->directTable($director, $this->tableEndedDaysAgo(400));

        $this->runCommand();

        $this->assertSame('Ana', $director->refresh()->first_name);
    }

    public function test_the_period_chosen_by_the_site_applies(): void
    {
        $this->policy(FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::GuestAnonymization, 30));
        $guest = $this->guest($this->tableEndedDaysAgo(31));

        $this->runCommand();

        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    public function test_nothing_is_touched_with_the_period_switched_off(): void
    {
        $this->policy(FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::GuestAnonymization));
        $table = $this->tableEndedDaysAgo(2000);
        $guest = $this->guest($table);
        $director = $this->externalDirector();
        $this->directTable($director, $table);

        $this->runCommand();

        $this->assertSame('Ana', $guest->refresh()->first_name);
        $this->assertSame('Ana', $director->refresh()->first_name);
    }

    public function test_nothing_is_touched_when_the_period_cannot_be_read(): void
    {
        $this->policy(FakeRetentionPolicy::defaults()->failing());
        $guest = $this->guest($this->tableEndedDaysAgo(2000));

        $this->runCommand(exitCode: Command::FAILURE);

        $this->assertSame('Ana', $guest->refresh()->first_name);
    }

    /**
     * @return array<string, array{FakeRetentionPolicy, int}>
     */
    public static function noPeriod(): array
    {
        return [
            'switched off' => [FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::GuestAnonymization), Command::SUCCESS],
            'unreadable' => [FakeRetentionPolicy::failing(), Command::FAILURE],
        ];
    }

    #[DataProvider('noPeriod')]
    public function test_what_was_written_back_on_an_erased_row_goes_without_a_period_too(FakeRetentionPolicy $policy, int $exitCode): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91));
        $director = $this->externalDirector();
        $this->directTable($director, $this->tableEndedDaysAgo(91));
        $this->runCommand();
        $erasedAt = $guest->refresh()->anonymized_at;
        ParticipantModel::query()->whereKey($guest->id)->toBase()->update(['first_name' => 'Ana', 'phone' => '600 000 000']);
        GameMasterModel::query()->whereKey($director->id)->toBase()->update(['email' => 'ana@example.test']);
        // Past the period as well, but never erased: it stays until there is a period again
        $kept = $this->guest($this->tableEndedDaysAgo(2000));

        $this->travelTo(now()->addDay());
        $this->policy($policy);
        $this->runCommand(exitCode: $exitCode);

        $guest->refresh();
        $this->assertSame(['Invitado/a', null], [$guest->first_name, $guest->phone]);
        $this->assertEquals($erasedAt, $guest->anonymized_at);
        $this->assertNull($director->refresh()->email);
        $this->assertSame('Ana', $kept->refresh()->first_name);
    }

    public function test_leftovers_that_fail_are_counted_and_do_not_stop_the_rest(): void
    {
        $this->failOnLeftovers();
        $guest = $this->guest($this->tableEndedDaysAgo(91));

        $this->runCommand('Anonymized 1 guest registration(s) and 0 external director(s), failed 1.');

        $this->assertSame('Invitado/a', $guest->refresh()->first_name);
    }

    #[DataProvider('noPeriod')]
    public function test_leftovers_that_fail_are_told_without_a_period_too(FakeRetentionPolicy $policy, int $exitCode): void
    {
        $erased = $this->failOnLeftovers();
        $this->policy($policy);

        $this->runCommand('What was written again on erased rows could not be erased.', $exitCode);

        $this->assertSame('600 000 000', $erased->refresh()->phone);
    }

    public function test_running_again_changes_nothing(): void
    {
        $guest = $this->guest($this->tableEndedDaysAgo(91));
        $this->runCommand();
        $before = $guest->refresh()->getAttributes();

        $this->travelTo(now()->addDay());
        $this->runCommand('Anonymized 0 guest registration(s) and 0 external director(s), failed 0.');

        $this->assertSame($before, $guest->refresh()->getAttributes());
    }

    public function test_a_table_that_fails_does_not_stop_the_rest_and_nobody_is_named_in_the_log(): void
    {
        $log = Log::spy();
        $broken = $this->guest($this->tableEndedDaysAgo(100));
        $fine = $this->guest($this->tableEndedDaysAgo(100));
        DB::listen(static function ($query) use ($broken): void {
            if (str_starts_with($query->sql, 'update') && in_array($broken->id, $query->bindings, true)) {
                throw new \RuntimeException('Failed for Ana García');
            }
        });

        $this->runCommand('Anonymized 1 guest registration(s) and 0 external director(s), failed 1.');

        $this->assertSame('Ana', $broken->refresh()->first_name);
        $this->assertSame('Invitado/a', $fine->refresh()->first_name);
        $log->shouldHaveReceived('error')->once()->withArgs(static fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'Ana'));
    }

    /**
     * What nobody closes, and what was closed before the moment was kept, counts from the last
     * change: a task that saved them every day would put their period off for ever.
     */
    public function test_no_scheduled_task_of_the_module_changes_when_an_old_table_or_campaign_was_last_changed(): void
    {
        config()->set('modules.settings.game-tables', ['notifications' => ['send_reminder' => true]]);
        $open = $this->makeCampaign(['status' => 'on_hold']);
        $closed = $this->makeCampaign(['status' => 'completed']);
        $finished = $this->tableEndedDaysAgo(400, ['campaign_id' => $open->id]);
        $this->guest($finished);
        $this->guest($this->oldCancelledTable(['starts_at' => now()->subDays(400)], updatedDaysAgo: 300));
        $this->directCampaign($this->externalDirector(), $closed);
        foreach ([GameTableModel::query(), CampaignModel::query()] as $rows) {
            $rows->toBase()->update(['updated_at' => '2025-01-01 10:00:00']);
        }

        $commands = [];
        foreach ($this->app->make(Schedule::class)->events() as $task) {
            if (preg_match('/game-tables:[a-z-]+/', (string) $task->command, $match) === 1) {
                $commands[] = $match[0];
            }
        }
        $this->assertCount(6, $commands, 'A new task of the module is checked here too.');

        foreach ([UpdateTableStatusesCommand::class, ExpireGuestRegistrationsCommand::class, PruneCampaignInvitationsCommand::class, PruneParticipantStatusLogCommand::class, SendTableRemindersCommand::class] as $class) {
            $this->app->make(Kernel::class)->registerCommand($this->app->make($class));
        }
        foreach ($commands as $command) {
            $this->assertSame(Command::SUCCESS, $this->app->make(Kernel::class)->call($command), $command);
        }

        foreach (['gametables_tables', 'gametables_campaigns'] as $table) {
            $this->assertSame(['2025-01-01 10:00:00'], DB::table($table)->distinct()->pluck('updated_at')->all(), $table);
        }
    }

    public function test_it_runs_every_day(): void
    {
        $task = collect($this->app->make(Schedule::class)->events())
            ->first(static fn (ScheduledTask $event): bool => str_contains((string) $event->command, 'game-tables:anonymize-guests'));

        $this->assertInstanceOf(ScheduledTask::class, $task);
        $this->assertSame('0 0 * * *', $task->expression);
    }

    private function directorOfOpenCampaign(string ...$sessions): GameMasterModel
    {
        $director = $this->externalDirector();
        $campaign = $this->makeCampaign(['status' => 'on_hold']);
        $this->directCampaign($director, $campaign);

        foreach ($sessions as $startsAt) {
            $this->makeTable(['campaign_id' => $campaign->id, 'starts_at' => CarbonImmutable::parse($startsAt), 'duration_minutes' => 240]);
        }
        if ($sessions !== []) {
            CampaignModel::query()->whereKey($campaign->id)->toBase()->update(['updated_at' => '2024-01-01 10:00:00']);
        }

        return $director;
    }

    /** A guest erased before with a phone on the row again, which cannot be taken away */
    private function failOnLeftovers(): ParticipantModel
    {
        $erased = $this->guest($this->tableEndedDaysAgo(91));
        $this->runCommand();
        ParticipantModel::query()->whereKey($erased->id)->toBase()->update(['phone' => '600 000 000']);
        DB::listen(static function ($query): void {
            if (str_starts_with($query->sql, 'update') && str_contains($query->sql, '"anonymized_at" is not null') && ! str_contains($query->sql, '"id"')) {
                throw new \RuntimeException('Failed');
            }
        });

        return $erased;
    }

    private function runCommand(?string $output = null, int $exitCode = Command::SUCCESS): void
    {
        $command = $this->artisan('game-tables:anonymize-guests');
        $this->assertInstanceOf(PendingCommand::class, $command);

        if ($output !== null) {
            $command->expectsOutput($output);
        }

        $command->assertExitCode($exitCode)->run();
    }

    private function policy(FakeRetentionPolicy $policy): void
    {
        $this->app->instance(RetentionPolicyInterface::class, $policy);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function tableEndedDaysAgo(int $days, array $overrides = []): GameTableModel
    {
        return $this->makeTable(['starts_at' => now()->subDays($days)->subMinutes(240), 'duration_minutes' => 240, 'status' => 'completed', ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function oldCancelledTable(array $overrides, int $updatedDaysAgo): GameTableModel
    {
        $table = $this->makeTable(['status' => 'cancelled', ...$overrides]);
        GameTableModel::query()->whereKey($table->id)->toBase()->update(['cancelled_at' => null, 'updated_at' => now()->subDays($updatedDaysAgo)]);

        return $table->refresh();
    }

    private function guest(GameTableModel $table, string $writtenAt = '2020-01-01 10:00:00'): ParticipantModel
    {
        $guest = $this->makeParticipant($table, [
            'first_name' => 'Ana',
            'last_name' => 'García',
            'email' => 'ana@example.test',
            'phone' => '600 000 000',
            'notes' => 'Llego tarde',
            'cancellation_token' => hash('sha256', $table->id),
            'fingerprint' => hash('sha256', 'device'),
        ]);
        ParticipantModel::query()->whereKey($guest->id)->toBase()->update(['created_at' => $writtenAt]);

        return $guest->refresh();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function externalDirector(array $overrides = [], string $writtenAt = '2020-01-01 10:00:00'): GameMasterModel
    {
        $director = $this->makeDirector([
            'first_name' => 'Ana',
            'last_name' => 'García',
            'email' => 'ana@example.test',
            'phone' => '600 000 000',
            'notes' => 'Trae su pantalla',
            ...$overrides,
        ]);
        GameMasterModel::query()->whereKey($director->id)->toBase()->update(['updated_at' => $writtenAt]);

        return $director->refresh();
    }
}
