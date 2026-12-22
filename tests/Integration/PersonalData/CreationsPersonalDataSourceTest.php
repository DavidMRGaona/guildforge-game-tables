<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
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
