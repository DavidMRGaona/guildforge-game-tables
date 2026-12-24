<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CampaignsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\InvitationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Erasing again what was erased already changes nothing at all: no date moves, neither the day it was
 * erased nor the last change. What was written on it meanwhile goes, and the day stays.
 */
final class SecondErasureTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private const array PERSON = ['first_name' => 'Ana', 'last_name' => 'García', 'email' => 'ana@example.test', 'phone' => '600 000 000', 'notes' => 'Soy Ana'];

    private UserModel $person;

    private PersonalDataSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
        $this->person = UserModel::factory()->create(['email' => 'ana@example.test']);
        $this->subject = PersonalDataSubject::forAccount((string) $this->person->id, 'ana@example.test');
    }

    /**
     * @return array<string, array{class-string, list<string>}>
     */
    public static function sources(): array
    {
        return [
            'participants' => [ParticipantsPersonalDataSource::class, ['gametables_participants', 'gametables_participant_status_log']],
            'directors' => [DirectorsPersonalDataSource::class, ['gametables_game_masters', 'gametables_tables', 'gametables_campaigns']],
            'campaigns' => [CampaignsPersonalDataSource::class, ['gametables_campaign_join_requests', 'gametables_campaign_players']],
            'invitations' => [InvitationsPersonalDataSource::class, ['gametables_campaign_invitations', 'gametables_campaign_invitation_sends']],
            'creations' => [CreationsPersonalDataSource::class, ['gametables_tables', 'gametables_campaigns']],
        ];
    }

    /**
     * @param  class-string  $source
     * @param  list<string>  $tables
     */
    #[DataProvider('sources')]
    public function test_a_second_erasure_leaves_every_row_as_it_was(string $source, array $tables): void
    {
        $this->writeThePersonEverywhere();
        $before = $this->rows($tables);

        $this->erase($source);
        $erased = $this->rows($tables);
        $this->assertNotEquals($before, $erased);

        $this->travelTo(now()->addDay());
        $this->erase($source);

        $this->assertSame($erased, $this->rows($tables));
    }

    public function test_what_was_written_again_on_an_erased_row_goes_and_the_day_stays(): void
    {
        $this->writeThePersonEverywhere();
        $this->erase(ParticipantsPersonalDataSource::class);
        $this->erase(DirectorsPersonalDataSource::class);
        $days = [$this->erasedDays(ParticipantModel::class), $this->erasedDays(GameMasterModel::class)];
        // As a save that got past every guard would: on the account's rows and on those without one
        foreach ([ParticipantModel::query(), GameMasterModel::query()] as $rows) {
            $rows->toBase()->update(['email' => 'ana@example.test', 'phone' => '600 000 000']);
        }

        $this->travelTo(now()->addDay());
        $this->erase(ParticipantsPersonalDataSource::class);
        $this->erase(DirectorsPersonalDataSource::class);

        foreach ([ParticipantModel::class, GameMasterModel::class] as $i => $model) {
            $this->assertSame(0, $model::query()->where(fn ($row) => $row->whereNotNull('email')->orWhereNotNull('phone'))->count());
            $this->assertSame($days[$i], $this->erasedDays($model));
        }
    }

    /**
     * Ordered: PostgreSQL gives the rows in any order, another one after each update.
     *
     * @param  class-string<ParticipantModel|GameMasterModel>  $model
     * @return array<string, string>
     */
    private function erasedDays(string $model): array
    {
        return $model::query()->orderBy('id')->pluck('anonymized_at', 'id')->map->toIso8601String()->all();
    }

    private function writeThePersonEverywhere(): void
    {
        $id = (string) $this->person->id;
        $this->makeTable(['created_by' => $id, 'moderation_notes' => 'Hola, Ana', 'notification_email' => 'ana@example.test', 'online_url' => 'https://example.test/sala', 'participant_information' => 'Mi móvil']);
        $campaign = $this->makeCampaign(['created_by' => $id, 'moderation_notes' => 'Hola, Ana', 'online_url' => 'https://example.test/sala']);
        $directed = $this->makeTable(['participant_information' => 'Mi móvil']);

        foreach ([['user_id' => $id, 'notes' => 'Soy Ana', 'phone' => '600 000 000'], self::PERSON] as $registration) {
            $this->makeParticipant($directed, $registration);
        }
        ParticipantStatusLogModel::query()->update(['reason' => 'Habla con Ana']);

        foreach ([$this->makeDirector([...self::PERSON, 'user_id' => $id]), $this->makeDirector(self::PERSON)] as $director) {
            $this->directTable($director, $directed);
            $this->directCampaign($director, $campaign);
        }

        DB::table('gametables_campaign_players')->insert(['campaign_id' => $campaign->id, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        CampaignJoinRequestModel::query()->create(['id' => (string) Str::uuid(), 'campaign_id' => $campaign->id, 'user_id' => $id, 'status' => 'rejected', 'message' => 'Soy Ana', 'decision_reason' => 'Ana ya juega en otra']);

        foreach ([['ana@example.test', null, 'Quien invita'], ['otra@example.test', $id, 'Ana García']] as [$email, $inviter, $name]) {
            CampaignInvitationModel::query()->create([
                'id' => (string) Str::uuid(),
                'campaign_id' => $campaign->id,
                'email' => $email,
                'invited_by_user_id' => $inviter,
                'inviter_name' => $name,
                'token_hash' => hash('sha256', Str::random(64)),
                'expires_at' => now()->addDays(14),
                'send_count' => 1,
                'last_sent_at' => now(),
            ]);
        }
    }

    /**
     * @param  class-string  $source
     */
    private function erase(string $source): void
    {
        DB::transaction(fn () => $this->app->make($source)->eraseFor($this->subject));
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, list<array<string, mixed>>>
     */
    private function rows(array $tables): array
    {
        $rows = [];

        foreach ($tables as $table) {
            $stored = DB::table($table)->get()->map(static fn (object $row): array => (array) $row)->all();
            usort($stored, static fn (array $a, array $b): int => json_encode([$a['id'] ?? $a], JSON_THROW_ON_ERROR) <=> json_encode([$b['id'] ?? $b], JSON_THROW_ON_ERROR));
            $rows[$table] = $stored;
        }

        return $rows;
    }
}
