<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\GoneAccounts;

use App\Application\Services\UserServiceInterface;
use App\Domain\Events\UserDeactivated;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\GameTables\Application\Services\NotificationRecipientResolverInterface;
use Modules\GameTables\Domain\Exceptions\GoneDirectorNotToldException;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Listeners\NotifyStaffOfGoneDirector;
use Modules\GameTables\Notifications\DirectorGoneNotification;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Whoever directs keeps the role when their account goes: the staff is told, without a name, to decide
 * who takes over (game-tables#418).
 */
final class GoneDirectorTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $gone;

    private UserModel $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 18:00:00'));
        // Where the notices lead
        $this->registerOnAdminPanel([GameTableResource::class, CampaignResource::class]);
        $this->staff = UserModel::factory()->admin()->create();
        $this->gone = UserModel::factory()->create(['name' => 'Ana Ruiz', 'display_name' => 'Ana', 'email' => 'ana@example.test']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function waysOfLeaving(): array
    {
        return [
            'deactivated, main' => ['deactivate', 'main'],
            'deactivated, helping' => ['deactivate', 'co_gm'],
            'anonymized' => ['anonymize', 'main'],
            'both, one after the other' => ['both', 'main'],
            'both at once' => ['at once', 'main'],
        ];
    }

    #[DataProvider('waysOfLeaving')]
    public function test_the_staff_is_told_once_of_each_table_and_campaign_and_the_role_stays(string $way, string $role): void
    {
        Notification::fake();
        $director = $this->makeDirector(['user_id' => $this->gone->id, 'role' => $role]);
        $table = $this->makeTable(['title' => 'La tumba']);
        $campaign = $this->makeCampaign(['title' => 'La cripta']);
        // Inherits its direction: the campaign speaks for it
        $this->makeTable(['title' => 'Sesión 1', 'campaign_id' => $campaign->id]);
        $this->directTable($director, $table);
        $this->directCampaign($director, $campaign);

        $this->leave($way);

        $this->assertSame([$this->gone->id], $table->gameMasters()->pluck('user_id')->all());
        $this->assertSame([$this->gone->id], $campaign->gameMasters()->pluck('user_id')->all());
        Notification::assertCount(2);
        $said = Notification::sent($this->staff, DirectorGoneNotification::class)
            ->map(fn (DirectorGoneNotification $notification): string => $notification->toMail($this->staff)->render().json_encode($notification->toSiteNotification($this->staff), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->implode('');
        foreach (['La tumba', 'La cripta', '/admin/', $campaign->id, (string) $table->slug] as $expected) {
            $this->assertStringContainsString($expected, $said);
        }
        foreach (['Ana', 'Ruiz', 'ana@', $this->gone->id, 'Sesión 1'] as $unsaid) {
            $this->assertStringNotContainsString($unsaid, $said);
        }
    }

    public function test_what_is_over_started_or_never_sent_says_nothing(): void
    {
        Notification::fake();
        $director = $this->makeDirector(['user_id' => $this->gone->id]);
        $this->directTable($director, $this->makeTable(['starts_at' => now()->subHour()]));
        $this->directTable($director, $this->makeTable(['status' => 'in_progress']));
        $this->directTable($director, $this->makeTable(['status' => 'cancelled']));
        $this->directTable($director, $this->makeTable(['status' => 'draft', 'is_published' => false, 'frontend_creation_status' => 'draft']));
        // Sent back before 2.10.0, a draft all the same
        $this->directTable($director, $this->makeTable(['status' => 'draft', 'is_published' => false, 'frontend_creation_status' => 'rejected']));
        $this->directCampaign($director, $this->makeCampaign(['frontend_creation_status' => 'rejected']));
        $this->directCampaign($director, $this->makeCampaign(['status' => 'completed']));
        $this->directCampaign($director, $this->makeCampaign(['status' => 'cancelled']));

        $this->leave('deactivate');

        Notification::assertNothingSent();
    }

    public function test_whoever_created_a_campaign_on_the_website_directs_it(): void
    {
        Notification::fake();
        $this->makeCampaign(['created_by' => $this->gone->id, 'frontend_creation_status' => 'approved']);
        // Typed in the panel: staff, not direction
        $this->makeCampaign(['created_by' => $this->gone->id]);

        $this->leave('deactivate');

        Notification::assertSentToTimes($this->staff, DirectorGoneNotification::class, 1);
    }

    public function test_it_reaches_the_bell_in_one_row_and_names_nobody(): void
    {
        foreach (['La tumba', 'La torre'] as $title) {
            $this->directTable($this->makeDirector(['user_id' => $this->gone->id]), $this->makeTable(['title' => $title]));
        }

        $this->leave('deactivate');

        $row = DB::table('site_notifications')->where('user_id', $this->staff->id)->sole();
        $this->assertSame('2 mesas o campañas dirigidas por alguien que ya no tiene cuenta activa', $row->title);
        $this->assertSame(2, (int) $row->count);
        $this->assertStringNotContainsString($this->gone->id, (string) $row->actor_ids);
        $this->assertDatabaseCount('site_notification_people', 0);
    }

    public function test_a_notice_still_queued_is_dropped_once_there_is_nothing_to_decide(): void
    {
        $table = $this->makeTable();
        $director = $this->makeDirector(['user_id' => $this->gone->id]);
        $this->directTable($director, $table);
        $notice = DirectorGoneNotification::ofTable($table->id, $table->title);

        $this->assertFalse($notice->shouldSend($this->staff));

        Notification::fake();
        $this->leave('deactivate');
        $this->assertTrue($notice->shouldSend($this->staff));
        $this->assertFalse($notice->shouldSend(UserModel::factory()->create()));

        $director->update(['user_id' => UserModel::factory()->create()->id]);
        $this->assertFalse($notice->shouldSend($this->staff));
    }

    public function test_an_account_recovered_before_the_job_runs_says_nothing(): void
    {
        Notification::fake();
        $this->directTable($this->makeDirector(['user_id' => $this->gone->id]), $this->makeTable());

        $this->app->make(NotifyStaffOfGoneDirector::class)->handle(new UserDeactivated($this->gone->id));

        Notification::assertNothingSent();
    }

    public function test_it_is_queued_after_the_commit_and_a_failure_tells_only_ids(): void
    {
        Queue::fake();
        $log = Log::spy();
        $this->directTable($this->makeDirector(['user_id' => $this->gone->id]), $this->makeTable());
        $this->leave('deactivate');
        Queue::assertPushed(CallQueuedListener::class, static fn (CallQueuedListener $job): bool => $job->class === NotifyStaffOfGoneDirector::class
            && $job->afterCommit === true
            && $job->tries === 3
            && json_encode($job->backoff) === '[30,120]');

        $recipients = $this->createStub(NotificationRecipientResolverInterface::class);
        $recipients->method('getTableModeratorRecipients')->willThrowException(new RuntimeException('Fallo con ana@example.test dentro'));
        $this->app->instance(NotificationRecipientResolverInterface::class, $recipients);

        try {
            $this->app->make(NotifyStaffOfGoneDirector::class)->handle(new UserDeactivated($this->gone->id));
            $this->fail('It should have asked for another try');
        } catch (GoneDirectorNotToldException $exception) {
            $this->assertNull($exception->getPrevious());
            $this->assertStringNotContainsString('ana@', $exception->getMessage());
        }

        $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['user_id' => $this->gone->id, 'exception' => RuntimeException::class]);
    }

    private function leave(string $way): void
    {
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
}
