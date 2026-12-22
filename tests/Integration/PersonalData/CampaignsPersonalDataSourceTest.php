<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CampaignsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class CampaignsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(CampaignsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $this->makeCampaign()->players()->attach($subject->userId());
        $this->makeRequest((string) $subject->userId(), 'Soy '.$person->name(), 'Escribe a '.$person->email);
    }

    protected function personalDataTables(): array
    {
        return ['gametables_campaign_players', 'gametables_campaign_join_requests'];
    }

    public function test_erasing_empties_the_texts_and_keeps_the_place_and_the_request(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $this->seedPersonalData($subject, $person);

        $this->personalDataSource()->eraseFor($subject);

        $this->assertDatabaseHas('gametables_campaign_players', ['user_id' => $subject->userId()]);
        $this->assertDatabaseHas('gametables_campaign_join_requests', [
            'user_id' => $subject->userId(), 'status' => 'rejected', 'message' => null, 'decision_reason' => null,
        ]);
    }

    public function test_what_the_person_decided_about_somebody_else_is_not_theirs(): void
    {
        $director = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $request = $this->makeRequest((string) UserModel::factory()->create()->id, 'Quiero jugar', 'No encaja', (string) $director->userId());

        $this->assertTrue($this->personalDataSource()->exportFor($director)->isEmpty());
        $this->personalDataSource()->eraseFor($director);

        $this->assertSame('Quiero jugar', $request->refresh()->message);
    }

    private function makeRequest(string $userId, string $message, string $reason, ?string $decidedBy = null): CampaignJoinRequestModel
    {
        return CampaignJoinRequestModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $this->makeCampaign()->id,
            'user_id' => $userId,
            'status' => 'rejected',
            'message' => $message,
            'decision_reason' => $reason,
            'decided_by' => $decidedBy,
            'decided_at' => now(),
        ]);
    }
}
