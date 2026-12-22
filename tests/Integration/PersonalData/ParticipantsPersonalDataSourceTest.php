<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Domain\Repositories\ParticipantRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Infrastructure\PersonalData\Sources\ParticipantsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class ParticipantsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(ParticipantsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        if ($subject->isAccount()) {
            // Its own registration, with notes that name it, and one it left as a guest before
            $own = $this->makeParticipant($this->makeTable(), ['user_id' => $subject->userId(), 'notes' => 'Soy '.$person->name()]);
            ParticipantStatusLogModel::query()->where('participant_id', $own->id)->update(['reason' => 'Habla con '.$person->phone]);
        }

        $guest = $this->makeParticipant($this->makeTable(), $this->guest($person));
        ParticipantStatusLogModel::query()->where('participant_id', $guest->id)->update(['reason' => 'Avisar a '.$person->email]);
    }

    protected function personalDataTables(): array
    {
        return ['gametables_participants', 'gametables_participant_status_log'];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    public function test_erasing_a_guest_keeps_the_seat_its_status_and_the_counts(): void
    {
        $person = PersonalDataPerson::make();
        $table = $this->makeTable();
        $guest = $this->makeParticipant($table, $this->guest($person));
        $waiting = $this->makeParticipant($table, [...$this->guest(PersonalDataPerson::make()), 'status' => 'waiting_list', 'waiting_list_position' => 3]);
        $participants = $this->app->make(ParticipantRepositoryInterface::class);
        $tableId = new GameTableId($table->id);
        $ranks = $participants->getWaitingListRanks([$tableId]);

        $this->personalDataSource()->eraseFor(PersonalDataSubject::forEmail($person->email));

        $guest->refresh();
        $this->assertSame('Invitado/a', $guest->first_name);
        $this->assertSame('Invitado/a', $guest->display_name);
        $this->assertSame('confirmed', $guest->status->value);
        $this->assertNotNull($guest->anonymized_at);
        $this->assertNull($guest->cancellation_token, 'The link in the mail no longer leads to the row.');
        $this->assertNull($guest->confirmation_token);
        $this->assertNull($guest->fingerprint);
        $this->assertSame(1, $participants->countConfirmedPlayers($tableId));
        $this->assertSame($ranks, $participants->getWaitingListRanks([$tableId]));
        $this->assertNull($waiting->refresh()->anonymized_at);
        $this->assertDatabaseHas('gametables_participant_status_log', ['participant_id' => $guest->id, 'guest_name' => 'Invitado/a', 'to_status' => 'confirmed']);
    }

    public function test_erasing_an_account_keeps_its_registration_tied_to_the_anonymous_account(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $own = $this->makeParticipant($this->makeTable(), ['user_id' => $subject->userId(), 'notes' => 'Llevo pizza']);

        $this->personalDataSource()->eraseFor($subject);

        $own->refresh();
        $this->assertSame($subject->userId(), $own->user_id);
        $this->assertSame('confirmed', $own->status->value);
        $this->assertNull($own->first_name, 'An account is named by itself, never as a guest.');
        $this->assertNull($own->notes);
    }

    public function test_an_unverified_address_does_not_reach_the_guest_rows_left_with_it(): void
    {
        $person = PersonalDataPerson::make();
        $guest = $this->makeParticipant($this->makeTable(), $this->guest($person));
        $account = UserModel::factory()->unverified()->create(['email' => $person->normalisedEmail()]);
        $subject = PersonalDataSubject::forAccount((string) $account->id);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->personalDataSource()->eraseFor($subject);

        $this->assertSame($person->firstName, $guest->refresh()->first_name);
    }

    public function test_the_export_never_says_who_directs_who_else_plays_nor_who_decided(): void
    {
        $person = PersonalDataPerson::make();
        $table = $this->makeTable();
        $this->directTable($this->makeDirector(['first_name' => 'Directora', 'last_name' => 'Secreta', 'is_name_public' => false, 'notes' => 'Nota privada']), $table);
        $this->makeParticipant($table, ['first_name' => 'Otra', 'last_name' => 'Jugadora', 'email' => 'otra@example.test', 'notes' => 'Nota ajena']);
        $guest = $this->makeParticipant($table, $this->guest($person));
        $staff = UserModel::factory()->create(['name' => 'Persona del equipo']);
        ParticipantStatusLogModel::query()->where('participant_id', $guest->id)
            ->update(['actor_user_id' => $staff->id, 'actor_kind' => 'account', 'reason' => 'Mesa llena']);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forEmail($person->email));
        $text = json_encode($export->data, JSON_UNESCAPED_UNICODE).json_encode($export->records, JSON_UNESCAPED_UNICODE);

        foreach (['Directora', 'Secreta', 'Nota privada', 'Otra', 'Jugadora', 'otra@example.test', 'Nota ajena', 'Persona del equipo', (string) $staff->id, 'Organización'] as $somebodyElse) {
            $this->assertStringNotContainsString($somebodyElse, $text);
        }
        $this->assertStringContainsString('Mesa llena', $text);
        $this->assertStringContainsString($person->phone, $text);
        $this->assertStringNotContainsString((string) $guest->cancellation_token, $text, 'A link that acts on the registration is a secret.');
        $this->assertStringNotContainsString((string) $guest->fingerprint, $text);
    }

    public function test_the_history_of_a_registration_already_deleted_is_the_accounts_too(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $own = $this->makeParticipant($this->makeTable(), ['user_id' => $subject->userId()]);
        ParticipantStatusLogModel::query()->update(['reason' => 'Lo pidió '.$person->name()]);
        ParticipantModel::query()->whereKey($own->id)->delete();

        $this->assertStringContainsString($person->name(), (string) json_encode($this->personalDataSource()->exportFor($subject)->data));

        $this->personalDataSource()->eraseFor($subject);

        $this->assertSame(0, ParticipantStatusLogModel::query()->whereNotNull('reason')->count());
        $this->assertSame(1, ParticipantStatusLogModel::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function guest(PersonalDataPerson $person): array
    {
        return [
            'first_name' => $person->firstName,
            'last_name' => $person->lastName,
            'email' => $person->email,
            'phone' => $person->phone,
            'notes' => 'Llamar a '.$person->name(),
            'cancellation_token' => hash('sha256', 'cancel'.$person->email),
            'confirmation_token' => hash('sha256', 'confirm'.$person->email),
            'fingerprint' => hash('sha256', 'device'.$person->email),
        ];
    }
}
