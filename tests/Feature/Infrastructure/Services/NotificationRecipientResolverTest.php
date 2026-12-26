<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\MailRecipientDTO;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Services\NotificationRecipientResolver;
use Tests\TestCase;

final class NotificationRecipientResolverTest extends TestCase
{
    use RefreshDatabase;

    private NotificationRecipientResolver $resolver;

    private UserModel $tableCreator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new NotificationRecipientResolver;
        $this->tableCreator = UserModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Table Creator',
            'email' => 'creator@example.com',
            'password' => 'password',
        ]);
    }

    public function test_get_game_master_emails_returns_gm_emails_with_notify_enabled(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $gm1 = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'first_name' => 'GM',
            'last_name' => 'One',
            'email' => 'gm1@example.com',
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);

        $gm2 = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'first_name' => 'GM',
            'last_name' => 'Two',
            'email' => 'gm2@example.com',
            'role' => GameMasterRole::CoGm,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);

        $gameTable->gameMasters()->attach($gm1->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);
        $gameTable->gameMasters()->attach($gm2->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 2]);

        $result = $this->emails($this->resolver->getGameMasterRecipients($gameTable->id));

        $this->assertCount(2, $result);
        $this->assertContains('gm1@example.com', $result);
        $this->assertContains('gm2@example.com', $result);
    }

    public function test_get_game_master_emails_excludes_gms_without_notify(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $gmEnabled = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'first_name' => 'GM',
            'last_name' => 'Enabled',
            'email' => 'enabled@example.com',
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);

        $gmDisabled = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'first_name' => 'GM',
            'last_name' => 'Disabled',
            'email' => 'disabled@example.com',
            'role' => GameMasterRole::CoGm,
            'notify_by_email' => false,
            'is_name_public' => true,
        ]);

        $gameTable->gameMasters()->attach($gmEnabled->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);
        $gameTable->gameMasters()->attach($gmDisabled->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 2]);

        $result = $this->emails($this->resolver->getGameMasterRecipients($gameTable->id));

        $this->assertCount(1, $result);
        $this->assertContains('enabled@example.com', $result);
        $this->assertNotContains('disabled@example.com', $result);
    }

    public function test_get_game_master_emails_uses_user_email_when_gm_email_is_null(): void
    {
        $user = UserModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'User GM',
            'email' => 'user@example.com',
            'password' => 'password',
        ]);

        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $user->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $gameMaster = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'email' => null,
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);

        $gameTable->gameMasters()->attach($gameMaster->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);

        $recipients = $this->resolver->getGameMasterRecipients($gameTable->id);

        // The account, so the core applies its mail choices
        $this->assertEquals([MailRecipientDTO::account((string) $user->id, 'user@example.com', 'User GM')], $recipients);
    }

    public function test_get_table_notification_email_returns_email(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
            'notification_email' => 'table@example.com',
        ]);

        $result = $this->resolver->getTableNotificationEmail($gameTable->id);

        $this->assertEquals('table@example.com', $result);
    }

    public function test_get_table_notification_email_returns_null_when_not_set(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
            'notification_email' => null,
        ]);

        $result = $this->resolver->getTableNotificationEmail($gameTable->id);

        $this->assertNull($result);
    }

    public function test_get_participant_email_returns_guest_email(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $participant = ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $gameTable->id,
            'user_id' => null,
            'first_name' => 'Guest',
            'last_name' => 'Player',
            'email' => 'guest@example.com',
            'role' => ParticipantRole::Player,
            'status' => ParticipantStatus::Confirmed,
        ]);

        $recipient = $this->resolver->getParticipantRecipient($participant->id);

        $this->assertEquals(MailRecipientDTO::address('guest@example.com', 'Guest Player'), $recipient);
        $this->assertFalse($recipient?->isAccount());
    }

    public function test_get_participant_email_returns_user_email(): void
    {
        $user = UserModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'User Player',
            'email' => 'user@example.com',
            'password' => 'password',
        ]);

        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $user->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $participant = ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $gameTable->id,
            'user_id' => $user->id,
            'email' => null,
            'role' => ParticipantRole::Player,
            'status' => ParticipantStatus::Confirmed,
        ]);

        $recipient = $this->resolver->getParticipantRecipient($participant->id);

        $this->assertEquals(MailRecipientDTO::account((string) $user->id, 'user@example.com', 'User Player'), $recipient);
    }

    public function test_get_participant_display_name_returns_guest_name(): void
    {
        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $participant = ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $gameTable->id,
            'user_id' => null,
            'first_name' => 'Guest',
            'last_name' => 'Player',
            'email' => 'guest@example.com',
            'role' => ParticipantRole::Player,
            'status' => ParticipantStatus::Confirmed,
        ]);

        $result = $this->resolver->getParticipantDisplayName($participant->id);

        $this->assertEquals('Guest Player', $result);
    }

    public function test_get_participant_display_name_returns_the_public_name(): void
    {
        $user = UserModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'User Player',
            'display_name' => 'Public Player',
            'email' => 'user@example.com',
            'password' => 'password',
        ]);

        $gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dungeons & Dragons',
            'slug' => 'dnd',
            'game_master_title' => 'Dungeon Master',
            'is_active' => true,
        ]);

        $gameTable = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $gameSystem->id,
            'created_by' => $user->id,
            'title' => 'Test Table',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::OneShot,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $participant = ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $gameTable->id,
            'user_id' => $user->id,
            'email' => null,
            'role' => ParticipantRole::Player,
            'status' => ParticipantStatus::Confirmed,
        ]);

        $result = $this->resolver->getParticipantDisplayName($participant->id);

        $this->assertEquals('Public Player', $result);
    }

    public function test_a_campaign_session_reaches_the_inherited_gms_except_excluded(): void
    {
        $system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema', 'slug' => 'sistema', 'is_active' => true]);
        $campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $system->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Campaña',
            'slug' => 'campana',
            'status' => 'recruiting',
        ]);
        $table = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $system->id,
            'campaign_id' => $campaign->id,
            'created_by' => $this->tableCreator->id,
            'title' => 'Sesión',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => TableType::CampaignSession,
            'table_format' => TableFormat::InPerson,
            'status' => TableStatus::Draft,
            'min_players' => 2,
            'max_players' => 6,
            'language' => 'es',
            'auto_confirm' => true,
        ]);

        $makeGm = fn (string $first, string $email): GameMasterModel => GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'first_name' => $first,
            'last_name' => 'Doe',
            'email' => $email,
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);
        $jane = $makeGm('Jane', 'jane@example.com');
        $richard = $makeGm('Richard', 'richard@example.com');
        $mary = $makeGm('Mary', 'mary@example.com');

        $campaign->gameMasters()->attach($jane->id, ['sort_order' => 1]);
        $campaign->gameMasters()->attach($richard->id, ['sort_order' => 2]);
        $table->gameMasters()->attach($richard->id, ['source' => 'campaign', 'excluded' => true, 'sort_order' => 1]);
        $table->gameMasters()->attach($mary->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 2]);

        $result = $this->emails($this->resolver->getGameMasterRecipients($table->id));

        $this->assertEqualsCanonicalizing(['jane@example.com', 'mary@example.com'], $result);
    }

    /**
     * @param  list<MailRecipientDTO>  $recipients
     * @return list<string>
     */
    private function emails(array $recipients): array
    {
        return array_map(fn (MailRecipientDTO $recipient): string => $recipient->email, $recipients);
    }
}
