<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Privacy;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\GameTables\Application\Services\GameTableQueryServiceInterface;
use Modules\GameTables\Domain\Entities\CampaignInvitation;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Events\CampaignInvitationAccepted;
use Modules\GameTables\Domain\Events\CampaignInvitationSent;
use Modules\GameTables\Domain\Events\CampaignJoinRequested;
use Modules\GameTables\Domain\Events\CampaignRosterMemberLeft;
use Modules\GameTables\Domain\Events\ParticipantCancelled;
use Modules\GameTables\Domain\Events\ParticipantPromotedFromWaitingList;
use Modules\GameTables\Domain\Events\ParticipantRegistered;
use Modules\GameTables\Domain\Repositories\CampaignInvitationRepositoryInterface;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Domain\ValueObjects\CampaignInvitationId;
use Modules\GameTables\GameTablesServiceProvider;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Notifications\CampaignInvitationAcceptedNotification;
use Modules\GameTables\Notifications\CampaignInvitationNotification;
use Modules\GameTables\Notifications\CampaignJoinRequestReceivedNotification;
use Modules\GameTables\Notifications\CampaignPlayerLeftNotification;
use Modules\GameTables\Notifications\ParticipantCancelledNotification;
use Modules\GameTables\Notifications\ParticipantRegisteredNotification;
use Modules\GameTables\Notifications\WaitingListPromotionGmNotification;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The account name (`users.name`), usually the person's own full name, never leaves the team
 * (game-tables#437). Nobody here has a public name, everybody shows their name, and the whole of each
 * answer is read, not only what the page draws.
 */
final class AccountNameNeverShownTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    private const string UNNAMED = 'Participante sin nombre público';

    private const string DIRECTION = 'La dirección de la campaña';

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private UserModel $director;

    private UserModel $player;

    private GameTableModel $table;

    private CampaignModel $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
        app('router')->getRoutes()->refreshNameLookups();
        config()->set('modules.settings.game-tables', []);

        $this->director = UserModel::factory()->create(['name' => 'Directorareal Secretísima', 'display_name' => null, 'email' => 'director@example.com']);
        $this->player = UserModel::factory()->create(['name' => 'Jugadorareal Secretísima', 'display_name' => " \u{A0}", 'email' => 'player@example.com']);

        // As a table created on the website leaves it: the record keeps a copy of the account name
        $record = $this->makeDirector([
            'user_id' => $this->director->id, 'first_name' => 'Directorareal', 'last_name' => 'Secretísima', 'email' => 'director@example.com',
        ]);
        $this->table = $this->makeTable(['slug' => 'la-cripta', 'title' => 'La cripta', 'created_by' => $this->director->id, 'delegates_registrations' => true, 'auto_confirm' => false]);
        $this->directTable($record, $this->table);
        $this->campaign = $this->makeCampaign([
            'slug' => 'los-ecos', 'title' => 'Los ecos', 'created_by' => $this->director->id, 'frontend_creation_status' => 'approved',
            'accepts_new_players' => true, 'max_players' => 5, 'roster_access' => 'anyone',
        ]);
        $this->directCampaign($record, $this->campaign);
        $this->makeTable(['slug' => 'sesion-1', 'title' => 'Sesión 1', 'campaign_id' => $this->campaign->id, 'table_type' => 'campaign_session', 'created_by' => $this->director->id]);
        GameSystemModel::query()->update(['game_master_title' => 'Narrador']);
    }

    public function test_the_table_page_names_the_director_by_the_title(): void
    {
        $this->makeParticipant($this->table, ['user_id' => $this->player->id]);

        $response = $this->get('/mesas/la-cripta');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('table.gameMasters.0.displayName', '')
            ->where('table.gameMasters.0.isNamePublic', false)
            ->where('table.gameMasters.0.customTitle', 'Narrador')
            ->where('table.mainGameMasterName', 'Narrador'));
        $this->assertNamesNobody((string) $response->getContent());
    }

    public function test_the_campaign_page_and_its_sessions_name_the_director_by_the_title(): void
    {
        $response = $this->get('/campanas/los-ecos');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('campaign.gameMasters.0.displayName', '')
            ->where('campaign.gameMasters.0.isNamePublic', false)
            ->where('campaign.mainGameMasterName', 'Narrador')
            ->where('campaign.gameTables.0.mainGameMasterName', 'Narrador'));
        $this->assertNamesNobody((string) $response->getContent());
    }

    public function test_without_a_title_the_card_shows_the_role(): void
    {
        GameSystemModel::query()->update(['game_master_title' => '']);

        $this->get('/mesas')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('tables.data.0.mainGameMasterName', __('game-tables::messages.enums.gm_role.main')));
    }

    /** A deactivated account is no longer read with its record, which keeps a copy of the account name */
    public function test_the_record_of_a_deactivated_account_does_not_show_the_copy_it_keeps(): void
    {
        $this->director->forceFill(['display_name' => 'Ana'])->save();
        $this->director->delete();

        foreach (['/mesas', '/mesas/la-cripta', '/campanas', '/campanas/los-ecos'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $this->assertNamesNobody((string) $response->getContent());
        }
    }

    public function test_no_public_page_or_feed_carries_an_account_name(): void
    {
        $this->makeParticipant($this->table, ['user_id' => $this->player->id]);
        $this->app->make(CampaignRosterRepositoryInterface::class)->add(new CampaignId($this->campaign->id), (string) $this->player->id, new DateTimeImmutable);
        $urls = [
            '/mesas', '/mesas/calendario', '/mesas/la-cripta', '/mesas/sesion-1', '/campanas', '/campanas/los-ecos',
            '/calendario', '/calendario.ics', "/calendario/game-table/{$this->table->id}.ics",
        ];

        foreach ([null, $this->player] as $viewer) {
            foreach ($urls as $url) {
                $response = $viewer instanceof UserModel ? $this->actingAs($viewer)->get($url) : $this->get($url);
                $content = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();

                $response->assertOk();
                // The person signed in gets their own account name, in `auth.user` and nowhere else
                $this->assertStringNotContainsString('Directorareal', $content, $url);
                if (! $viewer instanceof UserModel) {
                    $this->assertNamesNobody($content);
                }
            }
        }
    }

    public function test_nothing_handed_to_the_calendar_the_search_the_announcements_or_the_surveys_carries_an_account_name(): void
    {
        $this->makeParticipant($this->table, ['user_id' => $this->player->id]);
        $provider = $this->app->getProvider(GameTablesServiceProvider::class);
        $this->assertInstanceOf(GameTablesServiceProvider::class, $provider);
        $read = [];

        foreach ($provider->registerCalendarSources() as $source) {
            $read[] = $this->app->make($source)->findByDateRange(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 month'));
        }

        foreach ($provider->registerSearchSources() as $source) {
            foreach ($this->app->make($source)->documents() as $document) {
                $read[] = $document;
            }
        }

        foreach ([$this->table->id, $this->campaign->id] as $id) {
            foreach ($provider->registerPublicationSources() as $source) {
                $read[] = $this->app->make($source)->find($id);
            }

            foreach ($provider->registerSurveySubjectSources() as $source) {
                $read[] = $this->app->make($source)->find($id);
            }
        }

        $read[] = $this->app->make($provider->registerSurveySubjectSources()[0])->audience($this->table->id);
        $read[] = $this->app->make(GameTableQueryServiceInterface::class)->findPublished($this->table->id);

        $this->assertGreaterThan(8, count(array_filter($read)));
        $this->assertNamesNobody(print_r($read, true));
    }

    public function test_the_direction_reads_a_formula_on_the_registrations_page_and_its_answers(): void
    {
        $row = $this->makeParticipant($this->table, ['user_id' => $this->player->id, 'status' => 'pending', 'confirmed_at' => null]);
        $page = "/mesas/mis-mesas/{$this->table->slug}/inscritos";

        $viewer = $this->namedCoDirector();
        $response = $this->actingAs($viewer)->get($page);

        $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.0.name', self::UNNAMED));
        $this->assertNamesNobody((string) $response->getContent());

        $this->actingAs($viewer)->post("{$page}/{$row->id}/aprobar")->assertRedirect();
        $this->assertSame('Has aprobado la inscripción de '.self::UNNAMED.'.', session('success'));
    }

    public function test_the_direction_reads_a_formula_on_the_roster_and_in_the_conversation(): void
    {
        $request = $this->joinRequest();
        $member = UserModel::factory()->create(['name' => 'Jugadorareal Otra', 'display_name' => null]);
        $this->app->make(CampaignRosterRepositoryInterface::class)->add(new CampaignId($this->campaign->id), (string) $member->id, new DateTimeImmutable);
        $this->invitation();

        $response = $this->actingAs($this->namedCoDirector())->get("/campanas/mis-campanas/{$this->campaign->id}/plantilla");

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('players.0.name', self::UNNAMED)
            ->where('requests.0.user_name', self::UNNAMED)
            ->where('invitations.0.inviter_name', self::DIRECTION));
        $this->assertNamesNobody((string) $response->getContent());

        $title = $this->app->make(JoinRequestConversationContext::class)->describe($request, (string) $this->director->id)?->title;
        $this->assertSame('Solicitud de '.self::UNNAMED.' a "Los ecos"', $title);
    }

    public function test_the_page_of_a_cancellation_link_names_nobody(): void
    {
        $token = Str::random(64);
        $this->makeParticipant($this->table, ['user_id' => $this->player->id, 'cancellation_token' => $token]);

        $response = $this->get("/mesas/cancelar/{$token}");

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('GameTables/CancelRegistration', shouldExist: false)
            ->where('participant.user_name', self::UNNAMED));
        $this->assertNamesNobody((string) $response->getContent());
    }

    public function test_the_invitation_names_the_direction_wherever_it_is_read(): void
    {
        $token = $this->invitation();

        $page = $this->get("/campanas/invitaciones/{$token}");
        $page->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('Campaigns/Invitation', shouldExist: false)
            ->where('invitation.inviter_name', self::DIRECTION));
        $this->assertNamesNobody((string) $page->getContent());

        // The core asks for a public name before any page of one's own
        $this->player->forceFill(['display_name' => 'Luis'])->save();
        $profile = $this->actingAs($this->player)->get('/perfil');
        $profile->assertOk();
        $this->assertStringContainsString('los-ecos', (string) $profile->getContent());
        $this->assertStringNotContainsString('Directorareal', (string) $profile->getContent());
    }

    public function test_the_mail_of_an_invitation_reads_naturally_without_a_name(): void
    {
        Notification::fake();
        $token = $this->invitation('nobody@example.com');
        $id = (string) DB::table('gametables_campaign_invitations')->value('id');

        event(new CampaignInvitationSent($id, $this->campaign->id, 'nobody@example.com', $token));

        Notification::assertSentOnDemand(CampaignInvitationNotification::class, function (CampaignInvitationNotification $notification): bool {
            $mail = $notification->toMail(new AnonymousNotifiable);
            $text = $this->textOf($mail);

            $this->assertSame('La dirección de la campaña te invita a la campaña "Los ecos"', $mail->subject);
            $this->assertStringContainsString('que la dirección de la campaña nos ha pedido enviarte', $text);
            $this->assertStringContainsString('tu email nos lo ha facilitado la dirección de la campaña.', $text);
            $this->assertNamesNobody($text);

            return true;
        });
    }

    public function test_the_mails_and_notices_to_the_direction_name_nobody(): void
    {
        Notification::fake();
        $row = $this->makeParticipant($this->table, ['user_id' => $this->player->id]);
        $playerId = (string) $this->player->id;

        event(new ParticipantRegistered($row->id, $this->table->id, $playerId, 'player', ParticipantStatus::Confirmed));
        event(new ParticipantCancelled($row->id, $this->table->id, $playerId, true));
        event(new ParticipantPromotedFromWaitingList($row->id, $this->table->id, $playerId, true));
        event(new CampaignJoinRequested($this->joinRequest(), $this->campaign->id, $playerId));
        event(new CampaignRosterMemberLeft($this->campaign->id, $playerId));
        event(new CampaignInvitationAccepted($this->campaign->id, $playerId));

        foreach ([
            ParticipantRegisteredNotification::class,
            ParticipantCancelledNotification::class,
            WaitingListPromotionGmNotification::class,
            CampaignJoinRequestReceivedNotification::class,
            CampaignPlayerLeftNotification::class,
            CampaignInvitationAcceptedNotification::class,
        ] as $type) {
            Notification::assertSentTo($this->director, $type, function (BaseNotification $notification) use ($type): bool {
                $this->assertTrue(method_exists($notification, 'toMail') && method_exists($notification, 'toSiteNotification'));
                $mail = $notification->toMail($this->director);
                $this->assertInstanceOf(MailMessage::class, $mail);
                $notice = $notification->toSiteNotification($this->director);
                $text = $mail->subject.' '.$this->textOf($mail).' '.($notice->title ?? '').' '.($notice->body ?? '');

                $this->assertStringContainsString(self::UNNAMED, $text, $type);
                $this->assertStringNotContainsString('Jugadorareal', $text, $type);
                // Nothing of the account name waits in the queue either
                $this->assertStringNotContainsString('Jugadorareal', serialize($notification), $type);

                return true;
            });
        }
    }

    /** The table's mailbox is an address written by hand, and so is the one of a director without an account */
    public function test_the_mails_to_addresses_written_by_hand_name_nobody(): void
    {
        Notification::fake();
        $this->table->update(['notification_email' => 'mailbox@example.com']);
        $this->directTable($this->makeDirector(['first_name' => 'Eva', 'email' => 'external@example.com', 'role' => 'co_gm']), $this->table);
        $row = $this->makeParticipant($this->table, ['user_id' => $this->player->id]);
        $playerId = (string) $this->player->id;

        event(new ParticipantRegistered($row->id, $this->table->id, $playerId, 'player', ParticipantStatus::Confirmed));
        event(new ParticipantCancelled($row->id, $this->table->id, $playerId, true));
        event(new ParticipantPromotedFromWaitingList($row->id, $this->table->id, $playerId, true));

        foreach ([ParticipantRegisteredNotification::class, ParticipantCancelledNotification::class, WaitingListPromotionGmNotification::class] as $type) {
            $addresses = [];
            Notification::assertSentOnDemand($type, function (ParticipantRegisteredNotification|ParticipantCancelledNotification|WaitingListPromotionGmNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$addresses, $type): bool {
                $addresses[] = $notifiable->routes['mail'];
                $mail = $notification->toMail($notifiable);
                $text = $mail->subject.' '.$this->textOf($mail);

                $this->assertStringContainsString(self::UNNAMED, $text, $type);
                $this->assertNamesNobody($text);

                return true;
            });
            $this->assertEqualsCanonicalizing(['mailbox@example.com', 'external@example.com'], $addresses, $type);
        }
    }

    /**
     * Whoever directs with the nameless director: the signed-in pages need a public name of one's own.
     */
    private function namedCoDirector(): UserModel
    {
        $account = UserModel::factory()->create(['name' => 'Ana Cuenta', 'display_name' => 'Ana']);
        $record = $this->makeDirector(['user_id' => $account->id, 'role' => 'co_gm']);
        $this->directTable($record, $this->table);
        $this->directCampaign($record, $this->campaign);

        return $account;
    }

    private function joinRequest(): string
    {
        $id = (string) Str::uuid();
        CampaignJoinRequestModel::query()->create(['id' => $id, 'campaign_id' => $this->campaign->id, 'user_id' => $this->player->id, 'status' => 'pending', 'message' => null]);

        return $id;
    }

    /**
     * A pending invitation stored before game-tables#437, with the account name in it.
     */
    private function invitation(string $email = 'player@example.com'): string
    {
        $token = Str::random(64);
        $this->app->make(CampaignInvitationRepositoryInterface::class)->save(new CampaignInvitation(
            id: CampaignInvitationId::generate(),
            campaignId: new CampaignId($this->campaign->id),
            email: $email,
            invitedBy: (string) $this->director->id,
            inviterName: 'Directorareal Secretísima',
            tokenHash: hash('sha256', $token),
            expiresAt: new DateTimeImmutable('+10 days'),
            sendCount: 1,
            lastSentAt: new DateTimeImmutable,
        ));

        return $token;
    }

    private function textOf(MailMessage $mail): string
    {
        $text = implode("\n", array_map(strval(...), [...$mail->introLines, ...$mail->outroLines]));

        // The Markdown escapes are not part of what is read
        return str_replace('\\', '', $text);
    }

    private function assertNamesNobody(string $content): void
    {
        foreach (['Directorareal', 'Jugadorareal', 'Secretísima', 'Secret\u00edsima'] as $piece) {
            $this->assertStringNotContainsString($piece, $content);
        }
    }
}
