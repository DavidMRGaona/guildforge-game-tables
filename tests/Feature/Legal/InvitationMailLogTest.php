<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Legal;

use App\Application\Legal\Services\LegalMailNoticeRegistryInterface;
use App\Application\Legal\Services\RetentionLabelsInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use Illuminate\Notifications\AnonymousNotifiable;
use Modules\GameTables\GameTablesServiceProvider;
use Modules\GameTables\Infrastructure\Legal\GameTablesPolicyPieces;
use Modules\GameTables\Notifications\CampaignInvitationNotification;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;
use Throwable;

/**
 * Rejecting an invitation deletes it, never the entry the core's log of mails keeps of its sending: the mail
 * and the privacy policy say both (game-tables#448).
 */
final class InvitationMailLogTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private const string SETTING = 'legal_mail_notice:'.CampaignInvitationNotification::NOTICE_KEY;

    protected function setUp(): void
    {
        parent::setUp();

        app('router')->getRoutes()->refreshNameLookups();
        app()->setLocale('es');
    }

    public function test_the_mail_promises_to_delete_the_invitation_only(): void
    {
        $text = $this->mail();

        $this->assertStringContainsString('pulsa Rechazar: borraremos la invitación al momento.', $text);
        $this->assertStringContainsString('Conservación: guardamos la invitación hasta que la aceptes, la rechaces o caduque, como máximo 14 días.', $text);
        $this->assertStringContainsString('Derechos: puedes rechazar la invitación, y la borramos al instante.', $text);
        $this->assertStringNotContainsString('tu email al', $text);
    }

    public function test_the_log_is_told_with_the_period_in_force_when_the_mail_goes_out(): void
    {
        $queued = serialize($this->invitation());
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::EmailLog, 45));

        $notification = unserialize($queued);
        $this->assertInstanceOf(CampaignInvitationNotification::class, $notification);
        $lines = array_map(strval(...), $notification->toMail(new AnonymousNotifiable)->outroLines);
        $log = array_search('El registro de los correos que enviamos guarda tu dirección, el asunto y el estado del envío durante 45 días.', $lines, true);

        $this->assertIsInt($log);
        // Right after the text of the association
        $this->assertStringStartsWith('Derechos:', $lines[$log - 1]);
    }

    /**
     * Whatever the failure is, the invitation still goes out
     */
    #[TestWith([null])]
    #[TestWith([new RuntimeException('down')])]
    public function test_without_knowing_the_period_the_mail_goes_out_without_a_number(?Throwable $failure): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing($failure));

        $text = $this->mail();

        $this->assertStringContainsString('El registro de los correos que enviamos guarda tu dirección, el asunto y el estado del envío durante un tiempo limitado.', $text);
        $this->assertStringContainsString('Ver invitación', $text);
    }

    /**
     * An update never touches it, and what the module has to say goes outside it
     */
    public function test_a_site_with_its_own_text_keeps_it_and_the_log_is_told_too(): void
    {
        app(SettingsServiceInterface::class)->set(self::SETTING, 'Nuestro propio aviso.');

        $text = $this->mail();

        $this->assertStringContainsString('Nuestro propio aviso.', $text);
        $this->assertStringNotContainsString('Conservación:', $text);
        $this->assertStringContainsString('El registro de los correos que enviamos guarda tu dirección', $text);
    }

    #[TestWith(["Finalidad: invitarte.\n\nDerechos: rechazar la invitación borra tu email al instante.", true])]
    #[TestWith(['Rights: rejecting the invitation deletes your email at once.', true])]
    #[TestWith(['Derechos: puedes rechazar la invitación, y la borramos al instante.', false])]
    #[TestWith(['', false])]
    public function test_the_panel_says_so_while_a_text_of_its_own_keeps_the_old_promise(string $stored, bool $told): void
    {
        app(SettingsServiceInterface::class)->set(self::SETTING, $stored);
        $this->app->forgetInstance(LegalMailNoticeRegistryInterface::class);

        $help = app(LegalMailNoticeRegistryInterface::class)->find(CampaignInvitationNotification::NOTICE_KEY)?->help;

        $this->assertSame(
            'Bloque de protección de datos del correo que recibe una persona invitada a una campaña.'.($told
                ? ' Tu texto dice que rechazar la invitación borra el email al instante, pero el registro de correos lo guarda un tiempo. Cámbialo o restaura el texto por defecto.'
                : ''),
            $help,
        );
    }

    public function test_the_privacy_policy_says_it_too(): void
    {
        $this->assertSame([GameTablesPolicyPieces::class], new GameTablesServiceProvider($this->app)->registerPrivacyPolicyPieces());
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $data = app(GameTablesPolicyPieces::class)->uses()[0]->data;

        $this->assertStringContainsString(
            'si la acepta o la rechaza, se borra al instante. Su correo sigue en el registro de los correos que enviamos durante 90 días.',
            app(RetentionLabelsInterface::class)->resolve($data),
        );
    }

    private function invitation(): CampaignInvitationNotification
    {
        return new CampaignInvitationNotification('John Doe', 'Campaña de prueba', 'campana-de-prueba', 'token', '04/11/2026');
    }

    private function mail(): string
    {
        return (string) $this->invitation()->toMail(new AnonymousNotifiable)->render();
    }
}
