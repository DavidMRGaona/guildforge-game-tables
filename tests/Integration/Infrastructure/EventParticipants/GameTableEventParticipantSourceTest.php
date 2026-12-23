<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Infrastructure\EventParticipants;

use App\Application\EventParticipants\DTOs\EventGuestDTO;
use App\Application\EventParticipants\Enums\EventParticipantsOutcome;
use App\Application\EventParticipants\Services\EventParticipantsInterface;
use App\Application\EventParticipants\Services\EventParticipantSourceRegistryInterface;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Infrastructure\EventParticipants\GameTableEventParticipantSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\PersonalData\NamedParticipants;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\SiteNotifications\AssertsNamedPeople;

/**
 * Who took part in an event through its tables (core#1004): the players who confirmed, with an
 * account or as guests whose email is confirmed, and whoever directs each table.
 */
final class GameTableEventParticipantSourceTest extends ModuleTestCase
{
    use AssertsNamedPeople;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameTableEventParticipantSource $source;

    private GameSystemModel $system;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = $this->app->make(GameTableEventParticipantSource::class);
        $this->system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema de ejemplo', 'slug' => Str::random(10), 'is_active' => true]);
        $this->event = EventModel::factory()->create();
    }

    public function test_the_module_registers_the_source(): void
    {
        $this->assertSame(
            'game-tables',
            $this->app->make(EventParticipantSourceRegistryInterface::class)->all()[GameTableEventParticipantSource::class] ?? null,
        );
    }

    public function test_confirmed_players_of_the_event_tables_take_part(): void
    {
        [$ana, $luis, $pending, $spectator, $elsewhere] = UserModel::factory()->count(5)->create()->all();
        $morning = $this->table();
        $evening = $this->table();
        $this->participant($morning, $ana, 'player', 'confirmed');
        $this->participant($evening, $luis, 'player', 'confirmed');
        $this->participant($evening, $ana, 'player', 'confirmed');
        $this->participant($morning, $pending, 'player', 'pending');
        $this->participant($morning, $spectator, 'spectator', 'confirmed');
        $this->participant($this->table(['event_id' => null]), $elsewhere, 'player', 'confirmed');
        $this->participant($this->table(['event_id' => EventModel::factory()->create()->id]), $elsewhere, 'player', 'confirmed');

        $participants = $this->source->participantsOf($this->event->id);

        $this->assertEqualsCanonicalizing([$ana->id, $luis->id], $participants->userIds);
        $this->assertSame([], $participants->guests);
    }

    public function test_guests_take_part_only_with_a_confirmed_email(): void
    {
        $table = $this->table();
        $confirmed = $this->guest($table, 'Jane@Example.test', confirmed: true);
        $this->guest($table, 'unconfirmed@example.test', confirmed: false);

        $guests = $this->source->participantsOf($this->event->id)->guests;

        $this->assertSame(
            [[$confirmed->id, 'Jane Doe', 'Jane@Example.test']],
            array_map(static fn (EventGuestDTO $guest): array => [$guest->reference, $guest->displayName, $guest->email], $guests),
        );
    }

    public function test_only_confirmed_seats_take_part(): void
    {
        $table = $this->table();
        foreach (['pending', 'waiting_list', 'cancelled', 'rejected', 'no_show', 'expired'] as $status) {
            $this->participant($table, UserModel::factory()->create(), 'player', $status);
        }

        $this->assertSame([], $this->source->participantsOf($this->event->id)->userIds);
    }

    public function test_a_player_with_an_account_counts_as_the_account_even_with_an_email(): void
    {
        $ana = UserModel::factory()->create();
        $player = $this->guest($this->table(), 'ana@example.test', confirmed: true);
        $player->update(['user_id' => $ana->id]);

        $participants = $this->source->participantsOf($this->event->id);

        $this->assertSame([$ana->id], $participants->userIds);
        $this->assertSame([], $participants->guests);
    }

    public function test_a_guest_on_two_tables_or_with_an_invalid_email_never_breaks_the_read(): void
    {
        $morning = $this->guest($this->table(), 'jane@example.test', confirmed: true);
        $evening = $this->guest($this->table(), 'jane@example.test', confirmed: true);
        $this->guest($this->table(), 'not-an-address', confirmed: true);

        $guests = $this->source->participantsOf($this->event->id)->guests;

        // Two references for the same person: the core reader keeps one by email
        $this->assertEqualsCanonicalizing(
            [$morning->id, $evening->id],
            array_map(static fn (EventGuestDTO $guest): string => $guest->reference, $guests),
        );
    }

    /**
     * Whoever has a seat and cannot be written to counts from the start (core#1173), so the figure of
     * the event does not change once its guests' retention period is over.
     */
    public function test_guests_count_the_same_before_and_after_their_data_is_erased(): void
    {
        $table = $this->table();
        $this->guest($table, 'jane@example.test', confirmed: true);
        $this->guest($table, 'unconfirmed@example.test', confirmed: false);
        $this->guest($table, 'not-an-address', confirmed: true);
        $this->guest($table, 'cancelled@example.test', confirmed: true)->update(['status' => 'cancelled']);
        $ana = UserModel::factory()->create();
        $this->participant($table, $ana, 'player', 'confirmed');
        $before = $this->source->participantsOf($this->event->id);

        $this->app->make(PersonalDataEraser::class)->eraseGuests(ParticipantModel::query()->whereNull('user_id'));
        $after = $this->source->participantsOf($this->event->id);

        $this->assertSame([1, 1], [count($before->guests), $before->unidentified]);
        $this->assertSame([0, 2], [count($after->guests), $after->unidentified]);
        $this->assertSame([$ana->id], $after->userIds);
    }

    /** Their notices go with their data and their place does not: still somebody nobody can name */
    public function test_a_guest_erased_by_request_leaves_the_notices_and_stays_in_the_total(): void
    {
        $table = $this->table();
        $guest = $this->guest($table, 'jane@example.test', confirmed: true);
        $this->guest($table, 'john@example.test', confirmed: true);
        $named = NamedParticipants::reference($guest->id);
        $this->keepNoticesNaming($named);
        $attendance = fn (): array => [
            ($read = $this->app->make(EventParticipantsInterface::class)->participantsOf($this->event->id))->outcome,
            count($read->guests),
            $read->unidentified,
            $read->totalCount(),
        ];
        $this->assertSame([EventParticipantsOutcome::Read, 2, 0, 2], $attendance());

        $erased = $this->app->make(PersonalDataReaderInterface::class)->eraseFor(PersonalDataSubject::forEmail('jane@example.test'));

        $this->assertSame([], $erased->failedSources);
        $this->assertNoNoticeNames($named);
        $this->assertSame([EventParticipantsOutcome::Read, 1, 1, 2], $attendance());
    }

    /** An account whose registrations were erased still goes by its id: the core reader counts it */
    public function test_an_erased_registration_of_an_account_is_not_a_guest(): void
    {
        $ana = UserModel::factory()->create();
        $table = $this->table();
        $this->participant($table, $ana, 'player', 'confirmed');
        ParticipantModel::query()->where('user_id', $ana->id)->update(['email_confirmed_at' => now(), 'anonymized_at' => now()]);

        $participants = $this->source->participantsOf($this->event->id);

        $this->assertSame([[$ana->id], 0], [$participants->userIds, $participants->unidentified]);
    }

    public function test_whoever_directs_a_table_takes_part(): void
    {
        [$director, $campaignDirector, $excluded] = UserModel::factory()->count(3)->create()->all();
        $this->direct($this->table(), $director);
        $campaign = $this->campaign();
        $session = $this->table(['campaign_id' => $campaign->id]);
        $this->directCampaign($campaign, $campaignDirector);
        $session->gameMasters()->attach($this->directCampaign($campaign, $excluded)->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 1]);
        $this->directWithoutAccount($this->table());

        $participants = $this->source->participantsOf($this->event->id);

        $this->assertEqualsCanonicalizing([$director->id, $campaignDirector->id], $participants->userIds);
        $this->assertSame([], $participants->guests);
    }

    public function test_a_director_who_also_plays_counts_once(): void
    {
        $ana = UserModel::factory()->create();
        $table = $this->table();
        $this->direct($table, $ana);
        $this->participant($this->table(), $ana, 'player', 'confirmed');

        $this->assertSame([$ana->id], $this->source->participantsOf($this->event->id)->userIds);
    }

    public function test_cancelled_and_draft_tables_are_left_out(): void
    {
        [$cancelled, $draft] = UserModel::factory()->count(2)->create()->all();
        $this->participant($this->table(['status' => 'cancelled']), $cancelled, 'player', 'confirmed');
        $this->direct($this->table(['status' => 'draft']), $draft);

        $this->assertSame(0, count($this->source->participantsOf($this->event->id)->userIds));
    }

    public function test_an_event_without_tables_has_nobody(): void
    {
        $participants = $this->source->participantsOf((string) Str::uuid7());

        $this->assertSame([], $participants->userIds);
        $this->assertSame([], $participants->guests);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function table(array $attributes = []): GameTableModel
    {
        return GameTableModel::create(array_merge([
            'id' => (string) Str::uuid(),
            'event_id' => $this->event->id,
            'game_system_id' => $this->system->id,
            'created_by' => UserModel::factory()->create()->id,
            'title' => 'Mesa de ejemplo',
            'slug' => 'mesa-'.Str::lower(Str::random(8)),
            'starts_at' => now()->subDay(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'status' => 'completed',
            'min_players' => 1,
            'max_players' => 5,
            'max_spectators' => 2,
            'language' => 'es',
            'registration_type' => 'everyone',
            'is_published' => true,
        ], $attributes));
    }

    private function campaign(): CampaignModel
    {
        return CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => UserModel::factory()->create()->id,
            'title' => 'Campaña de ejemplo',
            'slug' => Str::random(10),
            'status' => 'recruiting',
        ]);
    }

    private function gameMaster(?UserModel $user): GameMasterModel
    {
        return GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user?->id,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => $user instanceof UserModel ? null : 'john@example.test',
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);
    }

    private function direct(GameTableModel $table, UserModel $user): void
    {
        $table->gameMasters()->attach($this->gameMaster($user)->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);
    }

    private function directWithoutAccount(GameTableModel $table): void
    {
        $table->gameMasters()->attach($this->gameMaster(null)->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);
    }

    private function directCampaign(CampaignModel $campaign, UserModel $user): GameMasterModel
    {
        $gm = $this->gameMaster($user);
        $campaign->gameMasters()->attach($gm->id, ['sort_order' => 1]);

        return $gm;
    }

    private function participant(GameTableModel $table, UserModel $user, string $role, string $status): void
    {
        ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $table->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => $status,
            'confirmed_at' => $status === 'confirmed' ? now() : null,
        ]);
    }

    private function guest(GameTableModel $table, string $email, bool $confirmed): ParticipantModel
    {
        return ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $table->id,
            'user_id' => null,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => $email,
            'role' => 'player',
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'email_confirmed_at' => $confirmed ? now() : null,
        ]);
    }
}
