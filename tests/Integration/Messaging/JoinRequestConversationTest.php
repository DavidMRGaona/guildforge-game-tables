<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Messaging;

use App\Application\Messaging\Contracts\ConversationContextInterface;
use App\Application\Messaging\Services\ConversationReaderInterface;
use App\Application\Messaging\Services\ConversationViewInterface;
use App\Application\Messaging\Services\PrivateMessagesInterface;
use App\Domain\Messaging\Enums\ConversationStatus;
use App\Domain\Messaging\Exceptions\ConversationNotFoundException;
use App\Domain\Messaging\Exceptions\ConversationRefusedException;
use App\Domain\Messaging\ValueObjects\ConversationId;
use App\Domain\Messaging\ValueObjects\ParticipantRef;
use App\Infrastructure\Persistence\Eloquent\Models\MessagingConversationModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\CampaignRosterServiceInterface;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Domain\Repositories\CampaignJoinRequestRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\JoinRequestId;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailCategories;
use Modules\GameTables\Infrastructure\Messaging\CampaignDirectionParty;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Tests\Support\Messaging\ConversationContextTestCase;

/**
 * The conversation about a request to join a campaign (game-tables#360): the person who asked and
 * the campaign's direction talk while it is pending, without deciding; the core keeps the messages.
 */
final class JoinRequestConversationTest extends ConversationContextTestCase
{
    protected ?string $moduleName = 'game-tables';

    private UserModel $creator;

    private UserModel $gm;

    private UserModel $ana;

    private CampaignModel $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config()->set('modules.settings.game-tables', []);

        $this->creator = UserModel::factory()->create(['display_name' => 'Mary', 'email_verified_at' => now()]);
        $this->gm = UserModel::factory()->create(['display_name' => 'John', 'email_verified_at' => now()]);
        $this->ana = UserModel::factory()->create(['display_name' => 'Ana', 'email_verified_at' => now()]);

