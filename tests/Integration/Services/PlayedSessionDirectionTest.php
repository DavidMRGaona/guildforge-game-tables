<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Services;

use App\Application\Calendar\DTOs\CalendarEntryDTO;
use App\Application\Calendar\Services\PersonalCalendarServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Application\Services\NotificationRecipientResolverInterface;
use Modules\GameTables\Application\Services\ParticipantInformationServiceInterface;
use Modules\GameTables\Application\Services\ProfileActivityQueryInterface;
use Modules\GameTables\Application\Services\TableDirectionInterface;
use Modules\GameTables\Filament\Linking\Sources\GameTableLinkableRecordSource;
use Modules\GameTables\Infrastructure\Mail\GameTableMailSubjectTitleSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Surveys\CampaignSessionSurveySubjectSource;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A session already played keeps whoever directed it when its campaign changes hands (game-tables#417),
 * and being written on it gives nobody a say over it.
 */
final class PlayedSessionDirectionTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameMasterServiceInterface $service;

    private UserModel $ana;

    private UserModel $luis;

    private GameMasterModel $ofAna;

    private CampaignModel $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->service = $this->app->make(GameMasterServiceInterface::class);
        $this->ana = UserModel::factory()->create();
        $this->luis = UserModel::factory()->create();
        $this->ofAna = $this->makeDirector(['user_id' => $this->ana->id]);
        $this->campaign = $this->makeCampaign();
        $this->directCampaign($this->ofAna, $this->campaign);
    }

    public function test_a_new_director_runs_what_is_left_to_play_and_never_what_was_played(): void
    {
        $played = $this->played();
        $toCome = $this->sessionOf(['status' => 'scheduled']);
        $running = $this->sessionOf(['status' => 'in_progress']);

        $this->replaceAnaWithLuis();

        $this->assertDirectedBy([$this->ana], $played);
        $this->assertDirectedBy([$this->luis], $toCome);
        $this->assertDirectedBy([$this->luis], $running);
    }

    public function test_somebody_who_joins_the_direction_did_not_run_what_was_played(): void
    {
        $played = $this->played();

        $this->service->addToCampaign($this->campaign->id, ['user_id' => $this->luis->id, 'role' => 'co_gm'], 1);

        $this->assertDirectedBy([$this->ana], $played);
        $this->assertDirectedBy([$this->ana, $this->luis], $this->sessionOf(['status' => 'scheduled']));
    }

    public function test_leaving_the_direction_keeps_the_record_and_what_was_played(): void
    {
        $played = $this->played();

        $this->service->removeFromCampaign($this->campaign->id, $this->ofAna->id);

        $this->assertDirectedBy([$this->ana], $played);
        $this->assertNotNull($this->ofAna->fresh());
    }

    /** The panel sends the row of one person with another chosen on it */
    public function test_putting_somebody_else_on_the_row_of_a_director_is_a_change_of_direction(): void
    {
        $played = $this->played();
        $elsewhere = $this->makeTable();
        $this->directTable($this->ofAna, $elsewhere);

        $this->sync([$this->row($this->ofAna, ['user_id' => $this->luis->id])]);

        $this->assertDirectedBy([$this->ana], $played);
        $this->assertDirectedBy([$this->luis], $this->sessionOf(['status' => 'scheduled']));
        // The record is shared by everything Ana directs
        $this->assertSame((string) $this->ana->id, $this->ofAna->refresh()->user_id);
        $this->assertDirectedBy([$this->ana], $elsewhere);
    }

    public function test_putting_somebody_else_on_a_table_leaves_the_campaigns_of_the_first_alone(): void
    {
        $played = $this->played();
        $table = $this->makeTable();
        $this->directTable($this->ofAna, $table);

        $this->service->syncTableGameMasters($table->id, [$this->row($this->ofAna, ['user_id' => $this->luis->id])]);

        $this->assertDirectedBy([$this->luis], $table);
        $this->assertDirectedBy([$this->ana], $played);
        $this->assertSame([$this->ofAna->id], $this->campaign->gameMasters()->pluck('gametables_game_masters.id')->all());
    }

    public function test_an_external_director_is_corrected_everywhere_but_replaced_only_from_now_on(): void
    {
        $jane = $this->makeDirector(['first_name' => 'Jane', 'last_name' => 'Do', 'email' => 'jane@example.test']);
        $this->sync([$this->row($jane)]);
        $record = $this->campaign->gameMasters()->sole();
        $played = $this->played();

        $this->sync([$this->row($record, ['last_name' => 'Doe'])]);
        $this->assertSame(['Doe'], $this->lastNames($played));
        $this->assertFalse($played->refresh()->keeps_direction);

        $this->sync([$this->row($record->refresh(), ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test'])]);
        $this->assertSame(['Doe'], $this->lastNames($played));
        $this->assertSame(['Smith'], $this->lastNames($this->sessionOf(['status' => 'scheduled'])));
    }

    public function test_saving_the_same_direction_or_its_details_changes_nothing(): void
    {
        $played = $this->played();

        $this->sync([$this->row($this->ofAna, ['custom_title' => 'Narradora', 'is_name_public' => false])]);

        $this->assertFalse($played->refresh()->keeps_direction);
        $this->assertSame([], $played->gameMasters()->get()->all());
        $this->assertFalse($played->effective_game_masters->sole()->is_name_public);
    }

    public function test_the_correction_reaches_the_played_ones_that_still_follow_the_campaign(): void
    {
        $played = $this->played();

        $this->sync([['user_id' => $this->luis->id, 'role' => 'main']], alsoPlayed: true);

        $this->assertDirectedBy([$this->luis], $played);
        $this->assertFalse($played->refresh()->keeps_direction);
    }

    public function test_the_correction_never_touches_what_an_earlier_change_kept(): void
    {
        $marta = UserModel::factory()->create();
        $first = $this->played();
        $this->replaceAnaWithLuis();
        $second = $this->played();

        $this->sync([['user_id' => $marta->id, 'role' => 'main']], alsoPlayed: true);

        $this->assertDirectedBy([$this->ana], $first);
        $this->assertDirectedBy([$marta], $second);
    }

    public function test_each_session_keeps_who_directed_it_in_its_day(): void
    {
        $first = $this->played();
        $this->replaceAnaWithLuis();
        $second = $this->played();
        $this->sync([['user_id' => $this->ana->id, 'role' => 'main']]);
        $third = $this->played();

        $this->assertDirectedBy([$this->ana], $first);
        $this->assertDirectedBy([$this->luis], $second);
        $this->assertDirectedBy([$this->ana], $third);
    }

    public function test_a_session_whose_campaign_had_nobody_gets_nobody_later(): void
    {
        $this->service->removeFromCampaign($this->campaign->id, $this->ofAna->id);
        $played = $this->played();

        $this->service->addToCampaign($this->campaign->id, ['user_id' => $this->luis->id, 'role' => 'main']);

        $this->assertDirectedBy([], $played);
        $this->assertTrue($played->refresh()->keeps_direction);
    }

    public function test_whoever_was_left_out_stays_out_and_nobody_comes_twice(): void
    {
        $marta = UserModel::factory()->create();
        $ofLuis = $this->makeDirector(['user_id' => $this->luis->id, 'role' => 'co_gm']);
        $ofMarta = $this->makeDirector(['user_id' => $marta->id]);
        $this->directCampaign($ofLuis, $this->campaign);
        $played = $this->played();
        // Luis is left out, Ana is also written on the session itself, and so is Marta
        $this->service->excludeFromTable($played->id, $ofLuis->id);
        foreach ([$ofMarta, $this->ofAna] as $order => $own) {
            $played->gameMasters()->attach($own->id, ['source' => 'local', 'excluded' => false, 'sort_order' => $order]);
        }

        $this->sync([['user_id' => UserModel::factory()->create()->id, 'role' => 'main']]);

        $this->assertDirectedBy([$marta, $this->ana], $played);
        $this->assertTrue($this->service->isExcluded($played->id, $ofLuis->id));
        $this->service->includeInTable($played->id, $ofLuis->id);
        $this->assertDirectedBy([$marta, $this->ana, $this->luis], $played);
    }

    /** Excluded and brought back: the row stays, and never counted while the session inherited */
    public function test_somebody_brought_back_before_the_change_is_kept_too(): void
    {
        $played = $this->played();
        $this->service->excludeFromTable($played->id, $this->ofAna->id);
        $this->service->includeInTable($played->id, $this->ofAna->id);

        $this->replaceAnaWithLuis();

        $this->assertDirectedBy([$this->ana], $played);
    }

    public function test_the_order_of_the_campaign_is_kept_after_the_directors_of_the_session(): void
    {
        $ofLuis = $this->makeDirector(['user_id' => $this->luis->id]);
        $this->campaign->gameMasters()->attach($ofLuis->id, ['sort_order' => 1]);
        $played = $this->played();
        $own = $this->makeDirector(['first_name' => 'John']);
        $played->gameMasters()->attach($own->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 5]);

        $this->sync([]);

        $this->assertSame([$own->id, $this->ofAna->id, $ofLuis->id], $played->refresh()->effective_game_masters->modelKeys());
        $this->assertSame($own->id, $played->load('gameMasters', 'campaign.gameMasters')->loadedMainGameMaster()?->id);
    }

    public function test_deleting_the_campaign_keeps_who_directed_what_was_played(): void
    {
        $played = $this->played();
        $toCome = $this->sessionOf(['status' => 'scheduled']);

        $this->campaign->delete();

        $this->assertNull($played->refresh()->campaign_id);
        $this->assertDirectedBy([$this->ana], $played);
        $this->assertDirectedBy([], $toCome);
    }

    public function test_so_does_deleting_for_good_the_account_that_created_it(): void
    {
        $creator = UserModel::factory()->create();
        $this->campaign->update(['created_by' => $creator->id]);
        $played = $this->played();

        $creator->forceDelete();

        $this->assertNull($this->campaign->fresh());
        $this->assertDirectedBy([$this->ana], $played);
    }

    public function test_taking_a_played_session_out_of_its_campaign_keeps_who_directed_it(): void
    {
        $played = $this->played();

        $played->update(['campaign_id' => null]);

        $this->assertDirectedBy([$this->ana], $played);
    }

    public function test_a_played_session_moved_to_another_campaign_follows_it_unless_it_kept_its_own(): void
    {
        $other = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $this->luis->id]), $other);
        $following = $this->played();
        $following->update(['campaign_id' => $other->id]);
        $kept = $this->played();
        $this->service->removeFromCampaign($this->campaign->id, $this->ofAna->id);
        $kept->refresh()->update(['campaign_id' => $other->id]);

        $this->assertDirectedBy([$this->luis], $following);
        $this->assertDirectedBy([$this->ana], $kept);
    }

    /** The module never reopens one, but whatever does: only what a change wrote on it stays */
    public function test_opening_a_session_again_never_loses_what_a_change_wrote_on_it(): void
    {
        $kept = $this->played();
        $this->replaceAnaWithLuis();
        $following = $this->played();
        foreach ([$kept, $following] as $session) {
            $session->refresh()->update(['status' => 'scheduled']);
        }

        $this->sync([['user_id' => UserModel::factory()->create()->id, 'role' => 'main']]);

        $this->assertDirectedBy([$this->ana], $kept);
        $this->assertSame($this->campaign->gameMasters()->pluck('user_id')->all(), $following->refresh()->effective_game_masters->pluck('user_id')->all());
        $this->assertFalse($following->keeps_direction);

        $kept->update(['status' => 'completed']);
        $this->assertDirectedBy([$this->ana], $kept);
    }

    public function test_a_campaign_that_cannot_be_deleted_leaves_its_sessions_as_they_were(): void
    {
        $played = $this->played();
        CampaignModel::deleted(static fn () => throw new RuntimeException('No'));

        try {
            $this->campaign->delete();
            $this->fail('It was deleted');
        } catch (RuntimeException) {
            $this->assertTrue(CampaignModel::query()->whereKey($this->campaign->id)->exists());
        }

        $this->assertFalse($played->refresh()->keeps_direction);
        $this->assertSame([], $played->gameMasters()->get()->all());
    }

    public function test_nobody_leaves_a_record_behind_that_nothing_needs(): void
    {
        $jane = $this->makeDirector(['first_name' => 'Jane', 'email' => 'jane@example.test', 'phone' => '600000000']);
        $this->sync([$this->row($jane)]);
        $ofJane = $this->campaign->gameMasters()->sole();
        $jane->delete();

        $this->sync([$this->row($ofJane, ['user_id' => $this->luis->id, 'first_name' => null, 'email' => null, 'phone' => null])]);

        $this->assertNull($ofJane->fresh());
        $this->assertSame(0, GameMasterModel::query()->where('email', 'jane@example.test')->count());
    }

    /** It is one record wherever they are written: hiding it on any of their tables hides it on what they directed */
    public function test_whoever_only_was_there_still_hides_their_name(): void
    {
        $played = $this->played();
        $this->replaceAnaWithLuis();
        $this->assertTrue(GameTableModel::query()->whereKey($played->id)->directedBy((string) $this->ana->id, namePublic: true)->exists());

        $this->service->syncTableGameMasters($played->id, [['id' => $this->ofAna->id, 'is_name_public' => false]]);

        $this->assertFalse($played->refresh()->effective_game_masters->sole()->is_name_public);
        $this->assertFalse(GameTableModel::query()->whereKey($played->id)->directedBy((string) $this->ana->id, namePublic: true)->exists());
    }

    /** What the calendar and the profile give for it is what everybody sees: published ones alone */
    public function test_being_written_on_a_session_opens_no_door_to_one_nobody_sees(): void
    {
        $hidden = $this->played(['is_published' => false]);
        $this->replaceAnaWithLuis();
        $ana = (string) $this->ana->id;
        $range = [now()->subMonth()->toDateTimeImmutable(), now()->addMonth()->toDateTimeImmutable()];

        $this->assertDirectedBy([$this->ana], $hidden);
        $this->assertSame([], array_filter($this->app->make(PersonalCalendarServiceInterface::class)->entriesFor($ana, ...$range), static fn (CalendarEntryDTO $entry): bool => $entry->id === $hidden->id));
        $this->assertSame(0, $this->app->make(ProfileActivityQueryInterface::class)->countTablesRunBy($ana));
        $this->assertSame([], $this->app->make(GameTableMailSubjectTitleSource::class)->titles([$hidden->id], $this->ana));
        $this->assertSame([], array_column($this->app->make(GameTableLinkableRecordSource::class)->organizedBy($ana, 10), 'id'));
        $this->assertSame([], $this->app->make(FrontendCreationServiceInterface::class)->getMyTables($ana)['published']);
        $this->assertFalse($this->app->make(CampaignSessionSurveySubjectSource::class)->canManage($ana, $hidden->id));
        $this->assertNotContains($ana, $this->app->make(CampaignSessionSurveySubjectSource::class)->find($hidden->id)->organizerIds ?? []);
    }

    public function test_keeping_them_is_no_change_to_the_session(): void
    {
        $this->travelTo(now()->subDay());
        $played = $this->played();
        $before = $played->refresh()->updated_at;
        $this->travelBack();

        $this->replaceAnaWithLuis();

        $this->assertEquals($before, $played->refresh()->updated_at);
    }

    public function test_whoever_left_the_direction_has_no_say_over_what_they_directed(): void
    {
        $played = $this->played(['participant_information' => 'Trae dados']);
        $this->campaign->update(['participant_information' => 'Trae dados']);

        $this->replaceAnaWithLuis();

        $direction = $this->app->make(TableDirectionInterface::class);
        $this->assertSame([(string) $this->luis->id], $direction->directorUserIds($played->id));
        $this->assertFalse($direction->isDirector($played->id, (string) $this->ana->id));
        $this->assertSame([], $direction->tableIdsDirectedBy((string) $this->ana->id));
        $this->assertSame([$played->id], $direction->tableIdsDirectedBy((string) $this->luis->id));
        $this->assertFalse($this->app->make(ParticipantInformationServiceInterface::class)->seesForTable($played->id, (string) $this->ana->id));

        $recipients = $this->app->make(NotificationRecipientResolverInterface::class);
        foreach ([$recipients->getGameMasterRecipients($played->id), $recipients->getDirectorRecipients($played->id)] as $mailed) {
            $this->assertSame([$this->luis->email], array_column($mailed, 'email'));
        }
    }

    public function test_deleting_the_campaign_leaves_nobody_in_charge_of_its_sessions(): void
    {
        $played = $this->played(['delegates_registrations' => true]);

        $this->campaign->delete();

        $this->assertSame([], $this->app->make(TableDirectionInterface::class)->directorUserIds($played->id));
        $this->assertFalse($this->ana->can('manageRegistrations', $played->refresh()));
        $this->assertSame([], $this->app->make(NotificationRecipientResolverInterface::class)->getGameMasterRecipients($played->id));
    }

    private function replaceAnaWithLuis(): void
    {
        $this->sync([['user_id' => $this->luis->id, 'role' => 'main']]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function sync(array $rows, bool $alsoPlayed = false): void
    {
        $this->service->syncCampaignGameMasters($this->campaign->id, $rows, $alsoPlayed);
    }

    /**
     * What the form sends for a director's record.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function row(GameMasterModel $record, array $changes = []): array
    {
        return [
            ...$record->only(['id', 'user_id', 'first_name', 'last_name', 'email', 'phone', 'custom_title', 'notes', 'is_name_public', 'notify_by_email']),
            'role' => $record->role->value,
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function played(array $overrides = []): GameTableModel
    {
        return $this->sessionOf(['starts_at' => now()->subWeek(), 'status' => 'completed', ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function sessionOf(array $overrides): GameTableModel
    {
        return $this->makeTable(['campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session', ...$overrides]);
    }

    /**
     * @return array<int, string|null>
     */
    private function lastNames(GameTableModel $table): array
    {
        return $table->refresh()->effective_game_masters->pluck('last_name')->all();
    }

    /**
     * The three forms of the rule agree: read afresh, from the loaded relations and in SQL.
     *
     * @param  list<UserModel>  $accounts
     */
    private function assertDirectedBy(array $accounts, GameTableModel $table): void
    {
        $expected = array_map(static fn (UserModel $account): string => (string) $account->id, $accounts);
        $table = GameTableModel::query()->with(['gameMasters', 'campaign.gameMasters'])->findOrFail($table->id);
        $inSql = array_values(array_filter(
            UserModel::query()->pluck('id')->all(),
            static fn (string $id): bool => GameTableModel::query()->whereKey($table->id)->directedBy($id)->exists(),
        ));

        $this->assertSame($expected, $table->effective_game_masters->pluck('user_id')->all());
        $this->assertSame($expected, array_column($table->loadedEffectiveGameMasters(), 'user_id'));
        $this->assertEqualsCanonicalizing($expected, $inSql);
    }
}
