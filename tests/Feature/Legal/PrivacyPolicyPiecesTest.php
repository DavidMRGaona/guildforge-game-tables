<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Legal;

use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\Messaging\MessagingRules;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Modules\GameTables\Application\DTOs\TableRegistrationRowDTO;
use Modules\GameTables\Domain\Entities\Campaign;
use Modules\GameTables\GameTablesServiceProvider;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CampaignsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of tables and campaigns (game-tables#433), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('game-tables', $policy->ownTextModules);
        $this->assertNotContains('game-tables', $policy->reserveModules);
        $this->assertNotContains('game-tables', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Mesas de juego y campañas</h3>', '<h3>Historial de inscripciones en mesas</h3>', 'Conversaciones de mensajes privados sobre una solicitud para unirse a una campaña', 'Quien dirige la mesa en la que se inscribe'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «Al anonimizar la cuenta se borran…», word by word, and «el resto de los textos sigue en la web»
     */
    public function test_an_erased_account_leaves_what_the_policy_says(): void
    {
        $said = $this->policyPieces()->uses[0]->retention;
        $this->assertStringContainsString('Al anonimizar la cuenta se borran los datos de quien dirige, el mensaje y la respuesta de sus solicitudes, las notas de la revisión y, en lo que creó o dirigía sin nadie más, el enlace para jugar en línea y la información para los inscritos.', $said);
        $this->assertStringContainsString('salvo que ya tenga inscritos o mesas, o lo dirija también otra persona con cuenta.', $said);
        $this->assertStringContainsString('El resto de sus textos sigue en la web.', $said);

        $id = (string) UserModel::factory()->create()->id;
        $texts = ['online_url' => 'https://example.org/sala', 'participant_information' => 'Mi timbre es el 3', 'moderation_notes' => 'Revisa la hora'];
        $created = $this->makeTable(['created_by' => $id, 'synopsis' => 'Una torre en ruinas', ...$texts]);
        $draft = $this->makeTable(['created_by' => $id, 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $withPeople = $this->makeTable(['created_by' => $id, 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $this->makeParticipant($withPeople, ['first_name' => 'Ana']);
        $campaign = $this->makeCampaign(['created_by' => $id, 'is_published' => false, 'frontend_creation_status' => 'draft']);
        $this->makeTable(['campaign_id' => $campaign->id]);
        $director = $this->makeDirector(['user_id' => $id, 'phone' => '600123456', 'custom_title' => 'Narradora', 'notes' => 'Llega tarde']);
        $directed = $this->makeTable($texts);
        $this->directTable($director, $directed);
        $request = CampaignJoinRequestModel::query()->create([
            'id' => (string) Str::uuid(), 'campaign_id' => $this->makeCampaign()->id, 'user_id' => $id, 'status' => 'rejected',
            'message' => 'Quiero jugar', 'decision_reason' => 'Está llena', 'decided_at' => now(),
        ]);

        $subject = PersonalDataSubject::forAccount($id);
        foreach ([CampaignsPersonalDataSource::class, CreationsPersonalDataSource::class, DirectorsPersonalDataSource::class] as $source) {
            $this->app->make($source)->eraseFor($subject);
        }

        $created->refresh();
        $this->assertSame(['Una torre en ruinas', null, null, null], [$created->synopsis, $created->online_url, $created->participant_information, $created->moderation_notes]);
        $this->assertModelMissing($draft);
        $this->assertModelExists($withPeople);
        $this->assertModelExists($campaign);
        $director->refresh();
        $this->assertSame([null, null, null], [$director->phone, $director->custom_title, $director->notes]);
        $this->assertSame([null, null], [$directed->refresh()->online_url, $directed->participant_information]);
        $this->assertSame([null, null], [$request->refresh()->message, $request->decision_reason]);
    }

    /**
     * «el historial pierde antes su nombre y el motivo»: the change itself stays its twelve months
     */
    public function test_the_history_loses_the_name_and_the_reason_with_the_person(): void
    {
        $this->assertStringContainsString('Si antes se borran los datos de la persona inscrita, el historial pierde su nombre y el motivo.', $this->policyPieces()->uses[1]->retention);
        $guest = $this->makeParticipant($this->makeTable(), ['first_name' => 'Ana', 'email' => 'ana@example.org']);
        ParticipantStatusLogModel::query()->where('participant_id', $guest->id)->update(['guest_name' => 'Ana', 'reason' => 'Mesa llena']);

        $this->app->make(ParticipantsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.org'));

        $change = ParticipantStatusLogModel::query()->where('participant_id', $guest->id)->sole();
        $this->assertSame(['Invitado/a', null], [$change->guest_name, $change->reason]);
    }

    /**
     * Said once, for accepting and for rejecting, and never without what the log of mails keeps (game-tables#448)
     */
    public function test_nothing_is_deleted_at_once_without_saying_what_stays(): void
    {
        $said = implode("\n", $this->policyPiecesTexts());

        $this->assertSame(1, substr_count($said, 'al instante'));
        $this->assertStringContainsString(
            'si la acepta o la rechaza, se borra al instante. Su correo sigue en el registro de los correos que enviamos durante {{plazo_correos}}.',
            $said,
        );
    }

    public function test_the_periods_are_the_ones_of_the_code(): void
    {
        $this->assertPolicyPiecesStatePeriod(MessagingRules::CLOSED_RETENTION_DAYS, 'días');
        $years = [1 => 'un año', 2 => 'dos años'][Campaign::YEARS_WITHOUT_ACTIVITY_UNTIL_OVER];
        $this->assertStringContainsString("terminada {$years} después de su última actividad", implode("\n", $this->policyPiecesTexts()));
        // Private messages are only about asking to join a campaign
        $this->assertSame([JoinRequestConversationContext::class], new GameTablesServiceProvider($this->app)->registerConversationContexts());
    }

    /**
     * «ven su nombre público, […] si se inscribe como jugador o como espectador y el estado de su inscripción»: never the
     * address, the telephone nor the notes
     */
    public function test_whoever_directs_a_table_sees_only_what_the_policy_says(): void
    {
        $shown = array_keys(get_class_vars(TableRegistrationRowDTO::class));

        $this->assertContains('name', $shown);
        $this->assertSame([], array_intersect(['email', 'phone', 'notes'], $shown));
    }

    /**
     * An account goes by its public name, never by the account name (game-tables#437); whoever has no
     * account, by the name written for them.
     */
    public function test_the_recipients_see_the_public_name(): void
    {
        $this->assertSame([
            'Cualquier persona, que puede ver su nombre público si dirige una mesa o una campaña, salvo que elija no mostrarlo. Si dirige sin tener cuenta, puede ver el nombre que nos dieron, salvo que se indicara no mostrarlo.',
            'Quien dirige la mesa en la que se inscribe y quien recibe sus avisos, que ven su nombre público, si se inscribe como jugador o como espectador y el estado de su inscripción. Si se inscribió sin cuenta, ven el nombre que dio.',
            'Quienes dirigen una campaña, que ven el nombre público de quien juega en ella y de quien pide unirse, con su mensaje y la conversación sobre su solicitud, y a qué correos se ha enviado una invitación.',
            'Quien recibe una invitación suya a una campaña y quienes la dirigen, que ven su nombre público, salvo que figure entre quienes la dirigen y haya elegido no mostrarlo.',
        ], array_map(static fn (PolicyLineDTO $line): string => $line->text, $this->policyPieces()->recipients));
    }
}
