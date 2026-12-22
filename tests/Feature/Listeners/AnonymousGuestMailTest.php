<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Listeners;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Modules\GameTables\Application\Services\GameTableServiceInterface;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Console\Commands\SendTableRemindersCommand;
use Modules\GameTables\Infrastructure\EventParticipants\GameTableEventParticipantSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Infrastructure\Services\GuestRegistrationExpirer;
use Modules\GameTables\Infrastructure\Surveys\GameTableSurveySubjectSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A guest whose data was erased before the table keeps the seat and gets no mail from anything that
 * still happens to it. Every case is checked with a guest that keeps the address too, who does get it.
 */
final class AnonymousGuestMailTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    /** @var list<mixed> */
    private array $guestRecipients = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00:00'));
        config()->set('modules.settings.game-tables', ['notifications' => [
            'notify_on_registration' => true,
            'notify_on_cancellation' => true,
            'notify_waiting_list_promotion' => true,
            'send_reminder' => true,
            'reminder_hours_before' => 24,
        ]]);
        $this->app->make(Kernel::class)->registerCommand($this->app->make(SendTableRemindersCommand::class));

        // Real sending (to the array mailer), so a mail with no address would fail here and not in production
        Event::listen(NotificationSending::class, function (NotificationSending $event): void {
            if ($event->notifiable instanceof AnonymousNotifiable) {
                $this->guestRecipients[] = $event->notifiable->routeNotificationFor('mail');
            }
        });
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function whatStillHappens(): array
    {
        $unconfirmed = ['email_confirmed_at' => null, 'confirmation_mode' => 'hold', 'confirmation_sent_at' => '2026-11-02 07:00:00', 'confirmation_expires_at' => '2026-11-02 09:00:00'];

        return [
            'the reminder' => ['remind', []],
            'the table is cancelled' => ['cancelTable', []],
            'staff cancel the registration' => ['cancelRegistration', []],
            'staff confirm it' => ['confirm', ['status' => 'pending', 'confirmed_at' => null]],
            'staff reject it' => ['reject', ['status' => 'pending', 'confirmed_at' => null]],
            'staff promote it' => ['promote', ['status' => 'waiting_list', 'waiting_list_position' => 1, 'confirmed_at' => null]],
            'staff vouch for the address' => ['confirmEmail', [...$unconfirmed, 'confirmation_expires_at' => '2026-11-02 12:00:00']],
            'the hold lapses' => ['expire', $unconfirmed],
        ];
    }

    /**
     * @param  array<string, mixed>  $registration
     */
    #[DataProvider('whatStillHappens')]
    public function test_nothing_is_sent_to_an_erased_guest(string $happening, array $registration): void
    {
        $this->{$happening}($this->guest($registration, 'luis@example.test'));
        $this->assertContains('luis@example.test', $this->addresses(), 'A guest with an address gets the mail.');

        $this->guestRecipients = [];
        $erased = $this->guest($registration, 'ana@example.test');
        $this->app->make(ParticipantsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));

        $this->{$happening}($erased->refresh());

        $this->assertSame([], $this->guestRecipients);
        $this->assertSame('Invitado/a', $erased->refresh()->first_name);
        $this->assertNull($erased->email);
    }

    public function test_surveys_and_event_notices_no_longer_reach_an_erased_guest(): void
    {
        $guest = $this->guest([], 'ana@example.test');
        $this->assertCount(1, $this->app->make(GameTableSurveySubjectSource::class)->audience($guest->game_table_id)->guests);

        $this->app->make(ParticipantsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));

        $this->assertSame([], $this->app->make(GameTableSurveySubjectSource::class)->audience($guest->game_table_id)->guests);
        $event = EventModel::factory()->create();
        GameTableModel::query()->whereKey($guest->game_table_id)->update(['event_id' => $event->id]);
        $this->assertSame([], $this->app->make(GameTableEventParticipantSource::class)->participantsOf((string) $event->id)->guests);
    }

    private function remind(ParticipantModel $guest): void
    {
        $this->app->make(Kernel::class)->call('game-tables:send-reminders');
    }

    private function cancelTable(ParticipantModel $guest): void
    {
        $this->app->make(GameTableServiceInterface::class)->cancel($guest->game_table_id);
    }

    private function cancelRegistration(ParticipantModel $guest): void
    {
        $this->registrations()->cancelByAdmin($guest->id);
    }

    private function confirm(ParticipantModel $guest): void
    {
        $this->registrations()->confirm($guest->id);
    }

    private function reject(ParticipantModel $guest): void
    {
        $this->registrations()->reject($guest->id, 'Mesa completa');
    }

    private function promote(ParticipantModel $guest): void
    {
        $this->registrations()->promoteParticipant($guest->id);
    }

    private function confirmEmail(ParticipantModel $guest): void
    {
        $this->registrations()->confirmGuestEmailByAdmin($guest->id);
    }

    private function expire(ParticipantModel $guest): void
    {
        $this->app->make(GuestRegistrationExpirer::class)->run(now()->toDateTimeImmutable());
    }

    private function registrations(): RegistrationServiceInterface
    {
        return $this->app->make(RegistrationServiceInterface::class);
    }

    /**
     * Each on a table of its own, starting within the reminder's hours.
     *
     * @param  array<string, mixed>  $registration
     */
    private function guest(array $registration, string $email): ParticipantModel
    {
        $table = $this->makeTable(['starts_at' => now()->addHours(10), 'created_by' => UserModel::factory()->create()->id]);

        return $this->makeParticipant($table, [
            'first_name' => 'Persona',
            'email' => $email,
            'cancellation_token' => hash('sha256', $email),
            'confirmation_token' => hash('sha256', 'confirm'.$email),
            ...$registration,
        ]);
    }

    /**
     * @return list<string>
     */
    private function addresses(): array
    {
        $addresses = [];

        foreach ($this->guestRecipients as $route) {
            $addresses = [...$addresses, ...(is_array($route) ? array_map(strval(...), array_keys($route)) : [(string) $route])];
        }

        return $addresses;
    }
}