        $system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema', 'slug' => 'sistema', 'is_active' => true]);
        $this->campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $system->id,
            'created_by' => $this->creator->id,
            'title' => 'La cripta olvidada',
            'slug' => 'la-cripta-olvidada',
            'status' => 'recruiting',
            'frontend_creation_status' => 'approved',
            'accepts_new_players' => true,
            'max_players' => 3,
            'roster_access' => 'anyone',
        ]);
        $this->addGameMaster($this->gm, notify: false);
    }

    protected function conversationContext(): ConversationContextInterface
    {
        return $this->app->make(JoinRequestConversationContext::class);
    }

    protected function createConversationContextId(): string
    {
        return $this->askToJoin($this->ana);
    }

    public function test_the_person_who_asked_and_the_direction_take_part(): void
    {
        $id = $this->askToJoin($this->ana);

        $this->assertEquals([
            ParticipantRef::account(strtolower($this->ana->id)),
            ParticipantRef::party(CampaignDirectionParty::TYPE, strtolower($this->campaign->id)),
        ], $this->conversationContext()->participants($id));
        $this->assertSame([], $this->conversationContext()->participants('0193b3a4-0000-7000-8000-000000000000'));
        $this->assertSame([], $this->conversationContext()->participants('not-a-request'));
    }

    public function test_each_side_sees_the_request_its_own_way_and_nobody_else_sees_it(): void
    {
        $id = $this->askToJoin($this->ana);
        $context = $this->conversationContext();
        $stranger = UserModel::factory()->create();

        $forAna = $context->describe($id, $this->ana->id);
        $this->assertNotNull($forAna);
        $this->assertSame('Tu solicitud a «La cripta olvidada»', $forAna->title);
        $this->assertSame('/campanas/la-cripta-olvidada', $forAna->url);

        $forGm = $context->describe($id, $this->gm->id);
        $this->assertNotNull($forGm);
        $this->assertSame('Solicitud de Ana a «La cripta olvidada»', $forGm->title);
        $this->assertSame('/campanas/mis-campanas/'.$this->campaign->id.'/plantilla', $forGm->url);

        $this->assertNull($context->describe($id, (string) $stranger->id));
    }

    public function test_notices_go_to_the_person_by_sign_ups_and_to_the_direction_by_direction(): void
    {
        $context = $this->conversationContext();

        $this->assertSame(GameTablesMailCategories::SIGN_UPS, $context->mailCategory(ParticipantRef::account(strtolower($this->ana->id))));
        $this->assertSame(GameTablesMailCategories::DIRECTION, $context->mailCategory(ParticipantRef::party(CampaignDirectionParty::TYPE, $this->campaign->id)));
        // As long as the core allows (game-tables#363)
        $this->assertSame(4000, $context->maxBodyLength());
        // No cap on how many messages a request takes (game-tables#363)
        $this->assertNull($context->maxMessages());
        $this->assertSame('La solicitud se aceptó', $context->closedReasonLabel('accepted'));
        $this->assertNull($context->closedReasonLabel('lost'));
    }

    public function test_the_direction_is_whoever_directs_the_campaign_now(): void
    {
        $party = $this->app->make(CampaignDirectionParty::class);
        $campaignId = strtolower($this->campaign->id);

        $this->assertEqualsCanonicalizing([strtolower($this->creator->id), strtolower($this->gm->id)], $party->members($campaignId));
        $this->assertSame([$campaignId], $party->partiesOf($this->gm->id));
        $this->assertSame([], $party->partiesOf($this->ana->id));
        $this->assertSame('La dirección de la campaña', $party->label($campaignId));
        // By mail: the web creator always, game masters who take the direction's mail
        $this->assertSame([strtolower($this->creator->id)], $party->noticeRecipients($campaignId));
    }

    public function test_the_direction_answers_without_deciding_and_signs_as_the_direction(): void
    {
        $id = $this->askToJoin($this->ana);
        $messages = $this->app->make(PrivateMessagesInterface::class);

        $messages->postInContext($this->ana, JoinRequestConversationContext::TYPE, $id, '¿Queda sitio?');
        $answer = $messages->postInContext($this->gm, JoinRequestConversationContext::TYPE, $id, 'Ahora no, pero te avisamos.');

        $this->assertTrue($this->requests()->find(new JoinRequestId($id))?->isPending());
        $this->assertSame('La dirección de la campaña', $answer->party);
        // Ana sees the direction's label, never which account wrote
        $conversation = $this->conversationOf($id);
        $forAna = $this->app->make(ConversationReaderInterface::class)->entries($this->ana, $conversation, null, null)->entries;
        $this->assertSame('La dirección de la campaña', $forAna[1]->party);
        $this->assertNull($forAna[1]->writtenBy);
        // The rest of the direction learns who of it wrote
        $forCreator = $this->app->make(ConversationReaderInterface::class)->entries($this->creator, $conversation, null, null)->entries;
        $this->assertSame('John', $forCreator[1]->writtenBy?->name);
    }

    public function test_a_pending_request_takes_as_many_and_as_long_messages_as_both_sides_need(): void
    {
        $id = $this->askToJoin($this->ana);
        $messages = $this->app->make(PrivateMessagesInterface::class);

        // Past the 20 messages it used to allow (game-tables#363); the core's per-account limits live on its routes
        for ($i = 1; $i <= 25; $i++) {
            // The first one as long as the core lets any message be
            $body = $i === 1 ? str_repeat('é', 4000) : 'Mensaje '.$i;
            $messages->postInContext($i % 2 === 1 ? $this->ana : $this->gm, JoinRequestConversationContext::TYPE, $id, $body);
        }

        $entries = $this->app->make(ConversationReaderInterface::class)->entries($this->ana, $this->conversationOf($id), null, null)->entries;
        $this->assertCount(25, $entries);
        $handle = $this->app->make(ConversationViewInterface::class)->forContext(JoinRequestConversationContext::TYPE, $id, $this->ana);
        $this->assertTrue($handle?->canWrite);
        $this->assertNull($handle->remaining);
    }

    public function test_nobody_outside_the_request_opens_or_reads_it(): void
    {
        $id = $this->askToJoin($this->ana);
        $stranger = UserModel::factory()->create(['display_name' => 'Eva']);
        $messages = $this->app->make(PrivateMessagesInterface::class);

        $this->expectException(ConversationNotFoundException::class);
        $messages->postInContext($stranger, JoinRequestConversationContext::TYPE, $id, 'Hola');
    }

    public function test_deciding_or_withdrawing_closes_it_for_good(): void
    {
        $messages = $this->app->make(PrivateMessagesInterface::class);
        $roster = $this->app->make(CampaignRosterServiceInterface::class);

        foreach (['accepted', 'rejected', 'withdrawn'] as $outcome) {
            $person = UserModel::factory()->create(['display_name' => 'Persona '.$outcome, 'email_verified_at' => now()]);
            $id = $this->askToJoin($person);
            $messages->postInContext($person, JoinRequestConversationContext::TYPE, $id, 'Hola');

            match ($outcome) {
                'accepted' => $roster->acceptRequest($id, $this->gm->id),
                'rejected' => $roster->rejectRequest($id, $this->gm->id, null),
                'withdrawn' => $roster->withdrawRequest($this->campaign->id, $person->id),
            };

            $row = MessagingConversationModel::query()->where('context_id', $id)->sole();
            $this->assertSame(ConversationStatus::Closed, $row->status, $outcome);
            $this->assertSame($outcome, $row->closed_reason);
            try {
                $messages->postInContext($person, JoinRequestConversationContext::TYPE, $id, 'Otra vez');
                $this->fail("Written after the request was {$outcome}.");
            } catch (ConversationRefusedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_nobody_writes_about_a_request_once_the_campaign_has_finished(): void
    {
        $id = $this->askToJoin($this->ana);
        $this->assertTrue($this->conversationContext()->isOpen($id));

        $this->campaign->forceFill(['status' => 'completed'])->save();

        $this->assertFalse($this->conversationContext()->isOpen($id));
        $this->expectException(ConversationRefusedException::class);
        $this->app->make(PrivateMessagesInterface::class)->postInContext($this->ana, JoinRequestConversationContext::TYPE, $id, 'Hola');
    }

    public function test_adding_the_person_directly_answers_the_request_and_closes_it(): void
    {
        $id = $this->askToJoin($this->ana);
        $this->app->make(PrivateMessagesInterface::class)->postInContext($this->ana, JoinRequestConversationContext::TYPE, $id, 'Hola');

        $this->app->make(CampaignRosterServiceInterface::class)->addUser($this->campaign->id, $this->ana->id, $this->gm->id);

        $this->assertSame(ConversationStatus::Closed, MessagingConversationModel::query()->where('context_id', $id)->sole()->status);
    }

    public function test_deleting_the_campaign_forgets_the_conversations_about_its_requests(): void
    {
        $id = $this->askToJoin($this->ana);
        $this->app->make(PrivateMessagesInterface::class)->postInContext($this->ana, JoinRequestConversationContext::TYPE, $id, 'Hola');

        $this->campaign->delete();

        $this->assertSame(0, MessagingConversationModel::query()->where('context_type', JoinRequestConversationContext::TYPE)->count());
    }

    public function test_uninstalling_with_the_data_forgets_every_conversation_about_requests(): void
    {
        $id = $this->askToJoin($this->ana);
        $this->app->make(PrivateMessagesInterface::class)->postInContext($this->ana, JoinRequestConversationContext::TYPE, $id, 'Hola');
        $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_14_000001_forget_join_request_conversations_on_uninstall.php';

        $migration->down();

        $this->assertSame(0, MessagingConversationModel::query()->where('context_type', JoinRequestConversationContext::TYPE)->count());
    }

    private function askToJoin(UserModel $user): string
    {
        $this->app->make(CampaignRosterServiceInterface::class)->requestToJoin($this->campaign->id, $user->id, 'Me encantaría jugar');
        $request = $this->requests()->findPending(new CampaignId($this->campaign->id), $user->id);
        $this->assertNotNull($request);

        return strtolower($request->id->value);
    }

    private function conversationOf(string $requestId): ConversationId
    {
        return ConversationId::fromString((string) MessagingConversationModel::query()->where('context_id', $requestId)->value('id'));
    }

    private function requests(): CampaignJoinRequestRepositoryInterface
    {
        return $this->app->make(CampaignJoinRequestRepositoryInterface::class);
    }

    private function addGameMaster(UserModel $user, bool $notify): void
    {
        $gm = GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'first_name' => 'GM',
            'last_name' => 'Cuenta',
            'email' => null,
            'role' => GameMasterRole::Main,
            'notify_by_email' => $notify,
            'is_name_public' => true,
        ]);
        $this->campaign->gameMasters()->attach($gm->id, ['sort_order' => $this->campaign->gameMasters()->count() + 1]);
    }
}
