<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\GoneAccounts;

use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Application\Services\UserServiceInterface;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Domain\Events\UserDeactivated;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\RegisterParticipantDTO;
use Modules\GameTables\Application\Services\CampaignRosterServiceInterface;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Events\ParticipantPromotedFromWaitingList;
use Modules\GameTables\Domain\Exceptions\RegistrationNotAllowedException;
use Modules\GameTables\Domain\Exceptions\RosterActionRefusedException;
use Modules\GameTables\Domain\Exceptions\SeatsNotReleasedException;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Jobs\TellOfReleasedSeat;
use Modules\GameTables\Listeners\ReleaseSeatsOfGoneAccount;
use Modules\GameTables\Notifications\CampaignPlayerLeftNotification;
use Modules\GameTables\Notifications\ParticipantCancelledNotification;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An account that is deactivated or anonymized leaves what has not started: its seats, its places in
 * the waiting lists, the campaigns that are not over and its requests to join one (game-tables#418).
 */
final class GoneAccountSeatsTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $gone;

    private bool $listenerFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Far from a clock change
        $this->travelTo(CarbonImmutable::parse('2026-11-04 18:00:00'));
        config()->set('modules.settings.game-tables.registration.waiting_list_enabled', true);
        Notification::fake();
        $this->gone = UserModel::factory()->create(['name' => 'Ana Ruiz', 'display_name' => 'Ana', 'email' => 'ana@example.test']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waysOfLeaving(): array
    {
        return ['deactivated' => ['deactivate'], 'anonymized' => ['anonymize'], 'both, one after the other' => ['both'], 'both at once' => ['at once']];
    }

    #[DataProvider('waysOfLeaving')]
    public function test_the_seat_is_for_the_next_person_waiting(string $way): void
    {
        $table = $this->makeTable(['max_players' => 1]);
        $seat = $this->seat($table, $this->gone);
        $next = $this->seat($table, status: 'waiting_list', position: 1);
        $last = $this->seat($table, status: 'waiting_list', position: 2);

        $this->leave($way);

        $this->assertStatus('cancelled', $seat);
        $this->assertNotNull($seat->refresh()->cancelled_at);
        $this->assertNull($seat->cancellation_reason);
        $this->assertStatus('confirmed', $next);
        $this->assertStatus('waiting_list', $last);
        Notification::assertSentToTimes($next->user, WaitingListPromotionNotification::class, 1);
        Notification::assertNotSentTo($this->gone, WaitingListPromotionNotification::class);
        Notification::assertCount(1);
    }

    #[DataProvider('waysOfLeaving')]
    public function test_whoever_waits_is_pending_or_watches_leaves_too(string $way): void
    {
        $full = $this->makeTable(['max_players' => 1, 'max_spectators' => 1]);
        $this->seat($full);
        $waiting = $this->seat($full, $this->gone, 'waiting_list', 1);
        $behind = $this->seat($full, status: 'waiting_list', position: 2);
        $pending = $this->seat($this->makeTable(['auto_confirm' => false]), $this->gone, 'pending');
        $spectator = $this->seat($this->makeTable(['max_spectators' => 1]), $this->gone, role: 'spectator');

        $this->leave($way);

        foreach ([$waiting, $pending, $spectator] as $registration) {
            $this->assertStatus('cancelled', $registration);
        }
        $this->assertStatus('waiting_list', $behind);
        Notification::assertNothingSent();
    }

    #[DataProvider('waysOfLeaving')]
    public function test_what_has_started_does_not_change(string $way): void
    {
        $playing = $this->seat($this->makeTable(['starts_at' => now()->subHour(), 'status' => 'scheduled']), $this->gone);
        $startedEarly = $this->seat($this->makeTable(['starts_at' => now()->addHour(), 'status' => 'in_progress']), $this->gone);
        $startsNow = $this->seat($this->makeTable(['starts_at' => now()]), $this->gone);
        $played = $this->seat($this->makeTable(['starts_at' => now()->subMonth(), 'status' => 'completed']), $this->gone);
        $missed = $this->seat($this->makeTable(['starts_at' => now()->subMonth(), 'status' => 'completed']), $this->gone, 'no_show');

        $this->leave($way);

        foreach ([$playing, $startedEarly, $startsNow, $played] as $registration) {
            $this->assertStatus('confirmed', $registration);
        }
        $this->assertStatus('no_show', $missed);
    }

    public function test_an_unpublished_table_frees_the_seat_and_moves_nobody_up(): void
    {
        $table = $this->makeTable(['max_players' => 1, 'is_published' => false, 'status' => 'draft']);
        $seat = $this->seat($table, $this->gone);
        $next = $this->seat($table, status: 'waiting_list', position: 1);

        $this->leave('deactivate');

        $this->assertStatus('cancelled', $seat);
        $this->assertStatus('waiting_list', $next);
        Notification::assertNothingSent();
    }

    public function test_a_table_marked_full_by_hand_leaves_the_seat_to_whoever_directs_it(): void
    {
        $table = $this->makeTable(['max_players' => 1, 'status' => 'full']);
        $seat = $this->seat($table, $this->gone);
        $next = $this->seat($table, status: 'waiting_list', position: 1);

        $this->leave('deactivate');

        $this->assertStatus('cancelled', $seat);
        $this->assertStatus('waiting_list', $next);
    }

    public function test_a_seat_taken_as_a_guest_with_the_verified_address_is_theirs(): void
    {
        $theirs = $this->makeParticipant($this->makeTable(), ['email' => 'Ana@example.test', 'first_name' => 'Ana']);
        $somebodyElses = $this->makeParticipant($this->makeTable(), ['email' => 'luis@example.test', 'first_name' => 'Luis']);

        $this->leave('deactivate');

        $this->assertStatus('cancelled', $theirs);
        $this->assertStatus('confirmed', $somebodyElses);
        // Not even to the address of the guest: it is the account that went
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, string|null>}>
     */
    public static function guestsWhoMayBeSomebodyElse(): array
    {
        return [
            'another name' => [['first_name' => 'Luis', 'last_name' => 'Ruiz']],
            'the surname only' => [['first_name' => 'Ruiz', 'last_name' => null]],
            'one more surname' => [['first_name' => 'Ana', 'last_name' => 'Ruiz Gil']],
        ];
    }

    /**
     * @param  array<string, string|null>  $name
     */
    #[DataProvider('guestsWhoMayBeSomebodyElse')]
    public function test_a_guest_with_the_same_address_and_another_name_keeps_the_seat(array $name): void
    {
        $family = $this->makeParticipant($this->makeTable(), ['email' => 'ana@example.test', ...$name]);

        $this->leave('both');

        $this->assertStatus('confirmed', $family);
    }

    #[DataProvider('waysOfLeaving')]
    public function test_a_guest_at_a_table_where_the_account_had_its_own_seat_is_somebody_else(string $way): void
    {
        $table = $this->makeTable();
        $own = $this->seat($table, $this->gone);
        $guest = $this->makeParticipant($table, ['email' => 'ana@example.test', 'first_name' => 'Ana']);

        $this->leave($way);
        $this->releaseAgain();

        $this->assertStatus('cancelled', $own);
        $this->assertStatus('confirmed', $guest);
    }

    /**
     * Its data goes in the same transaction that deactivates it, or without deactivating it at all, so
     * the jobs find neither name nor address.
     *
     * @return array<string, array{string}>
     */
    public static function erasedAtOnce(): array
    {
        return ['deactivated and anonymized at once' => ['at once'], 'anonymized only' => ['anonymize']];
    }

    #[DataProvider('erasedAtOnce')]
    public function test_the_guest_seat_of_an_account_erased_at_once_is_for_the_next_person_waiting(string $way): void
    {
        [$own, $asGuest] = [$this->makeTable(['max_players' => 1]), $this->makeTable(['max_players' => 1])];
        $director = UserModel::factory()->create();
        $this->directTable($this->makeDirector(['user_id' => $director->id]), $asGuest);
        $seats = [
            $this->seat($own, $this->gone),
            $this->makeParticipant($asGuest, ['email' => 'Ana@example.test', 'first_name' => 'ANA ', 'last_name' => 'Ruíz']),
        ];
        $next = [$this->seat($own, status: 'waiting_list', position: 1), $this->seat($asGuest, status: 'waiting_list', position: 1)];

        $this->leave($way);

        foreach ($seats as $i => $seat) {
            $this->assertStatus('cancelled', $seat);
            $this->assertStatus('confirmed', $next[$i]);
            Notification::assertSentToTimes($next[$i]->user, WaitingListPromotionNotification::class, 1);
        }
        $this->assertNull($seats[1]->email);
        Notification::assertSentToTimes($director, ParticipantCancelledNotification::class, 1);
        Notification::assertSentTo($director, function (ParticipantCancelledNotification $notification) use ($director): bool {
            $this->assertStringNotContainsStringIgnoringCase('Ruíz', (string) $notification->toMail($director)->render());

            return true;
        });
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function newOrReused(): array
    {
        return ['a new registration' => [false], 'one cancelled before, taken up again' => [true]];
    }

    #[DataProvider('newOrReused')]
    public function test_a_seat_taken_as_a_guest_after_leaving_is_kept(bool $reused): void
    {
        config()->set('modules.settings.game-tables.guest_accounts.mode', 'allow_guest');
        $table = $this->makeTable();
        $registrations = app(RegistrationServiceInterface::class);
        $form = new RegisterParticipantDTO($table->id, null, ParticipantRole::Player, firstName: 'Ana', lastName: 'Ruiz', email: 'ana@example.test');

        if ($reused) {
            $registrations->cancel($registrations->registerGuest($form)->id);
        }

        $this->leave('deactivate');
        $this->travel(1)->minutes();
        $seat = ParticipantModel::query()->findOrFail($registrations->registerGuest($form)->id);
        $this->assertSame(1, ParticipantModel::query()->count());
        $status = $seat->status->value;

        $this->releaseAgain();
        $this->leave('anonymize');

        $this->assertStatus($status, $seat);
        $this->assertNull($seat->email);
    }

    public function test_looking_at_what_would_go_releases_no_seat_and_tells_nobody(): void
    {
        $table = $this->makeTable(['max_players' => 1]);
        $seat = $this->makeParticipant($table, ['email' => 'ana@example.test', 'first_name' => 'Ana']);
        $next = $this->seat($table, status: 'waiting_list', position: 1);
        $before = $this->everything();
        Queue::fake();

        $this->assertTrue(app(PersonalDataReaderInterface::class)->previewErasure(PersonalDataSubject::forAccount($this->gone->id, 'ana@example.test'))->isRead());

        $this->assertEquals($before, $this->everything());
        $this->assertStatus('confirmed', $seat);
        $this->assertStatus('waiting_list', $next);
        Queue::assertNotPushed(TellOfReleasedSeat::class);
        Notification::assertNothingSent();
    }

    public function test_a_notice_that_fails_undoes_no_erasure_and_is_tried_again(): void
    {
        $table = $this->makeTable(['max_players' => 1]);
        $seat = $this->makeParticipant($table, ['email' => 'ana@example.test', 'first_name' => 'Ana']);
        $next = $this->seat($table, status: 'waiting_list', position: 1);
        Queue::fake();
        $this->leave('anonymize');

        /** @var TellOfReleasedSeat $job */
        $job = Queue::pushed(TellOfReleasedSeat::class)->sole();
        $this->assertSame([3, [30, 120]], [$job->tries, $job->backoff]);
        $this->assertStringNotContainsString('ana@', serialize($job));
        $this->assertStatus('cancelled', $seat);
        $this->assertStatus('confirmed', $next);
        Notification::assertNothingSent();

        $this->listenerFails = true;
        Event::listen(ParticipantPromotedFromWaitingList::class, function (): void {
            if ($this->listenerFails) {
                throw new RuntimeException('Fallo con ana@example.test dentro');
            }
        });

        try {
            $job->handle();
            $this->fail('It should have asked for another try');
        } catch (SeatsNotReleasedException $exception) {
            $this->assertStringNotContainsString('ana@', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }

        $this->listenerFails = false;
        $job->handle();
        Notification::assertSentTo($next->user, WaitingListPromotionNotification::class);
    }

    public function test_an_address_nobody_verified_proves_nothing(): void
    {
        $this->gone->forceFill(['email_verified_at' => null])->saveQuietly();
        $guest = $this->makeParticipant($this->makeTable(), ['email' => 'ana@example.test', 'first_name' => 'Ana']);

        $this->leave('deactivate');

        $this->assertStatus('confirmed', $guest);
    }

    public function test_whoever_directs_hears_of_the_seat_as_of_any_other_cancellation(): void
    {
        $table = $this->makeTable();
        $director = UserModel::factory()->create();
        $this->directTable($this->makeDirector(['user_id' => $director->id]), $table);
        $this->seat($table, $this->gone);

        $this->leave('deactivate');

        Notification::assertSentToTimes($director, ParticipantCancelledNotification::class, 1);
        Notification::assertSentTo($director, function (ParticipantCancelledNotification $notification) use ($director): bool {
            $this->assertStringContainsString('Ana', (string) $notification->toMail($director)->render());

            return $notification->participantUserId === $this->gone->id;
        });
        Notification::assertCount(1);
    }

    public function test_an_anonymized_person_is_not_named_to_whoever_directs(): void
    {
        $table = $this->makeTable();
        $director = UserModel::factory()->create();
        $this->directTable($this->makeDirector(['user_id' => $director->id]), $table);
        $this->seat($table, $this->gone);

        $this->leave('anonymize');

        Notification::assertSentTo($director, function (ParticipantCancelledNotification $notification) use ($director): bool {
            $mail = (string) $notification->toMail($director)->render();
            $this->assertStringContainsString('Alguien', $mail);
            $this->assertStringNotContainsString('Ana', $mail);

            return ! $notification->toSiteNotification($director) instanceof SiteNotificationDTO;
        });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function campaignsNotOver(): array
    {
        return ['recruiting' => ['recruiting'], 'active' => ['active'], 'on hold' => ['on_hold']];
    }

    #[DataProvider('campaignsNotOver')]
    public function test_it_leaves_the_roster_of_a_campaign_that_is_not_over(string $status): void
    {
        $director = UserModel::factory()->create();
        $campaign = $this->makeCampaign(['status' => $status]);
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $campaign);
        $played = $this->seat($this->makeTable(['campaign_id' => $campaign->id, 'starts_at' => now()->subWeek(), 'status' => 'completed']), $this->gone, fromRoster: true);
        $next = $this->makeTable(['campaign_id' => $campaign->id, 'max_players' => 1]);
        $upcoming = $this->seat($next, $this->gone, fromRoster: true);
        $waiting = $this->seat($next, status: 'waiting_list', position: 1);
        $this->enter($campaign, $this->gone);

        $this->leave('deactivate');

        $this->assertFalse($this->inRoster($campaign));
        $this->assertStatus('confirmed', $played);
        $this->assertStatus('cancelled', $upcoming);
        // As on leaving: coming back to the campaign signs them up again
        $this->assertSame('left_roster', $upcoming->refresh()->cancellation_reason?->value);
        $this->assertStatus('confirmed', $waiting);
        // Told once of the campaign, not once per session
        Notification::assertSentToTimes($director, CampaignPlayerLeftNotification::class, 1);
        Notification::assertNotSentTo($director, ParticipantCancelledNotification::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function campaignsOver(): array
    {
        return ['completed' => ['completed'], 'cancelled' => ['cancelled']];
    }

    #[DataProvider('campaignsOver')]
    public function test_a_campaign_that_is_over_keeps_its_roster(string $status): void
    {
        $campaign = $this->makeCampaign(['status' => $status]);
        $this->enter($campaign, $this->gone);

        $this->leave('deactivate');

        $this->assertTrue($this->inRoster($campaign));
        Notification::assertNothingSent();
    }

    /**
     * Nobody hears that they left the campaign, since they did not.
     */
    #[DataProvider('campaignsOver')]
    public function test_whoever_directs_hears_of_a_seat_in_a_session_of_a_campaign_that_is_over(string $status): void
    {
        $campaign = $this->makeCampaign(['status' => $status]);
        $this->enter($campaign, $this->gone);
        $session = $this->makeTable(['campaign_id' => $campaign->id]);
        $director = UserModel::factory()->create();
        $this->directTable($this->makeDirector(['user_id' => $director->id]), $session);
        // Enrolled from the roster when the session was made
        $seat = ParticipantModel::query()->where('game_table_id', $session->id)->sole();
        $this->assertTrue($seat->from_roster);

        $this->leave('deactivate');

        $this->assertStatus('cancelled', $seat);
        Notification::assertSentToTimes($director, ParticipantCancelledNotification::class, 1);
        Notification::assertNotSentTo($director, CampaignPlayerLeftNotification::class);
    }

    public function test_a_pending_request_to_join_is_withdrawn(): void
    {
        $campaign = $this->makeCampaign(['status' => 'recruiting']);
        $pending = $this->request($campaign, 'pending');
        $rejected = $this->request($this->makeCampaign(), 'rejected');

        $this->leave('deactivate');

        $this->assertSame('withdrawn', $pending->refresh()->status->value);
        $this->assertNotNull($pending->decided_at);
        $this->assertSame('Quiero jugar', $pending->message);
        $this->assertSame('rejected', $rejected->refresh()->status->value);
        Notification::assertNothingSent();
    }

    public function test_whoever_comes_back_signs_up_again(): void
    {
        $table = $this->makeTable();
        $campaign = $this->makeCampaign();
        $seat = $this->seat($table, $this->gone);
        $this->enter($campaign, $this->gone);
        $this->leave('deactivate');

        $this->gone->restore();

        $this->assertStatus('cancelled', $seat);
        $this->assertFalse($this->inRoster($campaign));

        $this->signUp($table);
        $this->enter($campaign, $this->gone);
        $this->assertStatus('confirmed', $seat);

        // The same job once more, late: the account is there again
        $this->releaseAgain();
        $this->assertStatus('confirmed', $seat);
        $this->assertTrue($this->inRoster($campaign));
    }

    public function test_an_account_restored_before_the_job_runs_loses_nothing(): void
    {
        Queue::fake();
        $seat = $this->seat($this->makeTable(), $this->gone);
        $this->leave('deactivate');
        $this->gone->restore();

        $this->releaseAgain();

        $this->assertStatus('confirmed', $seat);
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $table = $this->makeTable(['max_players' => 1]);
        $this->seat($table, $this->gone);
        $this->seat($table, status: 'waiting_list', position: 1);
        $this->seat($table, status: 'waiting_list', position: 2);
        $campaign = $this->makeCampaign();
        $this->enter($campaign, $this->gone);
        $this->request($this->makeCampaign(), 'pending');
        $this->leave('deactivate');
        $before = $this->everything();
        $sent = $this->sent();

        $this->travel(5)->minutes();
        $this->releaseAgain();

        $this->assertEquals($before, $this->everything());
        $this->assertSame($sent, $this->sent());
    }

    public function test_the_history_says_the_site_did_it_and_why(): void
    {
        $seat = $this->seat($this->makeTable(), $this->gone);
        // Whoever deactivates the account did not cancel the seat
        $this->actingAs(UserModel::factory()->admin()->create());

        $this->leave('deactivate');

        $change = ParticipantStatusLogModel::query()->where('participant_id', $seat->id)->where('to_status', 'cancelled')->sole();
        $this->assertSame('system', $change->actor_kind->value);
        $this->assertNull($change->actor_user_id);
        $this->assertSame(__('game-tables::messages.gone_account.reason'), $change->reason);
    }

    public function test_a_seat_that_fails_holds_up_no_other_and_is_tried_again(): void
    {
        $log = Log::spy();
        $broken = $this->makeTable(['max_players' => 1, 'starts_at' => now()->addDay()]);
        $stuck = $this->seat($broken, $this->gone);
        $next = $this->seat($broken, status: 'waiting_list', position: 1);
        $other = $this->seat($this->makeTable(['starts_at' => now()->addDays(2)]), $this->gone);
        DB::table('users')->where('id', $this->gone->id)->update(['deleted_at' => now()]);
        $this->listenerFails = true;
        Event::listen(ParticipantPromotedFromWaitingList::class, function (): void {
            if ($this->listenerFails) {
                throw new RuntimeException('Fallo con ana@example.test dentro');
            }
        });

        try {
            $this->releaseAgain();
            $this->fail('It should have asked for another try');
        } catch (SeatsNotReleasedException $exception) {
            $this->assertStringContainsString($this->gone->id, $exception->getMessage());
            $this->assertStringNotContainsString('ana@', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }

        $this->assertStatus('cancelled', $other);
        // Nobody holds a seat they were not told about
        $this->assertStatus('confirmed', $stuck);
        $this->assertStatus('waiting_list', $next);
        $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === [
            'user_id' => $this->gone->id,
            'participant_id' => $stuck->id,
            'exception' => RuntimeException::class,
        ]);

        $this->listenerFails = false;
        $this->releaseAgain();

        $this->assertStatus('cancelled', $stuck);
        $this->assertStatus('confirmed', $next);
    }

    public function test_it_is_queued_after_the_commit_and_tried_three_times(): void
    {
        Queue::fake();
        $seat = $this->seat($this->makeTable(), $this->gone);

        $this->leave('deactivate');

        Queue::assertPushed(CallQueuedListener::class, static fn (CallQueuedListener $job): bool => $job->class === ReleaseSeatsOfGoneAccount::class
            && $job->afterCommit === true
            && $job->tries === 3
            && json_encode($job->backoff) === '[30,120]');
        $this->assertStatus('confirmed', $seat);
    }

    public function test_a_deactivation_undone_with_its_transaction_releases_nothing(): void
    {
        $seat = $this->seat($this->makeTable(), $this->gone);
        DB::beginTransaction();
        $this->gone->delete();
        DB::rollBack();

        $this->assertStatus('confirmed', $seat);
    }

    public function test_the_waiting_list_passes_over_accounts_that_are_gone(): void
    {
        $table = $this->makeTable(['max_players' => 1]);
        $leaving = $this->seat($table);
        $deactivated = $this->seat($table, $this->gone, 'waiting_list', 1);
        $anonymized = $this->seat($table, status: 'waiting_list', position: 2);
        $next = $this->seat($table, status: 'waiting_list', position: 3);
        // As accounts that went before the module listened: no event
        DB::table('users')->where('id', $this->gone->id)->update(['deleted_at' => now()]);
        DB::table('users')->where('id', $anonymized->user_id)->update(['anonymized_at' => now()]);

        app(RegistrationServiceInterface::class)->cancel($leaving->id);

        $this->assertStatus('waiting_list', $deactivated);
        $this->assertStatus('waiting_list', $anonymized);
        $this->assertStatus('confirmed', $next);
    }

    public function test_nothing_gives_a_place_to_an_account_that_is_gone(): void
    {
        $table = $this->makeTable();
        $campaign = $this->makeCampaign(['status' => 'recruiting']);
        $session = $this->makeTable(['campaign_id' => $campaign->id]);
        $request = $this->request($campaign, 'pending');
        $member = UserModel::factory()->create();
        $this->enter($campaign, $member);
        DB::table('gametables_campaign_players')->insert(['campaign_id' => $campaign->id, 'user_id' => $this->gone->id]);
        DB::table('users')->where('id', $this->gone->id)->update(['deleted_at' => now()]);

        foreach (['register', 'registerByAdmin'] as $signUp) {
            try {
                app(RegistrationServiceInterface::class)->{$signUp}(new RegisterParticipantDTO($table->id, $this->gone->id, ParticipantRole::Player));
                $this->fail($signUp.' should have been refused');
            } catch (RegistrationNotAllowedException $exception) {
                $this->assertSame('account_unavailable', $exception->reason);
            }
        }

        app(RegistrationServiceInterface::class)->enrollRoster($session->id);

        $this->assertSame([$member->id], ParticipantModel::query()->pluck('user_id')->all());

        DB::table('gametables_campaign_players')->where('user_id', $this->gone->id)->delete();
        $roster = app(CampaignRosterServiceInterface::class);
        foreach ([
            fn () => $roster->requestToJoin($campaign->id, $this->gone->id, null),
            fn () => $roster->acceptRequest($request->id, $member->id),
            fn () => $roster->addUser($campaign->id, $this->gone->id, $member->id),
        ] as $enter) {
            try {
                $enter();
                $this->fail('It should have been refused');
            } catch (RosterActionRefusedException $exception) {
                $this->assertSame('account_not_found', $exception->reason);
            }
        }

        $this->assertFalse($this->inRoster($campaign));
    }

    private function leave(string $way): void
    {
        // Whatever was made in the test comes before
        $this->travel(1)->minutes();

        if ($way === 'at once') {
            // As when the administration deletes an account in use
            DB::transaction(fn () => $this->leave('both'));

            return;
        }

        if ($way !== 'anonymize') {
            $this->gone->delete();
        }

        if ($way !== 'deactivate') {
            $this->app->make(UserServiceInterface::class)->anonymize($this->gone->id);
        }
    }

    private function releaseAgain(): void
    {
        $this->app->make(ReleaseSeatsOfGoneAccount::class)->handle(new UserDeactivated($this->gone->id));
    }

    private function seat(GameTableModel $table, ?UserModel $user = null, string $status = 'confirmed', ?int $position = null, string $role = 'player', bool $fromRoster = false): ParticipantModel
    {
        return $this->makeParticipant($table, [
            'user_id' => ($user ?? UserModel::factory()->create())->id,
            'status' => $status,
            'waiting_list_position' => $position,
            'role' => $role,
            'from_roster' => $fromRoster,
        ]);
    }

    private function signUp(GameTableModel $table): void
    {
        app(RegistrationServiceInterface::class)->register(new RegisterParticipantDTO($table->id, $this->gone->id, ParticipantRole::Player));
    }

    private function enter(CampaignModel $campaign, UserModel $user): void
    {
        app(CampaignRosterRepositoryInterface::class)->add(new CampaignId($campaign->id), $user->id, CarbonImmutable::now());
    }

    private function inRoster(CampaignModel $campaign): bool
    {
        return DB::table('gametables_campaign_players')->where('campaign_id', $campaign->id)->where('user_id', $this->gone->id)->exists();
    }

    private function request(CampaignModel $campaign, string $status): CampaignJoinRequestModel
    {
        return CampaignJoinRequestModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $campaign->id,
            'user_id' => $this->gone->id,
            'status' => $status,
            'message' => 'Quiero jugar',
        ]);
    }

    private function assertStatus(string $status, ParticipantModel $registration): void
    {
        $this->assertSame($status, $registration->refresh()->status->value);
    }

    /**
     * @return array<string, mixed>
     */
    private function everything(): array
    {
        $rows = [];

        foreach (['gametables_participants', 'gametables_participant_status_log', 'gametables_campaign_join_requests'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->all();
        }

        return [...$rows, 'roster' => DB::table('gametables_campaign_players')->get()->all()];
    }

    private function sent(): int
    {
        return collect(Notification::sentNotifications())->flatten(3)->count();
    }
}
