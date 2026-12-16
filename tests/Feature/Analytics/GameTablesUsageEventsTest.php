<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Analytics;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\FrontendCreateCampaignDTO;
use Modules\GameTables\Application\DTOs\FrontendCreateGameTableDTO;
use Modules\GameTables\Application\DTOs\RegisterParticipantDTO;
use Modules\GameTables\Application\Services\CampaignRosterServiceInterface;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Domain\Enums\CampaignFrequency;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Domain\Events\GuestConfirmationRequested;
use Modules\GameTables\Domain\Events\GuestRegistered;
use Modules\GameTables\Domain\Events\ParticipantCancelled;
use Modules\GameTables\Domain\Events\ParticipantConfirmed;
use Modules\GameTables\Domain\Events\ParticipantRegistered;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\GameTablesServiceProvider;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Tests\Support\Analytics\FakeUsagePublisher;
use Tests\Support\Analytics\InteractsWithUsageEvents;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The module's usage events (core#943): declared, recorded where the web acts and nowhere else,
 * with closed values, buckets and booleans only.
 */
final class GameTablesUsageEventsTest extends ModuleTestCase
{
    use InteractsWithUsageEvents;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameSystemModel $system;

    private UserModel $author;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([
            ParticipantRegistered::class,
            ParticipantConfirmed::class,
            ParticipantCancelled::class,
            GuestRegistered::class,
            GuestConfirmationRequested::class,
        ]);
        config()->set('modules.settings.game-tables', [
            'frontend_creation' => [
                'enabled' => true,
                'access_level' => 'registered',
                'allowed_content' => 'both',
                'publication' => ['mode' => 'approval'],
            ],
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00:00'));

        $this->author = UserModel::factory()->create();
        $this->system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema de ejemplo', 'slug' => 'sistema-de-ejemplo', 'is_active' => true]);
    }

    public function test_every_declaration_is_valid(): void
    {
        $this->assertUsageEventsAreValid(new GameTablesServiceProvider($this->app));
    }

    public function test_a_table_created_from_the_web_records_its_format_and_type_only(): void
    {
        $usage = $this->fakeUsageEvents();

        $this->frontend()->createGameTable($this->tableDto(TableType::Adventure, TableFormat::Hybrid));

        $usage->assertRecorded('game-tables.table.created', [
            'format' => 'hybrid',
            'type' => 'adventure',
            'published' => false,
            'in_event' => false,
        ]);
        $usage->assertNotRecorded('game-tables.campaign_session.created');
        $usage->assertNothingUndeclared();
    }

    public function test_a_table_published_at_once_says_so(): void
    {
        config()->set('modules.settings.game-tables.frontend_creation.publication.mode', 'auto');
        $usage = $this->fakeUsageEvents();

        $this->frontend()->createGameTable($this->tableDto(TableType::OneShot, TableFormat::Online));

        $usage->assertRecorded('game-tables.table.created', [
            'format' => 'online',
            'type' => 'one_shot',
            'published' => true,
            'in_event' => false,
        ]);
    }

    public function test_a_campaign_session_is_its_own_event(): void
    {
        $campaign = $this->campaign(['created_by' => $this->author->id]);
        $usage = $this->fakeUsageEvents();

        $this->frontend()->createGameTable($this->tableDto(TableType::CampaignSession, TableFormat::InPerson, $campaign->id));

        $usage->assertRecorded('game-tables.campaign_session.created', ['format' => 'in_person', 'published' => false]);
        $usage->assertNotRecorded('game-tables.table.created');
    }

    public function test_a_campaign_created_from_the_web_records_its_frequency_and_format(): void
    {
        $usage = $this->fakeUsageEvents();

        $this->frontend()->createCampaign(new FrontendCreateCampaignDTO(
            createdBy: $this->author->id,
            gameSystemId: $this->system->id,
            title: 'La campaña secreta',
            synopsis: 'Texto que nunca sale',
            frequency: CampaignFrequency::Biweekly,
            scheduleNotes: null,
            minPlayers: 2,
            maxPlayers: 5,
            tableFormat: TableFormat::Online,
        ));

        $usage->assertRecorded('game-tables.campaign.created', [
            'frequency' => 'biweekly',
            'format' => 'online',
            'published' => false,
        ]);
        $usage->assertNothingUndeclared();
    }

    public function test_a_draft_sent_to_review_is_a_proposal_waiting_or_published(): void
    {
        $table = $this->draftTable();
        $campaign = $this->campaign(['created_by' => $this->author->id, 'frontend_creation_status' => 'draft']);
        $usage = $this->fakeUsageEvents();

        $this->frontend()->submitForReview($table->id, $this->author->id);
        $this->frontend()->submitCampaignForReview($campaign->id, $this->author->id);

        $usage->assertRecorded('game-tables.proposal.submitted', ['target' => 'table', 'published' => false]);
        $usage->assertRecorded('game-tables.proposal.submitted', ['target' => 'campaign', 'published' => false]);
        $usage->assertNothingUndeclared();
    }

    public function test_a_proposal_published_at_once_is_recorded_too(): void
    {
        config()->set('modules.settings.game-tables.frontend_creation.publication.mode', 'auto');
        $table = $this->draftTable();
        $campaign = $this->campaign(['created_by' => $this->author->id, 'frontend_creation_status' => 'draft']);
        $usage = $this->fakeUsageEvents();

        $this->frontend()->submitForReview($table->id, $this->author->id);
        $this->frontend()->submitCampaignForReview($campaign->id, $this->author->id);

        $usage->assertRecorded('game-tables.proposal.submitted', ['target' => 'table', 'published' => true]);
        $usage->assertRecorded('game-tables.proposal.submitted', ['target' => 'campaign', 'published' => true]);
    }

    public function test_joining_and_leaving_a_table_record_the_seats_in_buckets(): void
    {
        $table = $this->publishedTable();
        $player = UserModel::factory()->create();
        $usage = $this->fakeUsageEvents();

        $this->registrations()->register(new RegisterParticipantDTO(gameTableId: $table->id, userId: $player->id, role: ParticipantRole::Player));

        $usage->assertRecorded('game-tables.table.joined', [
            'seats_bucket' => '2-5',
            'role' => 'player',
            'status' => 'confirmed',
            'from_roster' => false,
            'account' => true,
        ]);

        $this->actingAs($player);
        $this->registrations()->cancelByUser($table->id, $player->id);

        $usage->assertRecorded('game-tables.table.left', ['seats_bucket' => '2-5', 'from_roster' => false, 'account' => true]);
        $usage->assertNothingUndeclared();
    }

    public function test_a_guest_registering_through_the_web_is_recorded_once(): void
    {
        $table = $this->publishedTable();
        $usage = $this->fakeUsageEvents();
        $dto = new RegisterParticipantDTO(gameTableId: $table->id, userId: null, role: ParticipantRole::Player, firstName: 'Invitada', email: 'invitada@example.test');

        $this->registrations()->registerGuest($dto);
        // The same form sent again while the email waits is the same registration
        $this->registrations()->registerGuest($dto);

        $usage->assertRecorded('game-tables.table.joined', null, 1);
        $usage->assertRecorded('game-tables.table.joined', [
            'seats_bucket' => '2-5',
            'role' => 'player',
            'status' => 'confirmed',
            'from_roster' => false,
            'account' => false,
        ]);
    }

    public function test_a_guest_cancelling_with_their_link_leaves_without_an_account(): void
    {
        $table = $this->publishedTable();
        $row = ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $table->id,
            'user_id' => null,
            'first_name' => 'Invitada',
            'email' => 'invitada@example.test',
            'role' => 'player',
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'cancellation_token' => Str::random(64),
        ]);
        $usage = $this->fakeUsageEvents();

