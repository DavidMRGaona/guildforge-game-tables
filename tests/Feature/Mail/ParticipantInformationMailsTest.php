<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Mail;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Notifications\CampaignSessionScheduledNotification;
use Modules\GameTables\Notifications\EditableMails\CampaignSessionScheduledEditableMail;
use Modules\GameTables\Notifications\EditableMails\ParticipantRejectedEditableMail;
use Modules\GameTables\Notifications\EditableMails\RegistrationEditableMail;
use Modules\GameTables\Notifications\EditableMails\TableCancelledEditableMail;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;
use Modules\GameTables\Notifications\ParticipantConfirmedNotification;
use Modules\GameTables\Notifications\ParticipantRejectedNotification;
use Modules\GameTables\Notifications\RegistrationConfirmation;
use Modules\GameTables\Notifications\TableCancelledNotification;
use Modules\GameTables\Notifications\TableReminderNotification;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Información para los inscritos» in the mails to people taking part (game-tables#376): read when
 * the mail is built, guests included; a campaign session carries its campaign's text.
 */
final class ParticipantInformationMailsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameSystemModel $gameSystem;

    private UserModel $author;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        app()->setLocale('es');

        $this->author = UserModel::factory()->create();
        $this->gameSystem = GameSystemModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sistema de prueba',
            'slug' => 'sistema-de-prueba',
            'is_active' => true,
        ]);
    }

    public function test_every_mail_to_people_taking_part_carries_the_text_read_when_it_is_built(): void
    {
        $table = $this->table('Trae tus dados.');
        $notifications = [
            new RegistrationConfirmation('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null, 'player', ParticipantStatus::Confirmed),
            new GuestRegistrationConfirmation('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null, 'token', 'player', ParticipantStatus::WaitingList, 2),
            new ParticipantConfirmedNotification('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null),
            new TableReminderNotification('Ana', 'Mesa', 'mesa', '15/02/2026 18:00', null, 'token', $table->id),
            new WaitingListPromotionNotification('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null),
        ];

        // Changed after the mails were queued: the text in force when they are built goes out
        $table->update(['participant_information' => "La partida es en la sala 3.\nMás en https://example.org/sala"]);

        foreach ($notifications as $notification) {
            $mail = $notification->toMail(new AnonymousNotifiable);
            $html = (string) $mail->render();

            $this->assertStringContainsString(e(__('participant_information.title')), $html, $notification::class);
            $this->assertStringContainsString('La partida es en la sala 3.', $html, $notification::class);
            $this->assertStringContainsString('<a href="https://example.org/sala" rel="nofollow noopener"', $html, $notification::class);
            $this->assertStringNotContainsString('Trae tus dados.', $html, $notification::class);
            $this->assertStringContainsString("La partida es en la sala 3.\nMás en https://example.org/sala", $this->text($mail), $notification::class);
        }
    }

    public function test_a_registration_that_is_not_a_spot_yet_does_not_carry_it(): void
    {
        $table = $this->table('Solo para quien tiene plaza');
        $notifications = [
            new RegistrationConfirmation('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null, 'player', ParticipantStatus::Pending),
            new GuestRegistrationConfirmation('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null, 'token', 'player', ParticipantStatus::Pending),
            new WaitingListPromotionNotification('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null, confirmed: false),
        ];

        foreach ($notifications as $notification) {
            $this->assertStringNotContainsString('Solo para quien tiene plaza', (string) $notification->toMail(new AnonymousNotifiable)->render(), $notification::class);
        }
    }

    public function test_the_text_goes_before_the_association_s_and_after_the_table_s_data(): void
    {
        $table = $this->table('<b>Sala 3</b> *timbre*');

        $mail = (new ParticipantConfirmedNotification('Ana', $table->id, 'Mesa', '15/02/2026 18:00', 'Local'))->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertStringContainsString('&lt;b&gt;Sala 3&lt;/b&gt; *timbre*', $html);
        $this->assertLessThan(strpos($html, '&lt;b&gt;Sala 3'), strpos($html, 'Local'));
        $this->assertLessThan(strpos($html, e(__('game-tables::emails.confirmation.view_table'))), strpos($html, '&lt;b&gt;Sala 3'));
    }

    public function test_a_campaign_session_carries_its_campaign_s_text(): void
    {
        $campaign = $this->campaign('Canal de voz de la campaña: https://example.org/voz');
        $session = $this->table('Texto propio que no cuenta', campaignId: $campaign->id);

        $sessionMail = (string) (new CampaignSessionScheduledNotification('Ana', 'Campaña', $session->id, 'Sesión 1', '15/02/2026 18:00', null, false, $campaign->id))
            ->toMail(new AnonymousNotifiable)->render();
        $reminder = (string) (new TableReminderNotification('Ana', 'Sesión 1', 'sesion-1', '15/02/2026 18:00', null, null, $session->id))
            ->toMail(new AnonymousNotifiable)->render();

        foreach ([$sessionMail, $reminder] as $html) {
            $this->assertStringContainsString('Canal de voz de la campaña:', $html);
            $this->assertStringNotContainsString('Texto propio que no cuenta', $html);
        }
    }

    public function test_without_text_the_mail_has_no_block(): void
    {
        $table = $this->table(" \n\u{00A0}");

        $html = (string) (new ParticipantConfirmedNotification('Ana', $table->id, 'Mesa', '15/02/2026 18:00', null))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringNotContainsString(e(__('participant_information.title')), $html);
    }

    public function test_a_table_that_no_longer_exists_sends_the_mail_without_block(): void
    {
        $html = (string) (new ParticipantConfirmedNotification('Ana', (string) Str::uuid(), 'Mesa', '15/02/2026 18:00', null))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringContainsString(e(__('game-tables::emails.confirmation.outro')), $html);
        $this->assertStringNotContainsString(e(__('participant_information.title')), $html);
    }

    public function test_cancellation_and_rejection_never_carry_it(): void
    {
        $table = $this->table('Información privada de la mesa');

        $cancelled = (string) (new TableCancelledNotification('Ana', 'Mesa', '15/02/2026 18:00', null, $table->id))->toMail(new AnonymousNotifiable)->render();
        $rejected = (string) (new ParticipantRejectedNotification('Ana', 'Mesa', '15/02/2026 18:00', null, null, $table->id))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringNotContainsString('Información privada de la mesa', $cancelled);
        $this->assertStringNotContainsString('Información privada de la mesa', $rejected);
    }

    public function test_the_preview_shows_where_the_text_goes_with_a_sample(): void
    {
        $sample = e(explode("\n", __('game-tables::emails.editable.sample.participant_information'))[0]);

        $this->assertStringContainsString($sample, (string) $this->app->make(RegistrationEditableMail::class)->preview(null, 'guest')->render());
        $this->assertStringContainsString($sample, (string) $this->app->make(CampaignSessionScheduledEditableMail::class)->preview(null, 'seat')->render());
        $this->assertStringNotContainsString($sample, (string) $this->app->make(TableCancelledEditableMail::class)->preview(null, null)->render());
        $this->assertStringNotContainsString($sample, (string) $this->app->make(ParticipantRejectedEditableMail::class)->preview(null, null)->render());
    }

    private function table(?string $information, ?string $campaignId = null): GameTableModel
    {
        return GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'campaign_id' => $campaignId,
            'created_by' => $this->author->id,
            'title' => 'Mesa de prueba',
            'slug' => 'mesa-'.Str::random(8),
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => $campaignId === null ? 'one_shot' : 'campaign_session',
            'table_format' => 'in_person',
            'status' => 'scheduled',
            'min_players' => 1,
            'max_players' => 5,
            'language' => 'es',
            'registration_type' => 'everyone',
            'auto_confirm' => true,
            'is_published' => true,
            'participant_information' => $information,
        ]);
    }

    private function campaign(?string $information): CampaignModel
    {
        return CampaignModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $this->gameSystem->id,
            'created_by' => $this->author->id,
            'title' => 'Campaña de prueba',
            'slug' => 'campana-'.Str::random(8),
            'frequency' => 'weekly',
            'status' => 'recruiting',
            'max_players' => 5,
            'is_published' => true,
            'participant_information' => $information,
        ]);
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
