<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\CampaignInvitationSendLogInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\InvitationsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class InvitationsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(InvitationsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $this->invite($person->email, null, 'Quien invita');

        if ($subject->isAccount()) {
            $this->invite(Str::lower(Str::random(12)).'@example.test', $subject->userId(), $person->name());
        }
    }

    protected function personalDataTables(): array
    {
        return ['gametables_campaign_invitations'];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    public function test_an_invitation_received_is_deleted_and_one_sent_loses_the_name(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $received = $this->invite($person->email, null, 'Quien invita');
        $sent = $this->invite('invitada@example.test', $subject->userId(), $person->name());

        $this->personalDataSource()->eraseFor($subject);

        $this->assertModelMissing($received);
        $sent->refresh();
        $this->assertNull($sent->invited_by_user_id);
        $this->assertSame('La dirección de la campaña', $sent->inviter_name);
        $this->assertSame('invitada@example.test', $sent->email, 'The invitation of the other person still works.');
    }

    public function test_the_export_names_neither_who_invites_nor_who_is_invited(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $this->invite($person->email, null, 'Quien invita');
        $this->invite('invitada@example.test', $subject->userId(), $person->name());

        $export = $this->personalDataSource()->exportFor($subject);
        $text = (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE);

        $this->assertCount(2, $export->records);
        $this->assertStringNotContainsString('Quien invita', $text);
        $this->assertStringNotContainsString('invitada@example.test', $text);
    }

    public function test_the_send_log_behind_the_limits_stays(): void
    {
        $person = PersonalDataPerson::make();
        $campaign = $this->makeCampaign();
        $log = $this->app->make(CampaignInvitationSendLogInterface::class);
        $log->recordRejection($campaign->id, $person->normalisedEmail(), now()->toDateTimeImmutable());

        $this->personalDataSource()->eraseFor(PersonalDataSubject::forEmail($person->email));

        $this->assertTrue($log->rejectedSince($campaign->id, $person->normalisedEmail(), now()->subDay()->toDateTimeImmutable()));
    }

    private function invite(string $email, ?string $inviterId, string $inviterName): CampaignInvitationModel
    {
        return CampaignInvitationModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $this->makeCampaign()->id,
            'email' => $email,
            'invited_by_user_id' => $inviterId,
            'inviter_name' => $inviterName,
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(14),
            'send_count' => 1,
            'last_sent_at' => now(),
        ]);
    }
}
