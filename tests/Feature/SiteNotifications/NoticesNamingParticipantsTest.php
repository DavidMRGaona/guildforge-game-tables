<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\SiteNotifications;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\UserServiceInterface;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationItemDTO;
use App\Application\SiteNotifications\Services\NoticesNamingPeopleInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\PersonalData\ValueObjects\PersonReference;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\GameTables\Console\Commands\AnonymizeGuestsCommand;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Events\CampaignInvitationSent;
use Modules\GameTables\Domain\Events\GuestRegistered;
use Modules\GameTables\Domain\Events\ParticipantCancelled;
use Modules\GameTables\Domain\Events\ParticipantPromotedFromWaitingList;
use Modules\GameTables\Domain\Events\ParticipantRegistered;
use Modules\GameTables\Domain\Repositories\ParticipantRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\ParticipantId;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Filament\Resources\GameTableResource\Pages\EditGameTable;
use Modules\GameTables\Filament\Resources\GameTableResource\RelationManagers\ParticipantsRelationManager;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Notifications\ParticipantCancelledNotification;
use Modules\GameTables\Notifications\ParticipantRegisteredNotification;
use Modules\GameTables\Notifications\WaitingListPromotionGmNotification;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;
use Tests\Support\SiteNotifications\AssertsNamedPeople;

/**
 * The notices of whoever directs a table name who signs up, leaves or gets a seat: they say so, and
 * go when that person's data goes.
 */
final class NoticesNamingParticipantsTest extends ModuleTestCase
{
    use AssertsNamedPeople;
    use BuildsTablesAndCampaigns;
    use InteractsWithModulePanel;

    /** As it is stored: written out here, so changing it by mistake is seen. */
    private const string PARTICIPANT = 'game-tables.participant';

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $director;

    private GameTableModel $table;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('es');
        config()->set('modules.settings.game-tables', []);

        $this->director = UserModel::factory()->create(['name' => 'John Doe']);
        $this->table = $this->makeTable(['title' => 'La tumba']);
        $this->directTable($this->makeDirector(['user_id' => $this->director->id]), $this->table);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function kinds(): array
    {
        return ['registered' => ['registered'], 'cancelled' => ['cancelled'], 'promoted' => ['promoted']];
    }

    #[DataProvider('kinds')]
    public function test_a_notice_names_the_registration_of_a_guest(string $kind): void
    {
        $guest = $this->guest();

        $this->assertNoticeNames([$this->named($guest)], $this->noticeOf($kind, $guest->id, null)->toSiteNotification($this->director));
    }

    #[DataProvider('kinds')]
    public function test_a_notice_names_the_registration_of_an_account_besides_the_account(string $kind): void
    {
        $user = UserModel::factory()->create();
        $participant = $this->makeParticipant($this->table, ['user_id' => $user->id]);

        $this->assertNoticeNames(
            [PersonReference::account($user->id), $this->named($participant)],
            $this->noticeOf($kind, $participant->id, $user->id)->toSiteNotification($this->director),
        );
    }

    #[DataProvider('kinds')]
    public function test_a_notice_queued_before_it_said_whom_it_names_is_kept_only_for_an_account(string $kind): void
    {
        $user = UserModel::factory()->create();

        $this->assertNull($this->noticeOf($kind, null, null)->toSiteNotification($this->director));
        $this->assertNoticeNames([PersonReference::account($user->id)], $this->noticeOf($kind, null, $user->id)->toSiteNotification($this->director));
    }

    public function test_every_listener_says_whom_its_notice_names(): void
    {
        $user = UserModel::factory()->create();
        $guest = $this->guest();
        $own = $this->makeParticipant($this->table, ['user_id' => $user->id]);
        $bell = $this->app->make(SiteNotificationServiceInterface::class);

        $events = [
            [fn () => $this->signUp($guest), $guest],
            [fn () => event(new ParticipantRegistered($own->id, $this->table->id, $user->id, 'player', ParticipantStatus::Confirmed)), $own],
            [fn () => event(new ParticipantCancelled($guest->id, $this->table->id, null, true)), $guest],
            [fn () => event(new ParticipantPromotedFromWaitingList($guest->id, $this->table->id, null)), $guest],
        ];

        foreach ($events as [$happen, $participant]) {
            DB::table('site_notifications')->where('user_id', $this->director->id)->delete();
            $happen();

            $this->assertCount(1, $bell->latest($this->director, 10));
            $this->assertContains($this->named($participant)->value(), $this->storedReferences());
        }
    }

    public function test_erasing_a_guest_forgets_their_notices_and_nobody_elses(): void
    {
        $guest = $this->guest();
        $other = $this->guest('Luis', 'luis@example.com');
        $this->keepNoticesNaming($this->named($guest));
        $this->keepNoticesNaming($this->named($other));

        $this->erase(PersonalDataSubject::forEmail('ana@example.com'));

        $this->assertNoNoticeNames($this->named($guest));
        $this->assertSame([1, 1], $this->noticesNaming($this->named($other)));
    }

