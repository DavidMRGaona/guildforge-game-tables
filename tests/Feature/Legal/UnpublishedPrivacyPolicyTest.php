<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Legal;

use App\Application\Services\LegalPageServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Notifications\CampaignInvitationNotification;
use Modules\GameTables\Notifications\GuestCancellationConfirmation;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;
use Modules\GameTables\Notifications\OrganizationCancellationNotification;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Nobody is sent to a privacy policy the site has not published: it would be a 404 (game-tables#446).
 */
final class UnpublishedPrivacyPolicyTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private GameTableModel $table;

    protected function setUp(): void
    {
        parent::setUp();

        app('router')->getRoutes()->refreshNameLookups();
        config()->set('modules.settings.game-tables', []);
        app()->setLocale('es');

        $system = GameSystemModel::create(['id' => (string) Str::uuid(), 'name' => 'Sistema', 'slug' => 'sistema', 'is_active' => true]);
        $this->table = GameTableModel::create([
            'id' => (string) Str::uuid(),
            'game_system_id' => $system->id,
            'created_by' => UserModel::factory()->create()->id,
            'title' => 'La cripta',
            'slug' => 'la-cripta',
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'status' => 'scheduled',
            'min_players' => 1,
            'max_players' => 5,
            'language' => 'es',
            'is_published' => true,
            'registration_type' => 'everyone',
        ]);
    }

    public function test_the_guest_form_gets_the_address_only_while_the_policy_is_published(): void
    {
        $this->assertFormLinks(null);

        $this->publishPolicy();
        $this->assertFormLinks(route('legal.show', ['slug' => 'politica-de-privacidad']));

        $this->publishPolicy(false);
        $this->assertFormLinks(null);
    }

    public function test_an_unticked_box_is_told_with_the_words_of_the_form(): void
    {
        $address = '/mesas/la-cripta/inscripcion-invitado';
        $guest = ['first_name' => 'John', 'email' => 'john@example.test', 'gdpr_consent' => false];

        $this->post($address, $guest)
            ->assertSessionHasErrors(['gdpr_consent' => 'Debes aceptar el tratamiento de tus datos para continuar']);

        $this->publishPolicy();
        $this->post($address, $guest)
            ->assertSessionHasErrors(['gdpr_consent' => 'Debes aceptar la política de privacidad para continuar']);
    }

    /**
     * The mail waits in the queue: what counts is what is published when it goes out
     */
    public function test_the_invitation_looks_at_the_policy_when_it_is_sent(): void
    {
        $this->publishPolicy();
        $queued = serialize($this->invitation());
        $this->publishPolicy(false);

        $text = $this->text($queued);
        $this->assertStringNotContainsString('politica-de-privacidad', $text);
        $this->assertStringNotContainsString('política de privacidad', $text);

        $this->publishPolicy();
        $text = $this->text($queued);
        $this->assertStringContainsString(url('/politica-de-privacidad'), $text);
        $this->assertStringNotContainsString('www.aepd.es', $text);
        $this->assertStringNotContainsString('Destinatarios:', $text);
    }

    /**
     * What art. 14 GDPR asks for and the policy would have told
     */
    public function test_without_the_policy_the_invitation_says_the_rights_itself(): void
    {
        $text = $this->text(serialize($this->invitation()));

        foreach (['una copia de tus datos', 'corrijamos', 'borremos', 'limitemos', 'oponerte', 'Agencia Española de Protección de Datos (www.aepd.es)'] as $right) {
            $this->assertStringContainsString($right, $text);
        }

        foreach (['Responsable:', 'Destinatarios: quienes dirigen la campaña', 'fuera del Espacio Económico Europeo', 'Finalidad:', 'Legitimación: interés legítimo', 'Origen:', 'Conservación:', 'Derechos:'] as $line) {
            $this->assertStringContainsString($line, $text);
        }
    }

    /**
     * @param  array<string, string>  $stored
     */
    #[TestWith([['legal_entity_email' => 'legal@example.com', 'contact_email' => 'web@example.com'], 'Contacto: legal@example.com.'])]
    #[TestWith([['contact_email' => 'web@example.com'], 'Contacto: web@example.com.'])]
    #[TestWith([['legal_entity_dpo_email' => 'dpo@example.com'], 'Delegado de protección de datos: dpo@example.com.'])]
    public function test_the_rights_are_asked_for_at_the_address_the_mail_already_gives(array $stored, string $line): void
    {
        foreach ($stored as $key => $value) {
            app(SettingsServiceInterface::class)->set($key, $value);
        }

        $text = $this->text(serialize($this->invitation()));

        $this->assertStringContainsString($line, $text);
        $this->assertStringContainsString('Escríbenos a la dirección de contacto de arriba.', $text);
        $this->assertStringNotContainsString(route('about'), $text);
    }

    #[TestWith(['contact_phone', '600 000 000'])]
    #[TestWith(['contact_address', 'Calle Mayor, 1'])]
    #[TestWith(['social_discord', 'https://discord.gg/ejemplo'])]
    public function test_without_any_address_the_page_of_the_association_says_how(string $key, string $value): void
    {
        app(SettingsServiceInterface::class)->set($key, $value);

        $text = $this->text(serialize($this->invitation()));

        $this->assertStringNotContainsString('Contacto:', $text);
        $this->assertStringNotContainsString('de arriba', $text);
        $this->assertStringContainsString('En <a href="'.route('about').'"', $text);
    }

    /**
     * Its form needs the address too, so a page with nothing else is no help
     */
    public function test_a_page_that_gives_no_way_to_get_in_touch_is_not_promised(): void
    {
        app(SettingsServiceInterface::class)->set('contact_email', 'not an address');

        $text = $this->text(serialize($this->invitation()));

        $this->assertStringNotContainsString(route('about'), $text);
        $this->assertStringContainsString('oponerte a que los usemos. Si no estás de acuerdo', $text);
    }

    /**
     * Fixed lines, that the association cannot change
     */
    public function test_the_other_mails_to_guests_name_the_policy_only_while_it_can_be_read(): void
    {
        $mails = [
            new GuestRegistrationConfirmation(
                firstName: 'John',
                tableId: $this->table->id,
                tableTitle: 'La cripta',
                tableDate: null,
                tableLocation: null,
                cancellationToken: 'token',
                role: 'player',
                status: ParticipantStatus::Confirmed,
            ),
            new GuestCancellationConfirmation('John', $this->table->id, 'La cripta', null, null),
            new OrganizationCancellationNotification('John', $this->table->id, 'La cripta', null, null, true),
        ];

        foreach ([false => 'Usamos tus datos para gestionar las inscripciones de esta mesa.', true => 'Tus datos se tratan conforme a nuestra política de privacidad.'] as $published => $line) {
            $this->publishPolicy((bool) $published);

            foreach ($mails as $mail) {
                $this->assertContains($line, $mail->toMail(new AnonymousNotifiable)->outroLines, $mail::class);
            }
        }
    }

    public function test_without_knowing_whether_it_is_published_nothing_links_it(): void
    {
        $legalPages = Mockery::mock(LegalPageServiceInterface::class);
        $legalPages->allows('isValidSlug')->andReturnTrue();
        $legalPages->allows('getPublishedTitles')->andThrow(new RuntimeException('down'));
        $this->app->instance(LegalPageServiceInterface::class, $legalPages);
        $log = Log::spy();

        $this->assertFormLinks(null);
        $this->assertStringNotContainsString('politica-de-privacidad', $this->text(serialize($this->invitation())));

        $log->shouldHaveReceived('warning')
            ->withArgs(static fn (string $message, array $context = []): bool => str_starts_with($message, '[GameTables]') && $context === ['exception' => RuntimeException::class])
            ->once();
    }

    private function publishPolicy(bool $published = true): void
    {
        $settings = app(SettingsServiceInterface::class);
        $settings->set('legal_privacy_content', '<p>Política</p>');
        $settings->set('legal_privacy_published', $published ? '1' : '0');
    }

    private function assertFormLinks(?string $url): void
    {
        $this->get(route('gametables.show', $this->table->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('guestEligibility.eligible', true)
                ->where('guestEligibility.privacyPolicyUrl', $url));
    }

    private function invitation(): CampaignInvitationNotification
    {
        return new CampaignInvitationNotification('John Doe', 'Campaña de prueba', 'campana-de-prueba', 'token', '04/11/2026');
    }

    private function text(string $queued): string
    {
        $notification = unserialize($queued);
        $this->assertInstanceOf(CampaignInvitationNotification::class, $notification);

        return (string) $notification->toMail(new AnonymousNotifiable)->render();
    }
}
