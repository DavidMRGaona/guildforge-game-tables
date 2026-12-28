<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PeriodActivities;

use App\Application\PeriodActivities\Contracts\PeriodActivitySourceInterface;
use App\Application\PeriodActivities\DTOs\PeriodActivityDTO;
use App\Application\Services\UserServiceInterface;
use App\Domain\PeriodActivities\AttendanceBasis;
use App\Domain\PeriodActivities\PeriodActivityAccess;
use App\Domain\PeriodActivities\PeriodActivityKind;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Infrastructure\PeriodActivities\CampaignSessionPeriodActivitySource;
use Modules\GameTables\Infrastructure\PeriodActivities\TablePeriodActivitySource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Modules\GameTables\Tests\Support\ReadsPeriodActivities;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PeriodActivities\PeriodActivitySourceTestCase;

/**
 * Campaign sessions as activities of a period (core#1021): what they share with a table on its own is
 * checked in TablePeriodActivitySourceTest.
 */
final class CampaignSessionPeriodActivitySourceTest extends PeriodActivitySourceTestCase
{
    use BuildsTablesAndCampaigns;
    use ReadsPeriodActivities;

    protected ?string $moduleName = 'game-tables';

    protected function periodActivitySource(): PeriodActivitySourceInterface
    {
        return $this->app->make(CampaignSessionPeriodActivitySource::class);
    }