    public function test_anonymizing_an_account_forgets_what_names_its_registration_as_a_guest(): void
    {
        $user = UserModel::factory()->create();
        $guest = $this->guest();
        $this->signUp($guest);
        $this->assertStringContainsString('Ana', $this->onlyNotice()->title);
        // Taken to an account since: only the registration tells whose the notice is
        $guest->update(['user_id' => $user->id, 'first_name' => null, 'last_name' => null, 'email' => null]);

        $this->app->make(UserServiceInterface::class)->anonymize($user->id);

        $this->assertNoNoticeNames($this->named($guest));
        $this->assertSame([], $this->notices());
    }

    public function test_a_group_goes_whole_with_the_guest_it_names(): void
    {
        $guest = $this->guest();
        $this->signUp($guest);
        $this->signUp($this->guest('Luis', 'luis@example.com'));
        $this->assertSame(2, $this->onlyNotice()->count);

        $this->erase(PersonalDataSubject::forEmail('ana@example.com'));

        $this->assertSame([], $this->notices());
    }

    public function test_the_period_of_the_guests_forgets_their_notices(): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(AnonymizeGuestsCommand::class));
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $table = $this->makeTable(['starts_at' => now()->subDays(120)]);
        $guest = $this->makeParticipant($table, ['first_name' => 'Ana', 'email' => 'ana@example.com']);
        ParticipantModel::query()->whereKey($guest->id)->update(['created_at' => now()->subDays(130)]);
        $this->keepNoticesNaming($this->named($guest));

        Artisan::call('game-tables:anonymize-guests');

        $this->assertNotNull($guest->refresh()->anonymized_at);
        $this->assertNoNoticeNames($this->named($guest));
    }

    public function test_cleaning_a_name_written_back_after_the_erasure_forgets_the_notices_again(): void
    {
        $guest = $this->guest();
        $clean = $this->guest('Luis', 'luis@example.com');
        ParticipantModel::query()->whereKey([$guest->id, $clean->id])->update(['anonymized_at' => now()]);
        $this->erase(PersonalDataSubject::forEmail('luis@example.com'));
        $this->keepNoticesNaming($this->named($guest));

        $this->app->make(PersonalDataEraser::class)->eraseLeftovers();

        $this->assertNull($guest->refresh()->email);
        $this->assertNoNoticeNames($this->named($guest));
    }

    public function test_an_erasure_that_cannot_forget_the_notices_erases_nothing(): void
    {
        $guest = $this->guest();
        $this->failToForget();

        $this->assertThrows(fn () => $this->erase(PersonalDataSubject::forEmail('ana@example.com')), RuntimeException::class);

        $this->assertSame('Ana', $guest->refresh()->first_name);
    }

    public function test_deleting_registrations_from_the_panel_forgets_their_notices(): void
    {
        $this->registerOnAdminPanel([GameTableResource::class]);
        $this->actingAsPanelAdmin();
        $one = $this->guest(status: 'cancelled');
        $two = $this->guest('Luis', 'luis@example.com', 'cancelled');
        $kept = $this->guest('Eva', 'eva@example.com');
        array_map(fn (ParticipantModel $participant) => $this->keepNoticesNaming($this->named($participant)), [$one, $two, $kept]);

        $list = Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $this->table->refresh(), 'pageClass' => EditGameTable::class]);
        $list->callTableAction('delete', $one);
        $this->assertNoNoticeNames($this->named($one));
        // The one that holds a seat stays, and so do its notices
        $list->callTableBulkAction('delete', [$two, $kept]);

        $this->assertSame([$kept->id], $this->table->participants()->pluck('id')->all());
        $this->assertNoNoticeNames($this->named($two));
        $this->assertSame([1, 1], $this->noticesNaming($this->named($kept)));
    }

    public function test_deleting_a_registration_through_the_repository_forgets_its_notices_or_does_nothing(): void
    {
        $guest = $this->guest();
        $this->keepNoticesNaming($this->named($guest));
        $delete = fn () => $this->app->make(ParticipantRepositoryInterface::class)->delete(new ParticipantId($guest->id));
        $real = $this->app->make(NoticesNamingPeopleInterface::class);

        $this->failToForget();
        $this->assertThrows($delete, RuntimeException::class);
        $this->assertNotNull($guest->fresh());

        $this->app->instance(NoticesNamingPeopleInterface::class, $real);
        $delete();
        $this->assertNull($guest->fresh());
        $this->assertNoNoticeNames($this->named($guest));
    }

    public function test_deleting_a_table_forgets_the_notices_that_name_its_participants(): void
    {
        $guest = $this->guest();
        $elsewhere = $this->makeParticipant($this->makeTable(), ['first_name' => 'Luis']);
        $this->keepNoticesNaming($this->named($guest));
        $this->keepNoticesNaming($this->named($elsewhere));

        $this->table->delete();

        $this->assertNull($guest->fresh());
        $this->assertNoNoticeNames($this->named($guest));
        $this->assertSame([1, 1], $this->noticesNaming($this->named($elsewhere)));
    }

    public function test_a_notice_still_in_the_queue_never_reaches_the_bell_once_the_guest_is_erased(): void
    {
        $this->queueNotices();
        $this->signUp($this->guest());
        $this->signUp($this->guest('Luis', 'luis@example.com'));

        $this->erase(PersonalDataSubject::forEmail('ana@example.com'));
        $this->workTheQueue();

        $notice = $this->onlyNotice();
        $this->assertSame(1, $notice->count);
        $this->assertStringContainsString('Luis', $notice->title);
    }

    public function test_a_notice_still_in_the_queue_never_reaches_the_bell_once_the_registration_is_deleted(): void
    {
        $this->queueNotices();
        $guest = $this->guest(status: 'cancelled');
        event(new ParticipantCancelled($guest->id, $this->table->id, null, true));

        $this->app->make(ParticipantRepositoryInterface::class)->delete(new ParticipantId($guest->id));
        $this->workTheQueue();

        $this->assertSame([], $this->notices());
    }

    public function test_a_notice_still_in_the_queue_finds_the_account_that_took_the_registration_erased(): void
    {
        $this->queueNotices();
        $user = UserModel::factory()->create();
        $guest = $this->guest();
        $this->signUp($guest);
        $guest->update(['user_id' => $user->id, 'first_name' => null, 'last_name' => null, 'email' => null]);

        $this->app->make(UserServiceInterface::class)->anonymize($user->id);
        $this->workTheQueue();

        $this->assertSame([], $this->notices());
    }

    public function test_an_invitation_sent_again_after_its_sender_is_erased_names_nobody(): void
    {
        $campaign = $this->makeCampaign();
        $invited = UserModel::factory()->create(['email' => 'invitada@example.com']);
        $token = str_repeat('a', 64);
        $invitation = CampaignInvitationModel::create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $campaign->id,
            'email' => 'invitada@example.com',
            'invited_by_user_id' => $this->director->id,
            'inviter_name' => 'John Doe',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(14),
            'send_count' => 1,
            'last_sent_at' => now(),
        ]);
        $this->app->make(UserServiceInterface::class)->anonymize($this->director->id);

        event(new CampaignInvitationSent($invitation->id, $campaign->id, 'invitada@example.com', $token));

        $notices = $this->app->make(SiteNotificationServiceInterface::class)->latest($invited, 10);
        $this->assertCount(1, $notices);
        $this->assertStringContainsString('La dirección de la campaña', $notices[0]->title);
        $this->assertSame(0, DB::table('site_notification_people')->count());
    }

    private function named(ParticipantModel $participant): PersonReference
    {
        return PersonReference::of(self::PARTICIPANT, $participant->id);
    }

    private function noticeOf(string $kind, ?string $participantId, ?string $userId): HasSiteNotification
    {
        return match ($kind) {
            'registered' => new ParticipantRegisteredNotification('Ana', $this->table->id, 'La tumba', null, null, 'player', participantUserId: $userId, participantId: $participantId),
            'cancelled' => new ParticipantCancelledNotification('Ana', $this->table->id, 'La tumba', null, null, $userId, $participantId),
            default => new WaitingListPromotionGmNotification('Ana', $this->table->id, 'La tumba', null, null, participantUserId: $userId, participantId: $participantId),
        };
    }

    private function guest(string $name = 'Ana', string $email = 'ana@example.com', string $status = 'confirmed'): ParticipantModel
    {
        return $this->makeParticipant($this->table, ['first_name' => $name, 'last_name' => 'García', 'email' => $email, 'status' => $status]);
    }

    private function signUp(ParticipantModel $guest): void
    {
        event(new GuestRegistered($guest->id, $this->table->id, (string) $guest->email, (string) $guest->first_name, 'player', Str::random(64), ParticipantStatus::Confirmed));
    }

    private function erase(PersonalDataSubject $subject): void
    {
        DB::transaction(fn () => $this->app->make(ParticipantsPersonalDataSource::class)->eraseFor($subject));
    }

    private function failToForget(): void
    {
        $notices = $this->createStub(NoticesNamingPeopleInterface::class);
        $notices->method('forget')->willThrowException(new RuntimeException('No notices today'));
        $this->app->instance(NoticesNamingPeopleInterface::class, $notices);
    }

    private function queueNotices(): void
    {
        config()->set('queue.default', 'database');
    }

    /** One job at a time until none is left, as a worker does. */
    private function workTheQueue(): void
    {
        $this->assertGreaterThan(0, DB::table('jobs')->count());

        for ($left = 50; $left > 0 && DB::table('jobs')->exists(); $left--) {
            Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
        }

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /**
     * @return list<SiteNotificationItemDTO>
     */
    private function notices(): array
    {
        return $this->app->make(SiteNotificationServiceInterface::class)->latest($this->director, 10);
    }

    private function onlyNotice(): SiteNotificationItemDTO
    {
        $notices = $this->notices();
        $this->assertCount(1, $notices);

        return $notices[0];
    }

    /**
     * @return list<string> Whom the director's notices name.
     */
    private function storedReferences(): array
    {
        return array_values(DB::table('site_notification_people')
            ->whereIn('site_notification_id', DB::table('site_notifications')->where('user_id', $this->director->id)->select('id'))
            ->pluck('reference')
            ->map(static fn (mixed $reference): string => is_string($reference) ? $reference : '')
            ->all());
    }
}
