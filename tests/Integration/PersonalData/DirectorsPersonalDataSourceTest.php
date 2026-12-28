<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class DirectorsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(DirectorsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $record = [
            'user_id' => $subject->userId(),
            'first_name' => $person->firstName,
            'last_name' => $person->lastName,
            'email' => $person->email,
            'phone' => $person->phone,
            'custom_title' => 'Oráculo '.$person->firstName,
            'notes' => 'Prefiere que le llamen '.$person->firstName,
        ];

        $this->directTable($this->makeDirector($record), $this->makeTable());
        $this->directCampaign($this->makeDirector([...$record, 'role' => 'co_gm']), $this->makeCampaign());
    }

    protected function personalDataTables(): array
    {
        return ['gametables_game_masters'];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    /**
     * Without an account they asked for nothing: somebody else wrote them down
     */
    public function test_a_director_without_an_account_is_kept_for_a_legitimate_interest(): void
    {
        $this->assertSame(
            [PersonalDataLegalBasis::Contract, PersonalDataLegalBasis::LegitimateInterests],
            array_column($this->personalDataSource()->describe(), 'legalBasis'),
        );
    }

    public function test_erasing_an_external_director_keeps_the_record_on_its_table(): void
    {
        $person = PersonalDataPerson::make();
        $table = $this->makeTable();
        $director = $this->makeDirector(['first_name' => $person->firstName, 'email' => $person->email]);
        $this->directTable($director, $table);

        $this->personalDataSource()->eraseFor(PersonalDataSubject::forEmail($person->email));

        $director->refresh();
        $this->assertSame('Invitado/a', $director->display_name);
        $this->assertNull($director->email);
        $this->assertNotNull($director->anonymized_at);
        $this->assertSame([$director->id], $table->localGameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_an_address_typed_on_the_record_of_another_account_is_emptied_but_not_handed_over(): void
    {
        $person = PersonalDataPerson::make();
        $other = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $director = $this->makeDirector(['user_id' => $other->userId(), 'first_name' => 'Nombre', 'email' => $person->email]);
        $this->directTable($director, $this->makeTable());
        $subject = PersonalDataSubject::forEmail($person->email);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->personalDataSource()->eraseFor($subject);

        $director->refresh();
        $this->assertNull($director->email);
        $this->assertSame('Nombre', $director->first_name, "The other account's own data stays.");
        $this->assertNull($director->anonymized_at);
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function whatBecameOfTheCampaign(): iterable
    {
        foreach (['with an account' => true, 'without one' => false] as $who => $hasAccount) {
            foreach (['the same', 'in other hands', 'deleted'] as $campaign) {
                yield "{$who}, the campaign {$campaign}" => [$hasAccount, $campaign];
            }
        }
    }

    /** A played session keeps who directed it, never what they were called (game-tables#417) */
    #[DataProvider('whatBecameOfTheCampaign')]
    public function test_a_played_session_loses_the_name_of_whoever_directed_it(bool $hasAccount, string $campaignIs): void
    {
        $person = PersonalDataPerson::make();
        $subject = $hasAccount ? $this->personalDataAccountSubject($person) : PersonalDataSubject::forEmail($person->email);
        $director = $this->makeDirector(['user_id' => $subject->userId(), 'first_name' => $person->firstName, 'email' => $person->email, 'phone' => '600000000', 'custom_title' => 'Oráculo '.$person->firstName]);
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);
        $played = $this->makeTable(['title' => 'La torre', 'campaign_id' => $campaign->id, 'status' => 'completed', 'starts_at' => now()->subWeek()]);
        match ($campaignIs) {
            'in other hands' => $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($campaign->id, [['first_name' => 'Codirectora', 'email' => 'co@example.test', 'role' => 'main']]),
            'deleted' => $campaign->delete(),
            default => null,
        };
        $text = (string) json_encode($this->personalDataSource()->exportFor($subject)->data, JSON_UNESCAPED_UNICODE);

        $this->personalDataSource()->eraseFor($subject);

        $kept = $played->refresh()->effective_game_masters->sole();
        $this->assertSame($director->id, $kept->id);
        $this->assertSame([null, null, null], [$kept->email, $kept->phone, $kept->custom_title]);
        $this->assertStringNotContainsString($person->firstName, (string) json_encode($kept->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertNotNull($kept->anonymized_at);
        // The copy names the session once it is written on it, and never whoever came after
        $this->assertSame($campaignIs !== 'the same', str_contains($text, 'La torre'));
        $this->assertStringNotContainsString('Codirectora', $text);
    }

    public function test_the_export_lists_what_the_person_directs_without_naming_the_others(): void
    {
        $person = PersonalDataPerson::make();
        $table = $this->makeTable(['title' => 'La torre']);
        $this->directTable($this->makeDirector(['first_name' => $person->firstName, 'email' => $person->email]), $table);
        $this->directTable($this->makeDirector(['first_name' => 'Codirectora', 'email' => 'co@example.test', 'role' => 'co_gm']), $table);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forEmail($person->email));
        $text = (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('La torre', $text);
        $this->assertStringNotContainsString('Codirectora', $text);
        $this->assertStringNotContainsString('co@example.test', $text);
    }
}