    /** Each of its own campaign, so that a query per campaign would show */
    protected function createPeriodActivity(DateTimeImmutable $startsAt): string
    {
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $this->account()->id]), $campaign);
        $session = $this->campaignSession($campaign, ['starts_at' => $startsAt]);
        $this->directTable($this->makeDirector(['first_name' => 'John']), $session);
        $this->makeParticipant($session, ['user_id' => $this->account()->id]);
        $this->makeParticipant($session, ['first_name' => 'Jane', 'email' => 'jane@example.test']);

        return $session->id;
    }

    protected function createUncountedPeriodActivity(DateTimeImmutable $startsAt): string
    {
        return $this->campaignSession($this->makeCampaign(), ['starts_at' => $startsAt, 'status' => 'cancelled'])->id;
    }

    public function test_each_session_is_an_activity_that_names_its_campaign(): void
    {
        $event = EventModel::factory()->create();
        $campaign = $this->makeCampaign(['title' => 'Crónicas del norte']);
        $first = $this->campaignSession($campaign, [
            'title' => 'Sesión 1',
            'starts_at' => $this->at('2026-05-09 17:00'),
            'location' => 'Centro cívico',
            'registration_type' => 'members_only',
            'event_id' => $event->id,
        ]);
        $second = $this->campaignSession($campaign, ['title' => 'Sesión 2', 'starts_at' => $this->at('2026-05-16 17:00'), 'table_format' => 'online']);

        [$one, $two] = $this->periodActivitySource()->activities($this->year());

        $this->assertSame('game-tables.campaign_session', $this->periodActivitySource()->type());
        $this->assertSame([$first->id, $second->id], [$one->id, $two->id]);
        $this->assertSame([PeriodActivityKind::CampaignSession, PeriodActivityKind::CampaignSession], [$one->kind, $two->kind]);
        $this->assertSame(['Sesión 1', 'Sesión 2'], [$one->title, $two->title]);
        foreach ([$one, $two] as $activity) {
            $this->assertSame([$campaign->id, 'Crónicas del norte'], [$activity->campaign?->id, $activity->campaign?->title]);
            $this->assertSame('Sistema de prueba', $activity->gameSystem?->name);
            $this->assertNull($activity->price);
        }
        $this->assertSame($this->at('2026-05-09 21:00')->getTimestamp(), $one->endsAt?->getTimestamp());
        $this->assertSame(['Centro cívico', 'En línea'], [$one->place, $two->place]);
        $this->assertSame([PeriodActivityAccess::MembersOnly, PeriodActivityAccess::Open], [$one->access, $two->access]);
        $this->assertSame([(string) $event->id, null], [$one->eventId, $two->eventId]);
    }

    public function test_a_table_on_its_own_is_not_a_session(): void
    {
        $this->makeTable(['starts_at' => $this->at('2026-05-16 17:00')]);

        $this->assertSame([], $this->periodActivitySource()->activities($this->year()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function neverHeld(): iterable
    {
        yield 'a draft' => [['status' => 'draft']];
        yield 'not published' => [['is_published' => false]];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('neverHeld')]
    public function test_what_the_site_does_not_list_is_not_an_activity(array $attributes): void
    {
        $this->campaignSession($this->makeCampaign(), $attributes);

        $this->assertSame([], $this->periodActivitySource()->activities($this->year()));
    }

    /** Its own page shows the session, and nobody can know that the campaign exists */
    public function test_a_session_of_a_campaign_not_published_never_names_it(): void
    {
        $director = $this->account();
        $campaign = $this->makeCampaign(['title' => 'Campaña secreta', 'is_published' => false]);
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $campaign);
        $session = $this->campaignSession($campaign);

        $activity = $this->only();

        $this->assertSame($session->id, $activity->id);
        $this->assertSame(PeriodActivityKind::CampaignSession, $activity->kind);
        $this->assertNull($activity->campaign);
        $this->assertPeople([$director], 0, $activity->volunteers);
    }

    public function test_a_published_campaign_is_named_even_if_it_was_cancelled_later(): void
    {
        $this->campaignSession($this->makeCampaign(['title' => 'Crónicas del norte', 'status' => 'cancelled']));

        $this->assertSame('Crónicas del norte', $this->only()->campaign?->title);
    }

    public function test_whoever_directs_the_campaign_runs_its_sessions_unless_they_are_left_out(): void
    {
        [$inherited, $hidden, $own, $excluded] = [$this->account(), $this->account(), $this->account(), $this->account()];
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $inherited->id]), $campaign);
        $this->directCampaign($this->makeDirector(['user_id' => $hidden->id, 'is_name_public' => false]), $campaign);
        $this->directCampaign($this->makeDirector(['first_name' => 'John']), $campaign);
        $leftOut = $this->makeDirector(['user_id' => $excluded->id]);
        $this->directCampaign($leftOut, $campaign);
        $session = $this->campaignSession($campaign);
        $this->directTable($this->makeDirector(['user_id' => $own->id]), $session);
        $session->gameMasters()->attach($leftOut->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 1]);

        $this->assertPeople([$inherited, $hidden, $own], 1, $this->only()->volunteers);
    }

    /** Neither on the session nor on its campaign: never a 0, which a report would tell as a fact */
    public function test_who_ran_a_session_with_no_director_written_down_is_not_known(): void
    {
        $this->makeParticipant($this->campaignSession($this->makeCampaign(), ['status' => 'completed']), ['user_id' => $this->account()->id]);

        $this->assertNull($this->only()->volunteers);
        $activity = $this->onlyReadByTheCore();
        $this->assertNull($activity->volunteers);
        $this->assertSame(1, $activity->attendance->people?->count());
    }

    /** Leaving the campaign's director out tells who did not run that session, never that nobody did */
    public function test_who_ran_a_session_is_not_known_when_everybody_who_directs_the_campaign_is_left_out(): void
    {
        $director = $this->makeDirector(['user_id' => $this->account()->id]);
        $campaign = $this->makeCampaign();
        $this->directCampaign($director, $campaign);
        $withoutThem = $this->campaignSession($campaign, ['starts_at' => $this->at('2026-05-16 10:00')]);
        $this->campaignSession($campaign, ['starts_at' => $this->at('2026-05-16 17:00')]);
        $withoutThem->gameMasters()->attach($director->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 0]);

        [$leftOut, $inherited] = $this->periodActivitySource()->activities($this->year());

        $this->assertNull($leftOut->volunteers);
        $this->assertSame(1, $inherited->volunteers?->count());
    }

    /** Main director of the campaign and co-director of the session, say */
    public function test_a_deleted_account_that_ran_the_campaign_and_the_session_volunteers_once(): void
    {
        $account = $this->account();
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $account->id]), $campaign);
        $this->directTable($this->makeDirector(['user_id' => $account->id, 'role' => 'co_gm']), $this->campaignSession($campaign));

        $account->forceDelete();

        $this->assertPeople([], 0, $this->only()->volunteers, unidentified: 1);
    }

    /** With their account whichever record says so; without one nobody reads the address that would tell (game-tables#450) */
    public function test_an_account_with_two_records_volunteers_once_and_never_attends_as_well(): void
    {
        $account = $this->account();
        $campaign = $this->makeCampaign();
        $session = $this->campaignSession($campaign, ['status' => 'completed']);
        $this->directCampaign($this->makeDirector(['user_id' => $account->id]), $campaign);
        $this->directTable($this->makeDirector(['user_id' => $account->id, 'role' => 'co_gm', 'is_name_public' => false]), $session);
        $this->makeParticipant($session, ['user_id' => $account->id]);

        $this->assertPeople([$account], 0, $this->only()->volunteers);
        $this->assertPeople([], 0, $this->only()->attendance->people);

        $this->directCampaign($this->makeDirector(['first_name' => 'John', 'email' => 'john@example.test']), $campaign);
        $this->directTable($this->makeDirector(['first_name' => 'John', 'email' => 'john@example.test', 'role' => 'co_gm']), $session);

        $this->assertPeople([$account], 2, $this->only()->volunteers);
    }

    /** Somebody left out of the direction of a session may well play it */
    public function test_only_who_runs_that_session_is_kept_from_attending_it(): void
    {
        [$director, $excluded, $player] = [$this->account(), $this->account(), $this->account()];
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $campaign);
        $leftOut = $this->makeDirector(['user_id' => $excluded->id]);
        $this->directCampaign($leftOut, $campaign);
        $session = $this->campaignSession($campaign, ['status' => 'completed']);
        $session->gameMasters()->attach($leftOut->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 1]);
        foreach ([$director, $excluded, $player] as $account) {
            $this->makeParticipant($session, ['user_id' => $account->id]);
        }

        $activity = $this->only();

        $this->assertPeople([$director], 0, $activity->volunteers);
        $this->assertPeople([$excluded, $player], 0, $activity->attendance->people);
    }

    /** What a report of a past year reads is the same whoever directs the campaign later (game-tables#417) */
    public function test_a_played_session_keeps_its_figures_when_the_campaign_changes_hands_or_goes(): void
    {
        [$before, $after] = [$this->account(), $this->account()];
        $campaign = $this->makeCampaign();
        $director = $this->makeDirector(['user_id' => $before->id]);
        $this->directCampaign($director, $campaign);
        $session = $this->campaignSession($campaign, ['status' => 'completed']);
        // Whoever directs it later played it
        $this->makeParticipant($session, ['user_id' => $after->id]);

        $this->app->make(GameMasterServiceInterface::class)->syncCampaignGameMasters($campaign->id, [['id' => $director->id, 'user_id' => $after->id, 'role' => 'main']]);

        $activity = $this->only();
        $this->assertPeople([$before], 0, $activity->volunteers);
        $this->assertPeople([$after], 0, $activity->attendance->people);

        $campaign->delete();
        $onItsOwn = $this->app->make(TablePeriodActivitySource::class)->activities($this->year());
        $this->assertSame([$session->id], array_column($onItsOwn, 'id'));
        $this->assertPeople([$before], 0, $onItsOwn[0]->volunteers);

        $before->forceDelete();
        $this->assertPeople([], 0, $this->app->make(TablePeriodActivitySource::class)->activities($this->year())[0]->volunteers, unidentified: 1);
    }

    public function test_each_session_counts_its_own_players(): void
    {
        [$ana, $luis] = [$this->account(), $this->account()];
        $campaign = $this->makeCampaign();
        $played = $this->campaignSession($campaign, ['starts_at' => $this->at('2026-05-09 17:00'), 'status' => 'completed']);
        $toCome = $this->campaignSession($campaign, ['starts_at' => $this->at('2026-05-16 17:00')]);
        $this->makeParticipant($played, ['user_id' => $ana->id]);
        $this->makeParticipant($played, ['user_id' => $luis->id, 'status' => 'no_show']);
        $this->makeParticipant($played, ['first_name' => 'Jane']);
        $this->makeParticipant($toCome, ['user_id' => $luis->id]);

        [$one, $two] = array_map(static fn (PeriodActivityDTO $activity) => $activity->attendance, $this->periodActivitySource()->activities($this->year()));

        $this->assertSame([AttendanceBasis::Actual, AttendanceBasis::ConfirmedRegistrations], [$one->basis, $two->basis]);
        $this->assertPeople([$ana], 1, $one->people);
        $this->assertPeople([$luis], 0, $two->people);
    }

    /** Through the core's reader, as a report gets it */
    public function test_the_figures_stay_when_accounts_are_deactivated_or_anonymized(): void
    {
        [$deactivated, $anonymized, $director] = [$this->account(), $this->account(), $this->account()];
        $campaign = $this->makeCampaign();
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $campaign);
        $session = $this->campaignSession($campaign, ['status' => 'completed']);
        $this->makeParticipant($session, ['user_id' => $deactivated->id]);
        $this->makeParticipant($session, ['user_id' => $anonymized->id]);

        $deactivated->delete();
        $this->app->make(UserServiceInterface::class)->anonymize((string) $anonymized->id);
        $this->app->make(UserServiceInterface::class)->anonymize((string) $director->id);

        $activity = $this->onlyReadByTheCore();
        $this->assertSame([(string) $deactivated->id], $activity->attendance->people?->userIds);
        $this->assertSame([2, 1], [$activity->attendance->people->count(), $activity->attendance->people->unidentified]);
        $this->assertSame([1, 1], [$activity->volunteers?->count(), $activity->volunteers?->unidentified]);
    }

    /** Nor those of whoever directs the campaign */
    public function test_no_name_nor_address_is_even_read(): void
    {
        $this->createPeriodActivity($this->at('2026-05-16 17:00'));

        $this->assertReadsNobodysData();
    }

    public function test_the_label_is_translated(): void
    {
        $this->assertSame('Sesiones de campaña', $this->periodActivitySource()->label());
        $this->app->setLocale('en');
        $this->assertSame('Campaign sessions', $this->periodActivitySource()->label());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function campaignSession(CampaignModel $campaign, array $attributes = []): GameTableModel
    {
        return $this->makeTable(['starts_at' => $this->at('2026-05-16 17:00'), 'campaign_id' => $campaign->id, 'table_type' => 'campaign_session', ...$attributes]);
    }

    private function account(): UserModel
    {
        return UserModel::factory()->create();
    }
}
