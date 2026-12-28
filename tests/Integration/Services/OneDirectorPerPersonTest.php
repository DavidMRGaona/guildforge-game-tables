<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\GameTables\Application\DTOs\GameTableListDTO;
use Modules\GameTables\Application\DTOs\MailRecipientDTO;
use Modules\GameTables\Application\Services\CampaignDirectionInterface;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Application\Services\GameTableQueryServiceInterface;
use Modules\GameTables\Application\Services\NotificationRecipientResolverInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Somebody with two director's records, main director of the campaign and co-director of one of its
 * sessions, say, is one person wherever the direction is told (game-tables#450).
 */
final class OneDirectorPerPersonTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $ana;

    private CampaignModel $campaign;

    private GameTableModel $session;

    protected function setUp(): void
    {
        parent::setUp();

        app('router')->getRoutes()->refreshNameLookups();
        config()->set('modules.settings.game-tables', []);
        $this->ana = UserModel::factory()->create(['name' => 'Ana Account', 'display_name' => 'Ana Reader', 'email' => 'ana@example.test']);
        $this->campaign = $this->makeCampaign(['slug' => 'los-ecos']);
        $this->session = $this->makeTable(['slug' => 'sesion-1', 'campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session']);
        GameSystemModel::query()->update(['game_master_title' => 'Narrador']);
    }

    public function test_the_main_director_of_the_campaign_who_co_directs_the_session_is_there_once_as_main(): void
    {
        $this->directCampaign($this->ofAna(['custom_title' => 'Guardiana']), $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm', 'custom_title' => 'Ayudante']), $this->session);

        $this->get('/mesas/sesion-1')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->has('table.gameMasters', 1)
            ->where('table.gameMasters.0.displayName', 'Ana Reader')
            ->where('table.gameMasters.0.isMain', true)
            ->where('table.gameMasters.0.customTitle', 'Guardiana')
            ->where('table.mainGameMasterName', 'Ana Reader'));
    }

    public function test_both_records_on_the_campaign_are_one_person_on_its_page_and_its_card(): void
    {
        $this->directCampaign($this->ofAna(['role' => 'co_gm']), $this->campaign);
        $this->directCampaign($this->ofAna(), $this->campaign);

        $this->get('/campanas/los-ecos')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->has('campaign.gameMasters', 1)
            ->where('campaign.gameMasters.0.isMain', true)
            ->where('campaign.mainGameMasterName', 'Ana Reader')
            ->where('campaign.gameTables.0.mainGameMasterName', 'Ana Reader'));
        $this->get('/campanas')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->has('campaigns.data.0.gameMasters', 1)
            ->where('campaigns.data.0.mainGameMasterName', 'Ana Reader'));
    }

    /**
     * The id and the title of the record that shows the name go next to it wherever else it directs: either
     * would tell who is behind the hidden one.
     */
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function test_a_name_hidden_on_either_record_is_hidden_and_nothing_gives_it_away(bool $mainPublic, bool $coPublic): void
    {
        $main = $this->ofAna(['is_name_public' => $mainPublic, 'custom_title' => 'Guardiana']);
        $co = $this->ofAna(['role' => 'co_gm', 'is_name_public' => $coPublic, 'custom_title' => 'Ayudante']);
        [$hiding, $showing] = $mainPublic ? [$co, $main] : [$main, $co];
        $this->directCampaign($main, $this->campaign);
        $this->directCampaign($co, $this->campaign);
        $table = $this->makeTable(['slug' => 'la-cripta']);
        $this->directTable($main, $table);
        $this->directTable($co, $table);

        $hiddenDirector = static fn (string $of): \Closure => static fn (Assert $page): Assert => $page
            ->has($of.'.gameMasters', 1)
            ->where($of.'.gameMasters.0.id', $hiding->id)
            ->where($of.'.gameMasters.0.isMain', true)
            ->where($of.'.gameMasters.0.isNamePublic', false)
            ->where($of.'.gameMasters.0.displayName', '')
            ->where($of.'.gameMasters.0.customTitle', 'Narrador')
            ->where($of.'.mainGameMasterName', 'Narrador')
            ->etc();

        $pages = [
            $this->get('/mesas/la-cripta')->assertOk()->assertInertia($hiddenDirector('table')),
            $this->get('/mesas/sesion-1')->assertOk()->assertInertia($hiddenDirector('table')),
            $this->get('/campanas/los-ecos')->assertOk()->assertInertia($hiddenDirector('campaign')),
            $this->get('/mesas')->assertOk(),
            $this->get('/campanas')->assertOk(),
        ];

        foreach ($pages as $page) {
            $this->assertNothingGivesAnaAway($page, $showing);
        }

        $this->assertSame(['Narrador', 'Narrador'], array_map(
            static fn (GameTableListDTO $card): string => $card->mainGameMasterName,
            app(GameTableQueryServiceInterface::class)->getUpcomingTables(now(), now()->addMonth()),
        ));
    }

    /** Nothing shown elsewhere next to the name: the title is theirs to show, as with a single record */
    public function test_with_the_name_hidden_on_both_records_the_title_of_the_main_one_stays(): void
    {
        $this->directCampaign($this->ofAna(['is_name_public' => false, 'custom_title' => 'Guardiana']), $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm', 'is_name_public' => false, 'custom_title' => 'Ayudante']), $this->session);

        $this->get('/mesas/sesion-1')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->has('table.gameMasters', 1)
            ->where('table.gameMasters.0.displayName', '')
            ->where('table.gameMasters.0.customTitle', 'Guardiana'));
    }

    public function test_without_an_account_the_same_address_is_the_same_person(): void
    {
        $this->directCampaign($this->makeDirector(['first_name' => 'Eva', 'email' => 'eva@example.test']), $this->campaign);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'email' => ' Eva@Example.test', 'role' => 'co_gm']), $this->session);

        $this->assertSame([['Eva', 'main']], $this->directorsOf($this->session));
    }

    /** Two people may well share a name, and an account is not known to be somebody written down without one */
    public function test_without_anything_sure_to_tell_they_are_the_same_both_are_there(): void
    {
        $this->directTable($this->makeDirector(['first_name' => 'Eva']), $this->session);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'role' => 'co_gm']), $this->session);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'email' => 'eva@example.test']), $this->session);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'email' => 'another@example.test']), $this->session);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'email' => '  ']), $this->session);
        $this->directTable($this->ofAna(), $this->session);
        $this->directTable($this->makeDirector(['first_name' => 'Ana', 'email' => 'ana@example.test']), $this->session);

        $this->assertCount(7, $this->directorsOf($this->session));
    }

    public function test_left_out_with_one_record_they_are_there_with_the_other_as_it_says(): void
    {
        $main = $this->ofAna(['is_name_public' => false]);
        $this->directCampaign($main, $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm']), $this->session);

        app(GameMasterServiceInterface::class)->excludeFromTable($this->session->id, $main->id);

        $this->assertSame([['Ana Reader', 'co_gm']], $this->directorsOf($this->session));
    }

    public function test_a_played_session_that_keeps_both_records_names_them_once(): void
    {
        $service = app(GameMasterServiceInterface::class);
        $main = $this->ofAna();
        $this->directCampaign($main, $this->campaign);
        $this->directCampaign($this->ofAna(['role' => 'co_gm']), $this->campaign);
        $this->session->update(['status' => 'completed']);

        $service->removeFromCampaign($this->campaign->id, $main->id);

        $this->assertTrue($this->session->refresh()->keeps_direction);
        $this->assertSame([['Ana Reader', 'main']], $this->directorsOf($this->session));
    }

    public function test_an_account_deleted_for_good_is_still_one_person(): void
    {
        $this->directCampaign($this->ofAna(), $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm']), $this->session);

        $this->ana->forceDelete();

        $this->assertSame([[__('game-tables::personal_data.guest'), 'main']], $this->directorsOf($this->session));
    }

    /** The session's own main director, with the campaign's helping: the cards go on naming the first */
    public function test_joining_two_records_never_puts_somebody_before_the_main_director_of_the_session(): void
    {
        $this->directCampaign($this->ofAna(), $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm']), $this->session);
        $this->session->gameMasters()->attach($this->makeDirector(['first_name' => 'Eva'])->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);

        $this->assertSame([['Eva', 'main'], ['Ana Reader', 'main']], $this->directorsOf($this->session));
        $this->assertSame('Eva', $this->session->refresh()->loadedMainGameMaster()?->cardName());
    }

    #[TestWith([true, false, 1])]
    #[TestWith([false, true, 1])]
    #[TestWith([true, true, 1])]
    #[TestWith([false, false, 0])]
    public function test_one_mail_when_either_record_wants_it(bool $main, bool $co, int $mails): void
    {
        $records = [$this->ofAna(['notify_by_email' => $main]), $this->ofAna(['role' => 'co_gm', 'notify_by_email' => $co])];
        $external = ['first_name' => 'Eva', 'email' => 'eva@example.test'];
        $records[] = $this->makeDirector([...$external, 'notify_by_email' => $main]);
        $records[] = $this->makeDirector([...$external, 'role' => 'co_gm', 'notify_by_email' => $co]);
        foreach ($records as $record) {
            $this->directCampaign($record, $this->campaign);
        }
        $address = static fn (MailRecipientDTO $recipient): string => $recipient->email;
        $resolver = app(NotificationRecipientResolverInterface::class);

        $this->assertEqualsCanonicalizing(
            array_slice(['ana@example.test', 'eva@example.test'], 0, $mails * 2),
            array_map($address, $resolver->getGameMasterRecipients($this->session->id)),
        );
        $this->assertCount($mails, $resolver->getDirectorRecipients($this->session->id));
        $this->assertCount($mails, app(CampaignDirectionInterface::class)->recipients($this->campaign->id));
    }

    public function test_the_drafts_of_an_author_name_each_director_once(): void
    {
        $draft = $this->makeTable(['created_by' => $this->ana->id, 'is_published' => false, 'status' => 'draft', 'frontend_creation_status' => 'draft']);
        $this->directTable($this->ofAna(), $draft);
        $this->directTable($this->ofAna(['role' => 'co_gm']), $draft);

        [$shown] = app(FrontendCreationServiceInterface::class)->getUserDrafts((string) $this->ana->id);

        $this->assertCount(1, $shown->gameMasters);
        $this->assertTrue($shown->gameMasters[0]->isMain);
    }

    /** Worked out when read: what is stored stays, whatever is done with what was read */
    public function test_the_records_stay_as_they_are(): void
    {
        $this->directCampaign($this->ofAna(['notify_by_email' => false]), $this->campaign);
        $this->directTable($this->ofAna(['role' => 'co_gm', 'is_name_public' => false]), $this->session);
        $stored = static fn (): array => [
            DB::table('gametables_game_masters')->orderBy('id')->get()->all(),
            DB::table('gametables_table_gm')->orderBy('game_master_id')->get()->all(),
            DB::table('gametables_campaign_gm')->orderBy('game_master_id')->get()->all(),
        ];
        $before = $stored();

        foreach ([$this->session->effective_game_masters, $this->session->managingGameMasters()] as $directors) {
            $this->assertCount(1, $directors);
            $directors->sole()->save();
        }

        $this->assertEquals($before, $stored());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function ofAna(array $overrides = []): GameMasterModel
    {
        return $this->makeDirector(['user_id' => $this->ana->id, ...$overrides]);
    }

    /**
     * The same whether read afresh or from what is loaded.
     *
     * @return list<array{string, string}> name and role
     */
    private function directorsOf(GameTableModel $table): array
    {
        $told = static fn (GameMasterModel $director): array => [$director->publicName() ?? '', $director->role->value];
        $table = GameTableModel::query()->with(['gameMasters', 'campaign.gameMasters'])->findOrFail($table->id);
        $directors = array_map($told, $table->loadedEffectiveGameMasters());

        $this->assertSame($directors, array_values($table->effective_game_masters->map($told)->all()));

        return $directors;
    }

    /**
     * @param  TestResponse<Response>  $page
     */
    private function assertNothingGivesAnaAway(TestResponse $page, GameMasterModel $showing): void
    {
        foreach (['Ana Reader', 'Ana Account', 'Guardiana', 'Ayudante', $showing->id, (string) $this->ana->id] as $trace) {
            $this->assertStringNotContainsString($trace, (string) $page->getContent());
        }
    }
}