        $this->registrations()->cancelByToken((string) $row->cancellation_token);

        $usage->assertRecorded('game-tables.table.left', ['seats_bucket' => '2-5', 'from_roster' => false, 'account' => false]);
    }

    public function test_the_organisation_registering_or_cancelling_someone_records_nothing(): void
    {
        $table = $this->publishedTable();
        $player = UserModel::factory()->create();
        $usage = $this->fakeUsageEvents();

        $registered = $this->registrations()->registerByAdmin(new RegisterParticipantDTO(gameTableId: $table->id, userId: $player->id, role: ParticipantRole::Player));
        $this->registrations()->registerGuestByAdmin(new RegisterParticipantDTO(gameTableId: $table->id, userId: null, role: ParticipantRole::Player, firstName: 'Invitada', email: 'otra@example.test'));
        $this->registrations()->cancelByAdmin($registered->id);

        $usage->assertNothingRecorded();
        $usage->assertNothingUndeclared();
    }

    public function test_the_roster_events_never_carry_a_message_a_reason_or_a_person(): void
    {
        $campaign = $this->campaign(['created_by' => $this->author->id, 'status' => 'recruiting', 'frontend_creation_status' => 'approved', 'accepts_new_players' => true, 'max_players' => 5, 'roster_access' => 'anyone']);
        $john = UserModel::factory()->create();
        $jane = UserModel::factory()->create();
        $joan = UserModel::factory()->create();
        $usage = $this->fakeUsageEvents();
        $roster = $this->app->make(CampaignRosterServiceInterface::class);

        $roster->requestToJoin($campaign->id, $john->id, 'Un mensaje privado');
        $roster->requestToJoin($campaign->id, $jane->id, null);
        $roster->requestToJoin($campaign->id, $joan->id, null);

        $usage->assertRecorded('game-tables.campaign.request_sent', ['with_message' => true]);
        $usage->assertRecorded('game-tables.campaign.request_sent', ['with_message' => false], 2);

        $pending = fn (UserModel $user): string => (string) $this->app->make(CampaignJoinRequestRepositoryInterface::class)
            ->findPending(new CampaignId($campaign->id), $user->id)?->id->value;

        $roster->acceptRequest($pending($john), $this->author->id);
        $roster->rejectRequest($pending($jane), $this->author->id, 'Un motivo privado');
        $roster->withdrawRequest($campaign->id, $joan->id);
        $roster->leave($campaign->id, $john->id);

        $usage->assertRecorded('game-tables.campaign.request_answered', ['answer' => 'accepted']);
        $usage->assertRecorded('game-tables.campaign.request_answered', ['answer' => 'rejected']);
        $usage->assertRecorded('game-tables.campaign.request_withdrawn', []);
        $usage->assertRecorded('game-tables.campaign.left', []);
        $usage->assertNothingUndeclared();
        $this->assertNoTextLeaves($usage);
    }

    public function test_a_director_adding_a_player_directly_records_nothing(): void
    {
        $campaign = $this->campaign(['created_by' => $this->author->id, 'status' => 'recruiting', 'frontend_creation_status' => 'approved', 'accepts_new_players' => true, 'max_players' => 5, 'roster_access' => 'anyone']);
        $usage = $this->fakeUsageEvents();

        $this->app->make(CampaignRosterServiceInterface::class)->addUser($campaign->id, UserModel::factory()->create()->id, $this->author->id);

        $usage->assertNothingRecorded();
    }

    private function assertNoTextLeaves(FakeUsagePublisher $usage): void
    {
        $json = (string) json_encode($usage->recorded());

        $this->assertStringNotContainsString('privado', $json);
        $this->assertStringNotContainsString('Invitada', $json);
        $this->assertStringNotContainsString('@', $json);
    }

    private function frontend(): FrontendCreationServiceInterface
    {
        return $this->app->make(FrontendCreationServiceInterface::class);
    }

    private function registrations(): RegistrationServiceInterface
    {
        return $this->app->make(RegistrationServiceInterface::class);
    }

    private function tableDto(TableType $type, TableFormat $format, ?string $campaignId = null): FrontendCreateGameTableDTO
    {
        return new FrontendCreateGameTableDTO(
            createdBy: $this->author->id,
            gameSystemId: $this->system->id,
            title: 'Una mesa que no sale',
            startsAt: new DateTimeImmutable('+1 week'),
            durationMinutes: 240,
            tableType: $type,
            tableFormat: $format,
            minPlayers: 2,
            maxPlayers: 5,
            campaignId: $campaignId,
            location: $format === TableFormat::Online ? null : 'Local de la asociación',
            experienceLevel: ExperienceLevel::cases()[0],
            characterCreation: CharacterCreation::cases()[0],
        );
    }

    private function draftTable(): GameTableModel
    {
        return $this->table(['status' => 'draft', 'is_published' => false, 'created_by' => $this->author->id, 'frontend_creation_status' => 'draft']);
    }

    private function publishedTable(): GameTableModel
    {
        return $this->table(['status' => 'scheduled', 'is_published' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function table(array $attributes): GameTableModel
    {
        return GameTableModel::create(array_merge([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => UserModel::factory()->create()->id,
            'title' => 'Mesa de ejemplo',
            'slug' => 'mesa-'.Str::lower(Str::random(8)),
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'location' => 'Local de la asociación',
            'min_players' => 1,
            'max_players' => 5,
            'max_spectators' => 0,
            'language' => 'es',
            'experience_level' => 'none',
            'character_creation' => 'pre_generated',
            'registration_type' => 'everyone',
            'auto_confirm' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function campaign(array $attributes): CampaignModel
    {
        return CampaignModel::create(array_merge([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->author->id,
            'title' => 'Campaña de ejemplo',
            'slug' => 'campana-'.Str::lower(Str::random(8)),
            'status' => 'recruiting',
            'is_published' => false,
            'frontend_creation_status' => 'approved',
        ], $attributes));
    }
}
