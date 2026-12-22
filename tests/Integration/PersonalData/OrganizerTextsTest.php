<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\GameTables\Infrastructure\Calendar\GameTableCalendarSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\PastGuestAnonymizer;
use Modules\GameTables\Infrastructure\PersonalData\Sources\CreationsPersonalDataSource;
use Modules\GameTables\Infrastructure\PersonalData\Sources\DirectorsPersonalDataSource;
use Modules\GameTables\Notifications\TableReminderNotification;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The information for participants and the link to play online go with the data of whoever created a
 * table or campaign, or directed it with nobody else; the rest of it stays as content of the site.
 */
final class OrganizerTextsTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private const array TEXTS = [
        'table_format' => 'online',
        'location' => 'Club de rol',
        'online_url' => 'https://example.test/sala-de-ana',
        'participant_information' => 'Mi móvil es el 600 000 000',
    ];

    private UserModel $person;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
        $this->person = UserModel::factory()->create(['email' => 'ana@example.test']);
    }

    public function test_what_the_person_created_loses_them_even_with_another_director_and_still_to_be_played(): void
    {
        $other = $this->makeDirector(['user_id' => UserModel::factory()->create()->id]);
        $table = $this->makeTable([...self::TEXTS, 'created_by' => $this->person->id, 'synopsis' => 'Una torre', 'notes' => 'Traed dados', 'custom_warnings' => ['Arañas gigantes']]);
        $campaign = $this->makeCampaign([...self::TEXTS, 'created_by' => $this->person->id, 'description' => 'Un reino', 'schedule_notes' => 'Los jueves']);
        $this->directTable($other, $table);
        $this->directCampaign($other, $campaign);

        $this->eraseAccount();

        $this->assertEmptied($table, $campaign);
        $this->assertSame(['Una torre', 'Traed dados', 'Club de rol'], [$table->synopsis, $table->notes, $table->location]);
        $this->assertSame(['Un reino', 'Los jueves', 'Club de rol'], [$campaign->description, $campaign->schedule_notes, $campaign->location]);
        $this->assertSame(['Arañas gigantes'], $table->custom_warnings);
        $this->assertTrue($table->is_published);
    }

    public function test_what_the_person_directed_alone_without_having_created_it_loses_them(): void
    {
        $record = $this->makeDirector(['user_id' => $this->person->id]);
        $table = $this->makeTable(self::TEXTS);
        $campaign = $this->makeCampaign(self::TEXTS);
        $this->directTable($record, $table);
        $this->directCampaign($record, $campaign);
        // Directed through its campaign
        $session = $this->makeTable([...self::TEXTS, 'campaign_id' => $campaign->id]);

        $this->eraseAccount();

        $this->assertEmptied($table, $campaign, $session);
    }

    public function test_what_somebody_else_directs_too_is_not_touched_until_they_go_as_well(): void
    {
        $record = $this->makeDirector(['user_id' => $this->person->id]);
        $external = $this->makeDirector(['first_name' => 'Luis', 'email' => 'luis@example.test']);
        $table = $this->makeTable(self::TEXTS);
        $campaign = $this->makeCampaign(self::TEXTS);
        // The other one directs it through the campaign alone
        $session = $this->makeTable([...self::TEXTS, 'campaign_id' => $campaign->id]);
        foreach ([$record, $external] as $director) {
            $this->directTable($director, $table);
        }
        $this->directTable($record, $session);
        $this->directCampaign($external, $campaign);

        $this->eraseAccount();
        $this->assertKept($table, $campaign, $session);

        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('luis@example.test'));
        $this->assertEmptied($table, $campaign, $session);
    }

    public function test_a_campaign_s_director_left_out_of_a_session_does_not_count_as_somebody_else(): void
    {
        $record = $this->makeDirector(['user_id' => $this->person->id]);
        $left = $this->makeDirector(['first_name' => 'Luis', 'email' => 'luis@example.test']);
        $campaign = $this->makeCampaign(self::TEXTS);
        $this->directCampaign($left, $campaign);
        $session = $this->makeTable([...self::TEXTS, 'campaign_id' => $campaign->id]);
        $this->directTable($record, $session);
        $session->gameMasters()->attach($left->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 1]);

        $this->eraseAccount();

        $this->assertEmptied($session);
        $this->assertKept($campaign);
    }

    public function test_an_external_director_who_was_alone_takes_them_away_by_address_and_by_the_period(): void
    {
        $byAddress = $this->makeTable(self::TEXTS);
        $this->directTable($this->makeDirector(['first_name' => 'Ana', 'email' => 'ana@example.test']), $byAddress);
        $this->app->make(DirectorsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail('ana@example.test'));
        $this->assertEmptied($byAddress);

        $past = [...self::TEXTS, 'starts_at' => CarbonImmutable::parse('2026-01-10 18:00:00')];
        [$alone, $shared, $toCome] = [$this->makeTable($past), $this->makeTable($past), $this->makeTable(self::TEXTS)];
        $this->directTable($this->oldExternalDirector(), $alone);
        $this->directTable($this->oldExternalDirector(), $shared);
        $this->directTable($this->makeDirector(['user_id' => $this->person->id]), $shared);
        $this->directTable($this->oldExternalDirector(), $toCome);

        $this->app->make(PastGuestAnonymizer::class)->endedBefore(new DateTimeImmutable('2026-09-02 12:00:00'));

        $this->assertEmptied($alone);
        $this->assertKept($shared, $toCome);
    }

    public function test_nobody_is_told_and_the_last_change_stays(): void
    {
        $table = $this->makeTable([...self::TEXTS, 'created_by' => $this->person->id]);
        $campaign = $this->makeCampaign([...self::TEXTS, 'created_by' => $this->person->id]);
        $record = $this->makeDirector(['user_id' => $this->person->id]);
        $directed = $this->makeTable(self::TEXTS);
        $this->directTable($record, $directed);
        $player = UserModel::factory()->create();
        foreach ([$table, $directed] as $played) {
            $this->makeParticipant($played, ['user_id' => $player->id]);
        }
        foreach ([$table, $directed] as $changed) {
            GameTableModel::query()->whereKey($changed->id)->toBase()->update(['updated_at' => '2026-03-01 10:00:00']);
        }
        CampaignModel::query()->whereKey($campaign->id)->toBase()->update(['updated_at' => '2026-03-01 10:00:00']);
        $notices = DB::table('site_notifications')->count();
        Notification::fake();
        Queue::fake();
        Event::fake();

        $this->eraseAccount();

        $this->assertEmptied($table, $campaign, $directed);
        foreach ([$table, $campaign, $directed] as $record) {
            $this->assertSame('2026-03-01 10:00:00', $record->updated_at?->format('Y-m-d H:i:s'));
        }
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame([], array_filter(array_keys(Event::dispatchedEvents()), static fn (string $event): bool => str_starts_with($event, 'Modules\\')));
        $this->assertSame($notices, DB::table('site_notifications')->count());
    }

    public function test_the_mails_and_the_calendar_carry_neither_a_gap_nor_a_link(): void
    {
        $table = $this->makeTable([...self::TEXTS, 'location' => null, 'created_by' => $this->person->id]);
        // Queued before the erasure, built after it
        $reminder = new TableReminderNotification('Luis', $table->title, (string) $table->slug, '08/12/2026 18:00', null, 'token', $table->id);
        $this->assertStringContainsString('600 000 000', (string) $reminder->toMail(new AnonymousNotifiable)->render());

        $this->eraseAccount();

        $html = (string) $reminder->toMail(new AnonymousNotifiable)->render();
        foreach (['600 000 000', 'sala-de-ana', e(__('participant_information.title')), e(__('game-tables::emails.table_reminder.location')).':', 'href=""'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        $entries = $this->app->make(GameTableCalendarSource::class)->findByDateRange(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'));
        $this->assertCount(1, $entries);
        $this->assertStringNotContainsString('sala-de-ana', (string) json_encode($entries[0]));
        $this->assertSame('/mesas/'.$table->slug, $entries[0]->url);
    }

    private function eraseAccount(): void
    {
        $subject = PersonalDataSubject::forAccount((string) $this->person->id, 'ana@example.test');

        foreach ([DirectorsPersonalDataSource::class, CreationsPersonalDataSource::class] as $source) {
            $this->app->make($source)->eraseFor($subject);
        }
    }

    private function oldExternalDirector(): GameMasterModel
    {
        $director = $this->makeDirector(['first_name' => 'Eva']);
        GameMasterModel::query()->whereKey($director->id)->toBase()->update(['updated_at' => '2020-01-01 10:00:00']);

        return $director->refresh();
    }

    private function assertEmptied(GameTableModel|CampaignModel ...$records): void
    {
        foreach ($records as $record) {
            $record->refresh();
            $this->assertSame([null, null], [$record->online_url, $record->participant_information], $record->title);
        }
    }

    private function assertKept(GameTableModel|CampaignModel ...$records): void
    {
        foreach ($records as $record) {
            $record->refresh();
            $this->assertSame([self::TEXTS['online_url'], self::TEXTS['participant_information']], [$record->online_url, $record->participant_information], $record->title);
        }
    }
}
