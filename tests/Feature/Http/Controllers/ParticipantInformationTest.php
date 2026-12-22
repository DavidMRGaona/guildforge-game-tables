<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Http\Controllers;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Text\ParticipantInformation;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Domain\Repositories\GameTableRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\GameTableId;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Información para los inscritos» of tables and campaigns on the site (game-tables#376): only
 * registered people and organizers read it on the page; the author or a director changes it at
 * any time, published or not, and that never sends the record back to review.
 */
final class ParticipantInformationTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private const string TEXT = "Trae tu hoja impresa.\nCanal de voz: https://example.org/voz";

    private GameSystemModel $system;

    private UserModel $author;

    private UserModel $director;

    private UserModel $player;

    private UserModel $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        app('router')->getRoutes()->refreshNameLookups();
        config()->set('modules.settings.game-tables', []);
        app()->setLocale('es');
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00:00', 'Europe/Madrid'));

        $this->author = UserModel::factory()->create(['name' => 'Mary Major', 'display_name' => 'Mary Major']);
        $this->director = UserModel::factory()->create(['name' => 'John Doe', 'display_name' => 'John Doe']);
        $this->player = UserModel::factory()->create(['name' => 'Jane Doe', 'display_name' => 'Jane Doe']);
        $this->outsider = UserModel::factory()->create(['name' => 'Richard Roe', 'display_name' => 'Richard Roe']);

        $this->system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema', 'slug' => 'sistema', 'is_active' => true]);
    }

    // On the table's page

    /**
     * @return array<string, array{string, bool}>
     */
    public static function registrations(): array
    {
        return [
            'confirmed' => ['confirmed', true],
            'on the waiting list' => ['waiting_list', true],
            'pending' => ['pending', false],
            'cancelled' => ['cancelled', false],
            'rejected' => ['rejected', false],
        ];
    }

    #[DataProvider('registrations')]
    public function test_only_confirmed_and_waiting_registrations_read_it_on_the_table_s_page(string $status, bool $sees): void
    {
        $table = $this->table();
        $this->registration($table, $this->player, $status);

        $this->actingAs($this->player)
            ->get("/mesas/{$table->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('participantInformation', $sees ? ParticipantInformation::lines(self::TEXT) : [])
                ->where('participantInformationEditUrl', null));
    }

    public function test_visitors_and_other_members_never_get_the_text(): void
    {
        $table = $this->table();

        $this->get("/mesas/{$table->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', [])->where('participantInformationEditUrl', null));

        $response = $this->actingAs($this->outsider)->get("/mesas/{$table->slug}");
        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', [])->where('participantInformationEditUrl', null));
        $this->assertStringNotContainsString('Trae tu hoja impresa', (string) $response->getContent());
    }

    public function test_the_author_and_the_directors_read_it_and_get_the_link_to_change_it(): void
    {
        $table = $this->table();

        foreach ([$this->author, $this->director] as $organizer) {
            $this->actingAs($organizer)
                ->get("/mesas/{$table->slug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('participantInformation', ParticipantInformation::lines(self::TEXT))
                    ->where('participantInformationEditUrl', route('gametables.participant-information.edit', $table->id)));
        }
    }

    public function test_a_session_shows_its_campaign_s_text_to_its_people_and_offers_no_link(): void
    {
        $campaign = $this->campaign();
        $session = $this->table(['campaign_id' => $campaign->id, 'table_type' => 'campaign_session', 'participant_information' => 'Texto propio de la sesión']);
        $this->registration($session, $this->player, 'confirmed');
        $member = UserModel::factory()->create();
        DB::table('gametables_campaign_players')->insert(['campaign_id' => $campaign->id, 'user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([$this->player, $member, $this->director] as $user) {
            $this->actingAs($user)
                ->get("/mesas/{$session->slug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('participantInformation', ParticipantInformation::lines('Información de la campaña'))
                    ->where('participantInformationEditUrl', null));
        }

        $this->actingAs($this->outsider)
            ->get("/mesas/{$session->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', []));
    }

    // On the campaign's page

    public function test_only_the_roster_and_the_direction_read_it_on_the_campaign_s_page(): void
    {
        $campaign = $this->campaign();
        DB::table('gametables_campaign_players')->insert(['campaign_id' => $campaign->id, 'user_id' => $this->player->id, 'created_at' => now(), 'updated_at' => now()]);
        $lines = ParticipantInformation::lines('Información de la campaña');

        $this->actingAs($this->player)
            ->get("/campanas/{$campaign->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', $lines)->where('participantInformationEditUrl', null));

        $this->actingAs($this->director)
            ->get("/campanas/{$campaign->slug}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('participantInformation', $lines)
                ->where('participantInformationEditUrl', route('campaigns.participant-information.edit', $campaign->id)));

        $this->actingAs($this->outsider)
            ->get("/campanas/{$campaign->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', [])->where('participantInformationEditUrl', null));

        auth()->logout();
        $this->get("/campanas/{$campaign->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', []));
    }

    // Changing it from the site

    public function test_the_author_changes_it_on_a_published_table_without_sending_it_back_to_review(): void
    {
        $table = $this->table(['frontend_creation_status' => FrontendCreationStatus::Approved->value]);
        $log = Log::spy();

        $this->actingAs($this->author)
            ->get(route('gametables.participant-information.edit', $table->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GameTables/ParticipantInformation', shouldExist: false)
                ->where('record', ['kind' => 'table', 'title' => 'La cripta olvidada'])
                ->where('editor.text', self::TEXT)
                ->where('editor.maxLength', ParticipantInformation::MAX_LENGTH)
                ->where('editor.url', route('gametables.participant-information.update', $table->id))
                ->where('backUrl', route('gametables.show', $table->slug)));

        $this->actingAs($this->author)
            ->put(route('gametables.participant-information.update', $table->slug), ['participant_information' => 'Nuevo texto'])
            ->assertRedirect(route('gametables.participant-information.edit', $table->id))
            ->assertSessionHas('success');

        $table->refresh();
        $this->assertSame('Nuevo texto', $table->participant_information);
        $this->assertTrue((bool) $table->is_published);
        $this->assertSame(FrontendCreationStatus::Approved, $table->frontend_creation_status);
        $this->assertSame('La cripta olvidada', $table->title);

        $log->shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Participant information changed'
            && $context === ['actor_id' => $this->author->id, 'game_table_id' => $table->id]);
    }

    public function test_a_director_changes_it_while_the_table_is_in_review(): void
    {
        $table = $this->table(['is_published' => false, 'frontend_creation_status' => FrontendCreationStatus::PendingReview->value]);

        $this->actingAs($this->director)
            ->put(route('gametables.participant-information.update', $table->id), ['participant_information' => 'En revisión también'])
            ->assertRedirect();

        $table->refresh();
        $this->assertSame('En revisión también', $table->participant_information);
        $this->assertSame(FrontendCreationStatus::PendingReview, $table->frontend_creation_status);
        $this->assertFalse((bool) $table->is_published);
    }

    public function test_the_back_link_of_an_unpublished_table_leads_to_my_tables(): void
    {
        $table = $this->table(['is_published' => false, 'frontend_creation_status' => FrontendCreationStatus::Draft->value]);

        $this->actingAs($this->author)
            ->get(route('gametables.participant-information.edit', $table->id))
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', route('gametables.my-tables')));
    }

    public function test_nobody_else_changes_it_and_the_text_is_never_read_for_them(): void
    {
        $table = $this->table();
        $this->registration($table, $this->player, 'confirmed');

        foreach ([$this->player, $this->outsider] as $user) {
            $this->actingAs($user)->get(route('gametables.participant-information.edit', $table->id))->assertForbidden();
            // Refused before validating: an invalid text gets the same answer
            $this->actingAs($user)
                ->put(route('gametables.participant-information.update', $table->id), ['participant_information' => str_repeat('a', ParticipantInformation::MAX_LENGTH + 1)])
                ->assertForbidden();
        }

        auth()->logout();
        $this->put(route('gametables.participant-information.update', $table->id), ['participant_information' => 'x'])->assertRedirect(route('login'));

        $this->assertSame(self::TEXT, $table->refresh()->participant_information);
    }

    public function test_a_session_has_none_of_its_own_to_change(): void
    {
        $session = $this->table(['campaign_id' => $this->campaign()->id, 'table_type' => 'campaign_session']);

        $this->actingAs($this->director)
            ->put(route('gametables.participant-information.update', $session->id), ['participant_information' => 'x'])
            ->assertForbidden();
    }

    public function test_an_unknown_table_or_campaign_is_not_found(): void
    {
        $this->actingAs($this->author)->get(route('gametables.participant-information.edit', 'no-existe'))->assertNotFound();
        $this->actingAs($this->author)->get(route('campaigns.participant-information.edit', (string) Str::uuid()))->assertNotFound();
    }

    public function test_the_length_counts_code_points_and_a_line_break_once(): void
    {
        $table = $this->table();
        $maximum = str_repeat("ñ\r\n", intdiv(ParticipantInformation::MAX_LENGTH, 2));

        $this->actingAs($this->author)
            ->put(route('gametables.participant-information.update', $table->id), ['participant_information' => $maximum])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->author)
            ->put(route('gametables.participant-information.update', $table->id), ['participant_information' => str_repeat('a', ParticipantInformation::MAX_LENGTH + 1)])
            ->assertSessionHasErrors('participant_information');
    }

    public function test_a_text_with_nothing_to_show_is_stored_as_none(): void
    {
        $table = $this->table();

        $this->actingAs($this->author)
            ->put(route('gametables.participant-information.update', $table->id), ['participant_information' => " \n\u{00A0}"])
            ->assertSessionHasNoErrors();

        $this->assertNull($table->refresh()->participant_information);
    }

    public function test_the_direction_changes_a_campaign_s_and_nobody_else(): void
    {
        $campaign = $this->campaign();
        $log = Log::spy();

        $this->actingAs($this->outsider)
            ->put(route('campaigns.participant-information.update', $campaign->id), ['participant_information' => 'x'])
            ->assertForbidden();

        $this->actingAs($this->director)
            ->get(route('campaigns.participant-information.edit', $campaign->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('record', ['kind' => 'campaign', 'title' => 'Crónicas del norte'])
                ->where('backUrl', route('campaigns.show', $campaign->slug)));

        $this->actingAs($this->director)
            ->put(route('campaigns.participant-information.update', $campaign->id), ['participant_information' => 'Nueva información de campaña'])
            ->assertRedirect(route('campaigns.participant-information.edit', $campaign->id));

        $campaign->refresh();
        $this->assertSame('Nueva información de campaña', $campaign->participant_information);
        $this->assertTrue((bool) $campaign->is_published);
        $log->shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Participant information changed'
            && $context === ['actor_id' => $this->director->id, 'campaign_id' => $campaign->id]);
    }

    public function test_creating_a_record_with_text_is_logged_too(): void
    {
        $log = Log::spy();

        $table = $this->table();

        $log->shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'Participant information changed'
            && $context === ['actor_id' => null, 'game_table_id' => $table->id]);
    }

    public function test_a_request_without_the_field_never_wipes_the_text(): void
    {
        $table = $this->table();

        $this->actingAs($this->author)
            ->put(route('gametables.participant-information.update', $table->id), [])
            ->assertSessionHasErrors('participant_information');

        $this->assertSame(self::TEXT, $table->refresh()->participant_information);
    }

    public function test_the_creator_of_a_table_made_in_the_panel_is_not_its_author_here(): void
    {
        $table = $this->table(['frontend_creation_status' => null]);

        $this->actingAs($this->author)->get(route('gametables.participant-information.edit', $table->id))->assertForbidden();
        $this->actingAs($this->author)
            ->get("/mesas/{$table->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformation', [])->where('participantInformationEditUrl', null));
        // Its directors still change it
        $this->actingAs($this->director)->get(route('gametables.participant-information.edit', $table->id))->assertOk();
    }

    public function test_my_tables_offers_the_link_only_where_the_person_may_change_it(): void
    {
        $own = $this->table(['title' => 'Mía', 'created_by' => $this->outsider->id, 'frontend_creation_status' => FrontendCreationStatus::Approved->value]);
        $panel = $this->table(['title' => 'Del panel', 'created_by' => $this->outsider->id, 'frontend_creation_status' => null]);

        $this->actingAs($this->outsider)
            ->get(route('gametables.my-tables'))
            ->assertInertia(function (Assert $page) use ($own, $panel): void {
                /** @var list<array{id: string, edits_participant_information: bool}> $rows */
                $rows = $page->toArray()['props']['published'];
                $flags = array_column($rows, 'edits_participant_information', 'id');
                ksort($flags);
                $expected = [$own->id => true, $panel->id => false];
                ksort($expected);

                $this->assertSame($expected, $flags);
            });
    }

    public function test_pages_carrying_the_text_are_never_cached(): void
    {
        $table = $this->table();
        $this->registration($table, $this->player, 'confirmed');

        $this->actingAs($this->author)
            ->get(route('gametables.participant-information.edit', $table->id))
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->player)
            ->get("/mesas/{$table->slug}")
            ->assertHeader('Cache-Control', 'no-store, private');

        $campaign = $this->campaign();
        $this->actingAs($this->director)
            ->get("/campanas/{$campaign->slug}")
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->director)
            ->get(route('campaigns.participant-information.edit', $campaign->id))
            ->assertHeader('Cache-Control', 'no-store, private');

        // Without the lines, the page keeps the site's usual headers
        $this->assertStringNotContainsString('no-store', (string) $this->actingAs($this->outsider)->get("/mesas/{$table->slug}")->headers->get('Cache-Control'));
    }

    public function test_nothing_is_logged_while_impersonating(): void
    {
        $table = $this->table();
        $this->mock(ImpersonationContextInterface::class, static function ($mock): void {
            $mock->shouldReceive('isActive')->andReturn(true);
        });
        $log = Log::spy();

        $table->update(['participant_information' => 'Simulado']);

        $log->shouldNotHaveReceived('info', ['Participant information changed', Mockery::any()]);
    }

    public function test_other_saves_of_the_table_keep_the_text(): void
    {
        $table = $this->table();

        $table->update(['title' => 'Otro título']);
        $repository = $this->app->make(GameTableRepositoryInterface::class);
        $entity = $repository->find(new GameTableId($table->id));
        $this->assertNotNull($entity);
        $repository->save($entity);

        $this->assertSame(self::TEXT, $table->refresh()->participant_information);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function table(array $attributes = []): GameTableModel
    {
        $table = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->author->id,
            'title' => 'La cripta olvidada',
            'slug' => 'la-cripta-olvidada-'.Str::lower(Str::random(6)),
            'starts_at' => CarbonImmutable::parse('2026-11-09 18:00:00', 'Europe/Madrid'),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'status' => 'scheduled',
            'min_players' => 1,
            'max_players' => 3,
            'max_spectators' => 0,
            'language' => 'es',
            'registration_type' => 'everyone',
            'auto_confirm' => false,
            'is_published' => true,
            'frontend_creation_status' => FrontendCreationStatus::Approved->value,
            'participant_information' => self::TEXT,
            ...$attributes,
        ]);
        $table->gameMasters()->attach($this->gameMaster($this->director)->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 1]);

        return $table;
    }

    private function campaign(): CampaignModel
    {
        $campaign = CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->system->id,
            'created_by' => $this->author->id,
            'title' => 'Crónicas del norte',
            'slug' => 'cronicas-del-norte',
            'frequency' => 'weekly',
            'status' => 'recruiting',
            'max_players' => 5,
            'is_published' => true,
            'participant_information' => 'Información de la campaña',
        ]);
        $campaign->gameMasters()->attach($this->gameMaster($this->director)->id, ['sort_order' => 1]);

        return $campaign;
    }

    private function gameMaster(UserModel $user): GameMasterModel
    {
        return GameMasterModel::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'first_name' => 'GM',
            'role' => GameMasterRole::Main,
            'notify_by_email' => true,
            'is_name_public' => true,
        ]);
    }

    private function registration(GameTableModel $table, UserModel $user, string $status): void
    {
        ParticipantModel::create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $table->id,
            'user_id' => $user->id,
            'role' => 'player',
            'status' => $status,
            'confirmed_at' => $status === 'confirmed' ? now() : null,
        ]);
    }

    public function test_a_page_opened_before_the_text_was_emptied_does_not_bring_it_back(): void
    {
        $table = $this->table(['participant_information' => null]);
        $campaign = $this->campaign();
        $campaign->update(['participant_information' => null]);

        foreach ([[$table, 'gametables.participant-information.update'], [$campaign, 'campaigns.participant-information.update']] as [$record, $route]) {
            $url = route($route, $record->id);
            $this->actingAs($this->director)->put($url, ['participant_information' => self::TEXT, 'loaded' => self::TEXT])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertNull($record->refresh()->participant_information);

            $this->actingAs($this->director)->put($url, ['participant_information' => 'Lo escribo yo', 'loaded' => self::TEXT])->assertSessionHasNoErrors();
            $this->assertSame('Lo escribo yo', $record->refresh()->participant_information);

            $this->actingAs($this->director)->put($url, ['participant_information' => '', 'loaded' => 'Lo escribo yo'])->assertSessionHasNoErrors();
            $this->assertNull($record->refresh()->participant_information);
        }
    }

    public function test_played_online_whoever_would_read_it_is_told_there_is_none(): void
    {
        $table = $this->table(['participant_information' => null, 'table_format' => 'online', 'online_url' => null]);
        $this->registration($table, $this->player, 'confirmed');
        $campaign = $this->campaign();
        $campaign->update(['participant_information' => null, 'table_format' => 'online', 'online_url' => null]);
        DB::table('gametables_campaign_players')->insert(['campaign_id' => $campaign->id, 'user_id' => $this->player->id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([[$this->player, true], [$this->director, true], [$this->outsider, false]] as [$user, $told]) {
            $this->actingAs($user)->get("/mesas/{$table->slug}")->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('participantInformation', [])->where('participantInformationMissing', $told));
            $this->actingAs($user)->get("/campanas/{$campaign->slug}")->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('participantInformationMissing', $told)->where('campaign.onlineUrlMissing', $told)->where('campaign.onlineUrl', null));
        }

        // In person there is a place to go to, and with a text or a link there is nothing missing
        $table->update(['table_format' => 'in_person', 'location' => 'Local']);
        $campaign->update(['participant_information' => self::TEXT, 'online_url' => 'https://example.org/sala']);
        $this->actingAs($this->player)->get("/mesas/{$table->slug}")->assertInertia(fn (Assert $page) => $page->where('participantInformationMissing', false));
        $this->actingAs($this->player)->get("/campanas/{$campaign->slug}")
            ->assertInertia(fn (Assert $page) => $page->where('participantInformationMissing', false)->where('campaign.onlineUrlMissing', false));
    }
}
