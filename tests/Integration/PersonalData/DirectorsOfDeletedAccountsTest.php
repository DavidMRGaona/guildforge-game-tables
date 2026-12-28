<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\PersonalData\PastGuestAnonymizer;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The records of a director whose account is deleted for good (game-tables#421): they stay on their tables
 * and campaigns with nobody's data, marked as one same person nobody can identify any more.
 */
final class DirectorsOfDeletedAccountsTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    public function test_every_record_of_the_account_gets_the_same_mark_which_is_not_the_account(): void
    {
        $account = UserModel::factory()->create();
        $main = $this->directorOf($account);
        $second = $this->directorOf($account, ['role' => 'co_gm']);

        $account->forceDelete();

        $key = $main->refresh()->deleted_account_key;
        $this->assertNotNull($key);
        $this->assertTrue(Str::isUuid($key));
        $this->assertSame($key, $second->refresh()->deleted_account_key);
        $this->assertNotContains($key, [(string) $account->id, $main->id, $second->id]);
    }

    public function test_two_deleted_accounts_never_share_the_mark_and_nobody_else_gets_one(): void
    {
        [$ana, $luis] = [UserModel::factory()->create(), UserModel::factory()->create()];
        [$ofAna, $ofLuis] = [$this->directorOf($ana), $this->directorOf($luis)];
        $external = $this->makeDirector(['first_name' => 'John', 'phone' => '622222222']);
        $kept = $this->directorOf(UserModel::factory()->create());

        $ana->forceDelete();
        $luis->forceDelete();

        $this->assertNotNull($ofAna->refresh()->deleted_account_key);
        $this->assertNotNull($ofLuis->refresh()->deleted_account_key);
        $this->assertNotSame($ofAna->deleted_account_key, $ofLuis->deleted_account_key);
        $this->assertSame([null, 'John', '622222222'], [$external->refresh()->deleted_account_key, $external->first_name, $external->phone]);
        $this->assertSame([null, '600000000'], [$kept->refresh()->deleted_account_key, $kept->phone]);
    }

    public function test_nothing_of_the_person_stays_on_the_record_nor_in_what_they_ran_alone(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $alone = $this->makeTable(['participant_information' => 'Llama al 600000000']);
        $shared = $this->makeTable(['participant_information' => 'Trae dados']);
        $this->directTable($director, $alone);
        $this->directTable($director, $shared);
        $this->directTable($this->makeDirector(['first_name' => 'John']), $shared);

        $account->forceDelete();

        $director->refresh();
        $this->assertSame('Invitado/a', $director->first_name);
        $this->assertSame([null, null, null, null, null], [$director->last_name, $director->email, $director->phone, $director->custom_title, $director->notes]);
        $this->assertNotNull($director->anonymized_at);
        $this->assertSame([null, 'Trae dados'], [$alone->refresh()->participant_information, $shared->refresh()->participant_information]);
        $this->assertSame([$director->id], $alone->localGameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_a_deactivated_account_keeps_its_records_as_they_are(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);

        $account->delete();

        $director->refresh();
        $this->assertSame([(string) $account->id, '600000000', null, null], [$director->user_id, $director->phone, $director->anonymized_at, $director->deleted_account_key]);
    }

    /** A record without a name nor an account is dropped by whatever saves the directors again */
    public function test_saving_the_directors_again_keeps_the_record_and_its_mark(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $table = $this->makeTable();
        $campaign = $this->makeCampaign();
        $this->directTable($director, $table);
        $this->directCampaign($director, $campaign);
        $account->forceDelete();
        $key = $director->refresh()->deleted_account_key;
        $row = $director->only(['id', 'user_id', 'first_name', 'last_name', 'email', 'phone', 'custom_title', 'notes', 'is_name_public', 'notify_by_email']);

        $service = $this->app->make(GameMasterServiceInterface::class);
        $service->syncTableGameMasters($table->id, [[...$row, 'role' => 'main']]);
        $service->syncCampaignGameMasters($campaign->id, [[...$row, 'role' => 'main']]);

        $this->assertSame([$director->id], $table->localGameMasters()->pluck('gametables_game_masters.id')->all());
        $this->assertSame([$director->id], $campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
        $this->assertNotNull($key);
        $this->assertSame($key, $director->refresh()->deleted_account_key);
    }

    public function test_the_daily_clean_up_leaves_the_record_as_it_is(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $this->directTable($director, $this->makeTable(['starts_at' => now()->subYears(2)]));
        $account->forceDelete();
        $before = $director->refresh()->getAttributes();

        $this->travelTo(CarbonImmutable::now()->addDay());
        $counts = $this->app->make(PastGuestAnonymizer::class)->endedBefore(CarbonImmutable::now()->subYear());

        $this->assertSame(['guests' => 0, 'directors' => 0, 'failed' => 0], $counts);
        $this->assertNotNull($before['deleted_account_key']);
        $this->assertSame($before, $director->refresh()->getAttributes());
    }

    public function test_an_account_erased_before_it_is_deleted_gets_the_mark_and_a_name_to_show(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id));
        $erasedOn = $director->refresh()->anonymized_at;

        $this->travelTo(CarbonImmutable::now()->addDay());
        $account->forceDelete();

        $director->refresh();
        $this->assertNotNull($director->deleted_account_key);
        $this->assertSame('Invitado/a', $director->first_name);
        $this->assertNotNull($erasedOn);
        $this->assertSame($erasedOn->getTimestamp(), $director->anonymized_at?->getTimestamp());
    }

    public function test_the_mark_goes_when_another_account_takes_the_place(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $account->forceDelete();
        $this->assertNotNull($director->refresh()->deleted_account_key);
        $other = UserModel::factory()->create();

        $director->update(['user_id' => $other->id]);

        $this->assertSame([(string) $other->id, null, null], [$director->refresh()->user_id, $director->deleted_account_key, $director->anonymized_at]);
    }

    public function test_whoever_takes_the_place_on_a_form_gets_a_record_of_their_own(): void
    {
        $account = UserModel::factory()->create();
        $director = $this->directorOf($account);
        $table = $this->makeTable();
        $this->directTable($director, $table);
        $played = $this->makeTable();
        $this->directTable($director, $played);
        $account->forceDelete();
        $key = $director->refresh()->deleted_account_key;
        $other = UserModel::factory()->create();

        $this->app->make(GameMasterServiceInterface::class)->syncTableGameMasters($table->id, [['id' => $director->id, 'user_id' => $other->id, 'role' => 'main']]);

        $this->assertSame([(string) $other->id], $table->localGameMasters()->pluck('user_id')->all());
        $this->assertSame([$director->id], $played->localGameMasters()->pluck('gametables_game_masters.id')->all());
        $this->assertSame([null, $key], [$director->refresh()->user_id, $director->deleted_account_key]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function directorOf(UserModel $account, array $overrides = []): GameMasterModel
    {
        return $this->makeDirector([
            'user_id' => $account->id,
            'phone' => '600000000',
            'custom_title' => 'Oráculo Ana',
            'notes' => 'Prefiere que le llamen Ana',
            ...$overrides,
        ]);
    }
}
