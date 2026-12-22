<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Persistence;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Modules\GameTables\Domain\Entities\CampaignInvitation;
use Modules\GameTables\Domain\Entities\CampaignJoinRequest;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Exceptions\CampaignNotFoundException;
use Modules\GameTables\Domain\Exceptions\GameTableNotFoundException;
use Modules\GameTables\Domain\Exceptions\RosterActionRefusedException;
use Modules\GameTables\Domain\Repositories\CampaignInvitationRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRepositoryInterface;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\CampaignInvitationId;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Domain\ValueObjects\JoinRequestId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CampaignsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\InvitationsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Something read, somebody's data erased, and then saved: what the erasure emptied stays empty and
 * what it deleted stays deleted, while the change itself is kept.
 */
final class SavesOnlyWhatChangedTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $person;

    private PersonalDataSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->person = UserModel::factory()->create(['email' => 'ana@example.test']);
        $this->subject = PersonalDataSubject::forAccount((string) $this->person->id, 'ana@example.test');
    }

    public function test_a_table_keeps_the_review_notes_erased(): void
    {
        $model = $this->makeTable(['created_by' => $this->person->id, 'moderation_notes' => 'Hola, Ana']);
        $tables = $this->app->make(GameTableRepositoryInterface::class);
        $read = $tables->findOrFail(new GameTableId($model->id));

        $this->app->make(CreationsPersonalDataSource::class)->eraseFor($this->subject);
        $read->notes = 'Traed dados';
        $tables->save($read);
        $this->assertSame([null, 'Traed dados'], [$model->refresh()->moderation_notes, $model->notes]);

        $read->notes = 'Traed lápiz';
        $tables->saveIfStatusIs($read, TableStatus::Scheduled);
        $this->assertSame([null, 'Traed lápiz'], [$model->refresh()->moderation_notes, $model->notes]);
    }

    public function test_a_change_saved_by_somebody_else_meanwhile_stays(): void
    {
        $model = $this->makeTable(['synopsis' => 'La primera']);
        $tables = $this->app->make(GameTableRepositoryInterface::class);
        $read = $tables->findOrFail(new GameTableId($model->id));

        $model->update(['synopsis' => 'La corregida']);
        $read->notes = 'Traed dados';
        $tables->save($read);

        $this->assertSame(['La corregida', 'Traed dados'], [$model->refresh()->synopsis, $model->notes]);
    }

    public function test_a_table_deleted_with_the_data_is_not_written_again(): void
    {
        $model = $this->makeTable(['created_by' => $this->person->id, 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $tables = $this->app->make(GameTableRepositoryInterface::class);
        $read = $tables->findOrFail(new GameTableId($model->id));
        $this->app->make(CreationsPersonalDataSource::class)->eraseFor($this->subject);
        $this->assertModelMissing($model);

        try {
            $read->notes = 'Vuelve';
            $tables->save($read);
            $this->fail('A deleted table was written again.');
        } catch (GameTableNotFoundException) {
            $this->assertModelMissing($model);
        }
    }

    public function test_a_campaign_keeps_the_review_notes_erased_and_is_not_written_again_once_deleted(): void
    {
        $published = $this->makeCampaign(['created_by' => $this->person->id, 'moderation_notes' => 'Hola, Ana']);
        $draft = $this->makeCampaign(['created_by' => $this->person->id, 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $campaigns = $this->app->make(CampaignRepositoryInterface::class);
        $read = $campaigns->findOrFail(new CampaignId($published->id));
        $readDraft = $campaigns->findOrFail(new CampaignId($draft->id));

        $this->app->make(CreationsPersonalDataSource::class)->eraseFor($this->subject);
        $read->maxPlayers = 7;
        $campaigns->save($read);
        $this->assertSame([null, 7], [$published->refresh()->moderation_notes, $published->max_players]);

        try {
            $readDraft->maxPlayers = 7;
            $campaigns->save($readDraft);
            $this->fail('A deleted campaign was written again.');
        } catch (CampaignNotFoundException) {
            $this->assertModelMissing($draft);
        }
    }

    public function test_a_request_answered_after_the_erasure_does_not_bring_the_message_back(): void
    {
        $model = CampaignJoinRequestModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $this->makeCampaign()->id,
            'user_id' => $this->person->id,
            'status' => 'pending',
            'message' => 'Soy Ana',
        ]);
        $requests = $this->app->make(CampaignJoinRequestRepositoryInterface::class);
        $read = $requests->find(new JoinRequestId($model->id));
        $this->assertInstanceOf(CampaignJoinRequest::class, $read);

        $this->app->make(CampaignsPersonalDataSource::class)->eraseFor($this->subject);
        $read->accept((string) UserModel::factory()->create()->id, new DateTimeImmutable('2026-12-01 10:00:00'));
        $requests->save($read);

        $this->assertSame([null, 'accepted'], [$model->refresh()->message, $model->status->value]);
    }

    public function test_an_invitation_deleted_with_the_data_is_not_sent_again_and_one_sent_keeps_no_name(): void
    {
        $received = $this->invite('ana@example.test', null, 'Quien invita');
        $sent = $this->invite('otra@example.test', (string) $this->person->id, 'Ana García');
        $invitations = $this->app->make(CampaignInvitationRepositoryInterface::class);
        $readReceived = $invitations->find(new CampaignInvitationId($received->id));
        $readSent = $invitations->find(new CampaignInvitationId($sent->id));
        $this->assertInstanceOf(CampaignInvitation::class, $readReceived);
        $this->assertInstanceOf(CampaignInvitation::class, $readSent);

        $this->app->make(InvitationsPersonalDataSource::class)->eraseFor($this->subject);
        $readSent->resend(hash('sha256', 'nueva'), new DateTimeImmutable('2026-12-01 10:00:00'));
        $invitations->save($readSent);
        $sent->refresh();
        $this->assertSame([2, null, 'La dirección de la campaña'], [$sent->send_count, $sent->invited_by_user_id, $sent->inviter_name]);

        try {
            $readReceived->resend(hash('sha256', 'otra'), new DateTimeImmutable('2026-12-01 10:00:00'));
            $invitations->save($readReceived);
            $this->fail('A deleted invitation was written again.');
        } catch (RosterActionRefusedException $e) {
            $this->assertSame('invitation_not_found', $e->reason);
            $this->assertModelMissing($received);
        }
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
