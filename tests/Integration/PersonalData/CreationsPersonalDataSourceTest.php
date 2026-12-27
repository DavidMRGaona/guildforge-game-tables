<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class CreationsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(CreationsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        if ($subject->isAccount()) {
            $this->makeTable(['created_by' => $subject->userId(), 'moderation_notes' => 'Hola, '.$person->firstName, 'notification_email' => $person->email]);
            $this->makeCampaign(['created_by' => $subject->userId(), 'moderation_notes' => 'Hola, '.$person->lastName]);
            // Deleted with its image: the contract checks that a preview releases nothing
            $this->makeTable(['created_by' => $subject->userId(), 'title' => 'La mesa de '.$person->firstName, 'image_public_id' => 'game-tables/tables/borrador.jpg', 'is_published' => false, 'frontend_creation_status' => 'draft']);
        }

        // Somebody else's table that sends its notices to this address
        $this->makeTable(['notification_email' => $person->email]);
    }

    protected function personalDataTables(): array
    {
        return ['gametables_tables', 'gametables_campaigns'];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    public function test_what_was_published_stays_with_its_text(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $table = $this->makeTable(['created_by' => $subject->userId(), 'title' => 'La torre', 'synopsis' => 'Una torre en ruinas', 'moderation_notes' => 'Revisa la hora']);

        $this->personalDataSource()->eraseFor($subject);

        $table->refresh();
        $this->assertSame('La torre', $table->title);
        $this->assertSame('Una torre en ruinas', $table->synopsis);
        $this->assertNull($table->moderation_notes);
    }

    public function test_only_what_the_person_proposed_from_the_site_unpublished_and_empty_is_deleted(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $own = ['created_by' => $subject->userId(), 'is_published' => false];
        $draft = $this->makeTable([...$own, 'frontend_creation_status' => 'draft']);
        $codirector = $this->makeDirector(['first_name' => 'Ana', 'role' => 'co_gm']);
        $this->directTable($codirector, $draft);
        $inReview = $this->makeCampaign([...$own, 'frontend_creation_status' => 'pending_review']);
        $withPeople = $this->makeTable([...$own, 'frontend_creation_status' => 'draft']);
        $this->makeParticipant($withPeople, ['first_name' => 'Ana']);
        $fromThePanel = $this->makeTable([...$own, 'moderation_notes' => 'Nota']);
        $approved = $this->makeTable(['created_by' => $subject->userId(), 'frontend_creation_status' => 'approved']);

        $this->personalDataSource()->eraseFor($subject);

        $this->assertModelMissing($draft);
        $this->assertModelMissing($codirector);
        $this->assertModelMissing($inReview);
        $this->assertModelExists($withPeople);
        $this->assertModelExists($approved);
        $this->assertNull($fromThePanel->refresh()->moderation_notes);
    }

    public function test_a_draft_somebody_else_with_an_account_directs_too_stays_without_the_review_notes(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $proposal = ['created_by' => $subject->userId(), 'is_published' => false, 'frontend_creation_status' => 'draft', 'moderation_notes' => 'Nota'];
        $other = $this->makeDirector(['user_id' => UserModel::factory()->create()->id]);
        $own = $this->makeDirector(['user_id' => $subject->userId()]);
        $shared = $this->makeTable([...$proposal, 'notification_email' => 'avisos@example.test']);
        $sharedCampaign = $this->makeCampaign($proposal);
        $session = $this->makeTable([...$proposal, 'campaign_id' => $sharedCampaign->id]);
        $alone = $this->makeTable($proposal);
        $this->directTable($other, $shared);
        $this->directCampaign($other, $sharedCampaign);
        foreach ([$shared, $alone] as $table) {
            $this->directTable($own, $table);
        }

        $this->personalDataSource()->eraseFor($subject);

        $this->assertModelMissing($alone);
        $this->assertSame([null, null], [$shared->refresh()->moderation_notes, $shared->notification_email]);
        $this->assertNull($sharedCampaign->refresh()->moderation_notes);
        $this->assertNull($session->refresh()->moderation_notes);
        $this->assertTrue($shared->gameMasters()->whereKey($other->id)->exists());
    }

    public function test_one_that_is_approved_or_gets_people_meanwhile_is_not_deleted(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $proposal = ['created_by' => $subject->userId(), 'is_published' => false, 'frontend_creation_status' => 'pending_review'];
        $approved = $this->makeTable($proposal);
        $signedUp = $this->makeTable($proposal);
        $done = false;
        // Right after the list of what to delete was read, before any row is locked
        DB::listen(function (QueryExecuted $query) use ($approved, $signedUp, &$done): void {
            if (! $done && str_contains($query->sql, 'from "gametables_tables"') && str_contains($query->sql, 'frontend_creation_status')) {
                $done = true;
                DB::table('gametables_tables')->where('id', $approved->id)->update(['frontend_creation_status' => 'approved', 'is_published' => true]);
                $this->makeParticipant($signedUp, ['first_name' => 'Ana']);
            }
        });

        $this->personalDataSource()->eraseFor($subject);

        $this->assertTrue($done);
        $this->assertModelExists($approved);
        $this->assertModelExists($signedUp);
    }

    public function test_what_the_person_wrote_on_their_own_is_handed_over_and_nothing_of_the_others(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $texts = ['location' => 'Calle de la autora', 'online_url' => 'https://example.test/sala', 'participant_information' => 'Mi grupo es este'];
        $this->makeTable(['created_by' => $subject->userId(), ...$texts, 'synopsis' => 'Una torre', 'notes' => 'Traed dados', 'custom_warnings' => ['Arañas gigantes', 'Encierros']]);
        $this->makeCampaign(['created_by' => $subject->userId(), ...$texts, 'description' => 'Un reino', 'schedule_notes' => 'Los jueves', 'custom_warnings' => ['Pérdida de un familiar']]);
        $this->makeTable(['custom_warnings' => ['Aviso ajeno'], 'participant_information' => 'Texto de otra persona', 'location' => 'Casa ajena']);

        $export = $this->personalDataSource()->exportFor($subject);

        foreach ([$export->data, $export->records] as $version) {
            $text = (string) json_encode($version, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ([...array_values($texts), 'Una torre', 'Traed dados', 'Un reino', 'Los jueves', 'Arañas gigantes', 'Encierros', 'Pérdida de un familiar'] as $own) {
                $this->assertStringContainsString($own, $text);
            }
            $this->assertStringNotContainsString('Texto de otra persona', $text);
            $this->assertStringNotContainsString('Casa ajena', $text);
            $this->assertStringNotContainsString('Aviso ajeno', $text);
        }
    }

    /**
     * A column added later is either handed over or has a reason here.
     */
    public function test_every_column_of_what_the_person_created_is_handed_over_or_has_a_reason(): void
    {
        $setting = 'How the table or campaign is set up, chosen from a list or a number';
        $link = 'Points to another record';
        $internal = 'Written by the site';
        $reasons = [
            'gametables_tables' => [
                'game_system_id' => $link, 'campaign_id' => $link, 'event_id' => $link, 'created_by' => 'The person themselves',
                'slug' => 'The title again', 'image_public_id' => 'A picture of the table, in the media library',
                'notification_email' => 'Handed over to whoever it belongs to, found by the address',
                'published_at' => $internal, 'updated_at' => $internal, 'cancelled_at' => $internal, 'rescheduled_at' => $internal, 'keeps_direction' => $internal,
                'is_published' => 'Handed over as «published»', 'frontend_creation_status' => $internal,
                ...array_fill_keys(['duration_minutes', 'table_type', 'table_format', 'min_players', 'max_players', 'max_spectators', 'minimum_age', 'language', 'genres', 'tone', 'experience_level', 'character_creation', 'safety_tools', 'registration_type', 'members_early_access_days', 'registration_opens_at', 'registration_closes_at', 'auto_confirm', 'accepts_registrations_in_progress', 'delegates_registrations'], $setting),
            ],
            'gametables_campaigns' => [
                'game_system_id' => $link, 'created_by' => 'The person themselves', 'slug' => 'The title again',
                'image_public_id' => 'A picture of the campaign, in the media library',
                'updated_at' => $internal, 'ended_at' => $internal, 'is_published' => 'Handed over as «published»', 'frontend_creation_status' => $internal,
                ...array_fill_keys(['frequency', 'session_count', 'current_session', 'accepts_new_players', 'max_players', 'roster_access', 'language', 'experience_level', 'min_players', 'table_format', 'genres', 'tone', 'character_creation', 'safety_tools'], $setting),
            ],
        ];
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $this->makeTable(['created_by' => $subject->userId()]);
        $this->makeCampaign(['created_by' => $subject->userId()]);
        $data = $this->personalDataSource()->exportFor($subject)->data;

        foreach (['gametables_tables' => $data['tables'][0], 'gametables_campaigns' => $data['campaigns'][0]] as $table => $exported) {
            $columns = Schema::getColumnListing($table);
            $this->assertSame([], array_values(array_diff($columns, array_keys($exported), array_keys($reasons[$table]))), "Columns of {$table} nobody decided about.");
            $this->assertSame([], array_values(array_diff(array_keys($reasons[$table]), $columns)), 'A reason for a column that is not there.');
            $this->assertSame([], array_values(array_intersect(array_keys($reasons[$table]), array_keys($exported))), 'A reason for a column that is handed over.');
        }
    }

    public function test_the_notices_address_of_an_own_table_stays_when_it_is_somebody_elses(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $table = $this->makeTable(['created_by' => $subject->userId(), 'notification_email' => 'club@example.test']);

        $export = $this->personalDataSource()->exportFor($subject);
        $this->personalDataSource()->eraseFor($subject);

        $this->assertStringNotContainsString('club@example.test', (string) json_encode([$export->data, $export->records]));
        $this->assertSame('club@example.test', $table->refresh()->notification_email);
    }
}
