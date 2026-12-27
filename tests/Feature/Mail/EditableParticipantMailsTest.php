<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Mail;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\Services\EditableMailRegistryInterface;
use App\Application\Mail\Content\Services\MailContentStoreInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Mail\Content\MailButton;
use App\Domain\Mail\Content\MailContentDocument;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Notifications\CampaignSessionScheduledNotification;
use Modules\GameTables\Notifications\EditableMails\CampaignSessionScheduledEditableMail;
use Modules\GameTables\Notifications\EditableMails\ParticipantConfirmedEditableMail;
use Modules\GameTables\Notifications\EditableMails\ParticipantRejectedEditableMail;
use Modules\GameTables\Notifications\EditableMails\RegistrationEditableMail;
use Modules\GameTables\Notifications\EditableMails\TableCancelledEditableMail;
use Modules\GameTables\Notifications\EditableMails\TableReminderEditableMail;
use Modules\GameTables\Notifications\EditableMails\WaitingListPromotionEditableMail;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;
use Modules\GameTables\Notifications\ParticipantConfirmedNotification;
use Modules\GameTables\Notifications\ParticipantRejectedNotification;
use Modules\GameTables\Notifications\RegistrationConfirmation;
use Modules\GameTables\Notifications\TableCancelledNotification;
use Modules\GameTables\Notifications\TableReminderNotification;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The mails people taking part in a table receive, editable from the panel (game-tables#376): the
 * lines with the table's data stay, and a mail nobody customized says exactly what it said before.
 */
final class EditableParticipantMailsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    private const string TABLE_ID = '0193a7c4-5f1e-7a3b-9c2d-1e2f3a4b5c6d';

    private const string CAMPAIGN_ID = '0193a7c4-5f1e-7a3b-9c2d-1e2f3a4b5c6e';

    private const string NAME = 'Ana';

    private const string TITLE = 'La cripta olvidada';

    private const string DATE = '15/02/2026 18:00';

    private const string LOCATION = 'Sala 2';

    private const string TOKEN = 'guest-cancellation-token';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        app()->setLocale('es');
        app(SettingsServiceInterface::class)->set('legal_privacy_content', '<p>Política</p>');
        app(SettingsServiceInterface::class)->set('legal_privacy_published', '1');
    }

    /**
     * @return array<string, array{class-string<EditableMailInterface>, string, bool}>
     */
    public static function mails(): array
    {
        return [
            'registration' => [RegistrationEditableMail::class, 'game-tables.registration', true],
            'participant confirmed' => [ParticipantConfirmedEditableMail::class, 'game-tables.participant_confirmed', true],
            'reminder' => [TableReminderEditableMail::class, 'game-tables.table_reminder', true],
            'campaign session' => [CampaignSessionScheduledEditableMail::class, 'game-tables.campaign_session_scheduled', true],
            'spot available' => [WaitingListPromotionEditableMail::class, 'game-tables.waiting_list_promotion', true],
            'table cancelled' => [TableCancelledEditableMail::class, 'game-tables.table_cancelled', false],
            'registration rejected' => [ParticipantRejectedEditableMail::class, 'game-tables.participant_rejected', false],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_registered_with_the_module_and_its_slots(string $class, string $key, bool $buttons): void
    {
        $registration = $this->app->make(EditableMailRegistryInterface::class)->find($key);

        $this->assertSame($class, $registration?->class);
        $this->assertSame('game-tables', $registration->module);

        $mail = $this->app->make($class);
        $slots = $mail->slots();
        $this->assertTrue($slots->subject);
        $this->assertTrue($slots->body);
        $this->assertTrue($slots->signOff);
        $this->assertFalse($slots->mainButton);
        $this->assertNull($mail->defaultMainButton());
        $this->assertSame($buttons, $slots->extraButtons);
    }

    public function test_only_mails_to_people_taking_part_are_editable(): void
    {
        $keys = array_map(
            static fn ($registration): string => $registration->key,
            array_filter(
                $this->app->make(EditableMailRegistryInterface::class)->all(),
                static fn ($registration): bool => $registration->module === 'game-tables',
            ),
        );
        sort($keys);

        $expected = array_column(self::mails(), 1);
        sort($expected);

        $this->assertSame($expected, $keys);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unchangedMails(): array
    {
        return [
            'registration confirmed' => ['registration-confirmed'],
            'registration on the waiting list' => ['registration-waiting'],
            'registration pending' => ['registration-pending'],
            'guest registration confirmed' => ['guest-confirmed'],
            'guest registration pending' => ['guest-pending'],
            'participant confirmed' => ['participant-confirmed'],
            'participant confirmed without date or location' => ['participant-confirmed-bare'],
            'reminder' => ['reminder'],
            'reminder to a guest without name' => ['reminder-guest'],
            'campaign session' => ['session'],
            'campaign session on the waiting list' => ['session-waiting'],
            'spot available' => ['promotion'],
            'spot available pending confirmation' => ['promotion-pending'],
            'table cancelled' => ['cancelled'],
            'registration rejected with a reason' => ['rejected'],
            'registration rejected without a reason' => ['rejected-no-reason'],
        ];
    }

    #[DataProvider('unchangedMails')]
    public function test_not_customized_mail_is_unchanged(string $mail): void
    {
        [$notification, $before] = $this->sentAndBefore($mail);

        $sent = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertEquals($before->data(), $sent->data());
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    /**
     * Everyday punctuation in what people write (a hyphen, a full stop, brackets) is escaped in the
     * HTML part and left as it is in the plain text part: both read exactly as before (game-tables#381).
     */
    #[DataProvider('unchangedMails')]
    public function test_everyday_punctuation_reads_as_before(string $mail): void
    {
        [$notification, $before] = $this->sentAndBefore($mail, [
            'name' => 'Ana-María (Bea)',
            'title' => 'La cripta, parte 2.',
            'location' => 'Sala 1.2 #3, planta -1!',
            'campaign' => 'Crónicas del norte (II).',
            'reason' => 'Ya está completa (lo siento).',
        ]);

        $sent = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    /**
     * The session's title and location and the rejection's reason were HTML blocks; as Markdown lines
     * with their value literal, the HTML part is exactly the same (game-tables#381).
     */
    public function test_lines_once_written_as_html_read_the_same(): void
    {
        $html = static fn (string $label, string $value): HtmlString => new HtmlString('<p><strong>'.e(__($label)).':</strong> '.e($value).'</p>');
        $sessionBefore = (new MailMessage)
            ->subject(__('game-tables::emails.campaign_session_scheduled.subject', ['campaignTitle' => 'Crónicas del norte', 'date' => self::DATE]))
            ->greeting(__('game-tables::emails.campaign_session_scheduled.greeting', ['name' => self::NAME]))
            ->line(__('game-tables::emails.campaign_session_scheduled.intro', ['campaignTitle' => 'Crónicas del norte']))
            ->line($html('game-tables::emails.campaign_session_scheduled.table_title', self::TITLE))
            ->line('**'.__('game-tables::emails.campaign_session_scheduled.table_date').':** '.self::DATE)
            ->line($html('game-tables::emails.campaign_session_scheduled.table_location', self::LOCATION))
            ->line(__('game-tables::emails.campaign_session_scheduled.absence_hint'))
            ->action(__('game-tables::emails.campaign_session_scheduled.view_session'), url('/mesas/'.self::TABLE_ID));
        $session = $this->sessionMail(waiting: false)->toMail(new AnonymousNotifiable);

        $this->assertSame((string) $sessionBefore->render(), (string) $session->render());
        // In plain text their labels now read like the date's, the line between them
        $title = __('game-tables::emails.campaign_session_scheduled.table_title');
        $location = __('game-tables::emails.campaign_session_scheduled.table_location');
        $this->assertSame(
            str_replace(["{$title}: ", "{$location}: "], ["**{$title}:** ", "**{$location}:** "], $this->text($sessionBefore)),
            $this->text($session),
        );

        [, $rejectedBefore] = $this->sentAndBefore('rejected');
        $rejectedBefore->introLines[array_search(__('game-tables::emails.rejection.reason', ['reason' => 'Ya está completa']), $rejectedBefore->introLines, true)]
            = new HtmlString('<p>'.e(__('game-tables::emails.rejection.reason', ['reason' => 'Ya está completa'])).'</p>');
        $rejected = $this->rejected('Ya está completa')->toMail(new AnonymousNotifiable);

        $this->assertSame((string) $rejectedBefore->render(), (string) $rejected->render());
        $this->assertSame($this->text($rejectedBefore), $this->text($rejected));
    }

    public function test_customized_subject_body_buttons_and_sign_off_keep_the_data_lines(): void
    {
        $this->save(ParticipantConfirmedEditableMail::class, new MailContentDocument(
            subject: 'Te esperamos, {{name}}: {{table}} ({{date}})',
            body: '<p>Trae tus dados. Normas en <a href="https://example.test/normas">la web</a>, en <span data-type="mergeTag" data-id="location"></span>.</p>',
            signOff: 'Hasta pronto, {{site}}',
            mainButton: null,
            extraButtons: [new MailButton('Cómo llegar', 'https://example.test/llegar'), new MailButton('La mesa', '{{table_url}}')],
            fingerprint: '',
        ));

        $mail = $this->participantConfirmed()->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();
        $text = $this->text($mail);
        $site = $this->app->make(SiteBrandingServiceInterface::class)->siteName();

        $this->assertSame('Te esperamos, Ana: La cripta olvidada (15/02/2026 18:00)', $mail->subject);
        $this->assertStringContainsString('Trae tus dados. Normas en', $html);
        $this->assertStringContainsString(', en Sala 2.', $html);
        $this->assertStringContainsString('la web (https://example.test/normas)', $text);
        $this->assertSame([
            __('game-tables::emails.confirmation.intro', ['tableTitle' => self::TITLE]),
            '**Mesa:** '.self::TITLE,
            '**Fecha:** '.self::DATE,
            '**Ubicación:** '.self::LOCATION,
        ], array_slice($mail->introLines, 0, 4));
        $this->assertSame(__('game-tables::emails.confirmation.view_table'), $mail->actionText);
        $this->assertSame(url('/mesas/'.self::TABLE_ID), $mail->actionUrl);
        $this->assertStringContainsString('href="https://example.test/llegar"', $html);
        $this->assertStringContainsString('href="'.url('/mesas/'.self::TABLE_ID).'"', $html);
        $this->assertStringContainsString('Hasta pronto, '.e($site), $html);
        $this->assertStringNotContainsString(__('game-tables::emails.confirmation.outro'), $html);
    }

    public function test_the_association_text_replaces_the_absence_hint_of_a_campaign_session(): void
    {
        $this->save(CampaignSessionScheduledEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Sesión de <span data-type="mergeTag" data-id="campaign"></span>: <span data-type="mergeTag" data-id="session"></span>.</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = $this->sessionMail(waiting: false)->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertStringContainsString('Sesión de Crónicas del norte: '.self::TITLE.'.', $html);
        $this->assertStringNotContainsString(__('game-tables::emails.campaign_session_scheduled.absence_hint'), $html);
        $this->assertSame(__('game-tables::emails.campaign_session_scheduled.view_session'), $mail->actionText);
    }

    public function test_one_customization_reaches_accounts_and_guests(): void
    {
        $this->save(RegistrationEditableMail::class, new MailContentDocument(
            subject: '{{status}} en {{table}}, {{name}}',
            body: '<p>Eres <span data-type="mergeTag" data-id="role"></span>.</p>',
            signOff: 'Un saludo',
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $account = $this->registration(ParticipantStatus::WaitingList)->toMail(new AnonymousNotifiable);
        $guest = $this->guestRegistration(ParticipantStatus::Confirmed)->toMail(new AnonymousNotifiable);

        $this->assertSame('En lista de espera en La cripta olvidada, Ana', $account->subject);
        $this->assertSame('Inscripción confirmada en La cripta olvidada, Ana', $guest->subject);
        $this->assertStringContainsString('Eres jugador.', (string) $account->render());
        $this->assertStringContainsString('Eres espectador.', (string) $guest->render());
        $this->assertStringContainsString('Un saludo', (string) $account->render());
        // The guest's cancellation link and privacy notice are data: they stay
        $guestHtml = (string) $guest->render();
        $this->assertStringContainsString('Un saludo', $guestHtml);
        $this->assertStringContainsString(route('gametables.cancel-confirmation', ['token' => self::TOKEN]), $guestHtml);
        $this->assertStringContainsString(__('game-tables::emails.guest_confirmation.gdpr_notice'), $guestHtml);
    }

    public function test_the_guest_reminder_keeps_its_cancellation_link(): void
    {
        $this->save(TableReminderEditableMail::class, new MailContentDocument(
            subject: 'Mañana: {{table}}',
            body: '<p>Llega diez minutos antes.</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = $this->reminder(guest: true)->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertSame('Mañana: '.self::TITLE, $mail->subject);
        $this->assertStringContainsString('Llega diez minutos antes.', $html);
        $this->assertStringContainsString(e(route('gametables.cancel-confirmation', ['token' => self::TOKEN])), $html);
        $this->assertSame(__('game-tables::emails.table_reminder.greeting_anonymous'), $mail->greeting);
    }

    public function test_values_are_never_html_or_markdown(): void
    {
        $this->save(WaitingListPromotionEditableMail::class, new MailContentDocument(
            subject: '{{table}}',
            body: '<p>Mesa: <span data-type="mergeTag" data-id="table"></span></p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new WaitingListPromotionNotification(self::NAME, self::TABLE_ID, '<b>Mesa</b> *uno*', self::DATE, self::LOCATION))
            ->toMail(new AnonymousNotifiable);

        $this->assertSame('<b>Mesa</b> *uno*', $mail->subject);
        $this->assertStringContainsString('Mesa: &lt;b&gt;Mesa&lt;/b&gt; *uno*', (string) $mail->render());
        $this->assertStringContainsString('Mesa: <b>Mesa</b> *uno*', $this->text($mail));
    }

    public function test_only_text_mails_have_no_buttons_and_keep_their_reason(): void
    {
        $this->save(ParticipantRejectedEditableMail::class, new MailContentDocument(
            subject: 'No ha podido ser, {{name}}',
            body: '<p>Mira otras mesas. <span data-type="mergeTag" data-id="reason"></span></p>',
            signOff: 'Gracias por tu paciencia',
            mainButton: null,
            extraButtons: [new MailButton('Otras mesas', 'https://example.test/mesas')],
            fingerprint: '',
        ));

        $mail = $this->rejected('Ya está completa')->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertSame('No ha podido ser, Ana', $mail->subject);
        $this->assertStringContainsString('Mira otras mesas. Ya está completa', $html);
        $this->assertStringContainsString(e(__('game-tables::emails.rejection.reason', ['reason' => 'Ya está completa'])), $html);
        $this->assertStringContainsString('Gracias por tu paciencia', $html);
        $this->assertStringNotContainsString(__('game-tables::emails.rejection.outro'), $html);
        $this->assertNull($mail->actionText);
        $this->assertStringNotContainsString('https://example.test/mesas', $html);
    }

    public function test_a_rejection_without_reason_fills_its_marker_with_nothing(): void
    {
        $this->save(ParticipantRejectedEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Motivo:[<span data-type="mergeTag" data-id="reason"></span>]</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $html = (string) $this->rejected(null)->toMail(new AnonymousNotifiable)->render();

        $this->assertStringContainsString('Motivo:[]', $html);
    }

    public function test_an_emptied_sign_off_removes_the_closing_line(): void
    {
        $this->save(TableCancelledEditableMail::class, new MailContentDocument(
            subject: null,
            body: null,
            signOff: '',
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = $this->cancelled()->toMail(new AnonymousNotifiable);

        $this->assertStringNotContainsString(__('game-tables::emails.table_cancelled.outro'), (string) $mail->render());
        $this->assertContains('**Fecha prevista:** '.self::DATE, $mail->introLines);
    }

    /**
     * @return array<string, array{class-string<EditableMailInterface>, string|null}>
     */
    public static function previews(): array
    {
        return [
            'registration with an account' => [RegistrationEditableMail::class, 'account'],
            'registration on the waiting list' => [RegistrationEditableMail::class, 'waiting_list'],
            'registration pending' => [RegistrationEditableMail::class, 'pending'],
            'registration as a guest' => [RegistrationEditableMail::class, 'guest'],
            'participant confirmed' => [ParticipantConfirmedEditableMail::class, null],
            'reminder with an account' => [TableReminderEditableMail::class, 'account'],
            'reminder to a guest' => [TableReminderEditableMail::class, 'guest'],
            'campaign session' => [CampaignSessionScheduledEditableMail::class, 'seat'],
            'campaign session on the waiting list' => [CampaignSessionScheduledEditableMail::class, 'waiting'],
            'spot available' => [WaitingListPromotionEditableMail::class, 'confirmed'],
            'spot available pending' => [WaitingListPromotionEditableMail::class, 'pending'],
            'table cancelled' => [TableCancelledEditableMail::class, null],
            'registration rejected' => [ParticipantRejectedEditableMail::class, null],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('previews')]
    public function test_preview_uses_sample_data_and_unsaved_content(string $class, ?string $variant): void
    {
        $mail = $this->app->make($class);

        if ($variant !== null) {
            $this->assertArrayHasKey($variant, $mail->variants());
        }

        $original = $mail->preview(null, $variant);
        $changed = $mail->preview(new MailContentDocument('Asunto sin guardar de {{name}}', '<p>Texto sin guardar</p>', null, null, [], ''), $variant);

        $this->assertStringContainsString(__('game-tables::emails.editable.sample.name'), (string) $original->render());
        $this->assertStringContainsString(e(__('game-tables::emails.editable.sample.table')), (string) $original->render());
        $this->assertStringNotContainsString('Texto sin guardar', (string) $original->render());
        $this->assertSame('Asunto sin guardar de '.__('game-tables::emails.editable.sample.name'), $changed->subject);
        $this->assertStringContainsString('Texto sin guardar', (string) $changed->render());
        $this->assertNull($this->app->make(MailContentStoreInterface::class)->find($mail->key()));
    }

    public function test_every_variant_has_a_preview(): void
    {
        foreach (self::mails() as [$class]) {
            $mail = $this->app->make($class);

            foreach (array_keys($mail->variants()) as $variant) {
                $this->assertContains([$class, $variant], array_values(self::previews()), "{$class} {$variant}");
            }
        }
    }

    public function test_the_sample_table_is_a_week_from_today_in_the_display_time_zone(): void
    {
        config()->set('app.display_timezone', 'Pacific/Kiritimati');
        $this->app->forgetInstance(TimezoneServiceInterface::class);
        // Already 2 March in the display zone (UTC+14), still 1 March in Europe
        $this->travelTo(CarbonImmutable::create(2026, 3, 1, 12, 0, 0, 'UTC'));

        $mail = $this->app->make(ParticipantConfirmedEditableMail::class)->preview(null, null);

        $this->assertContains('**Fecha:** 09/03/2026 18:00', $mail->introLines);
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_defaults_are_the_mail_s_own_text(string $class, string $key, bool $buttons): void
    {
        $mail = $this->app->make($class);
        $tag = static fn (string $name): string => '{{'.$name.'}}';

        [$subject, $body, $signOff] = match ($key) {
            'game-tables.registration' => [
                $tag('status').': '.$tag('table'),
                '',
                __('game-tables::emails.user_confirmation.outro'),
            ],
            'game-tables.participant_confirmed' => [
                __('game-tables::emails.confirmation.subject', ['tableTitle' => $tag('table')]),
                '',
                __('game-tables::emails.confirmation.outro'),
            ],
            'game-tables.table_reminder' => [
                __('game-tables::emails.table_reminder.subject', ['tableTitle' => $tag('table'), 'date' => $tag('date')]),
                '',
                '',
            ],
            'game-tables.campaign_session_scheduled' => [
                __('game-tables::emails.campaign_session_scheduled.subject', ['campaignTitle' => $tag('campaign'), 'date' => $tag('date')]),
                '<p>'.e(__('game-tables::emails.campaign_session_scheduled.absence_hint')).'</p>',
                '',
            ],
            'game-tables.waiting_list_promotion' => [
                __('game-tables::emails.waiting_list_promotion.subject', ['tableTitle' => $tag('table')]),
                '',
                '',
            ],
            'game-tables.table_cancelled' => [
                __('game-tables::emails.table_cancelled.subject', ['tableTitle' => $tag('table')]),
                '',
                __('game-tables::emails.table_cancelled.outro'),
            ],
            'game-tables.participant_rejected' => [
                __('game-tables::emails.rejection.subject', ['tableTitle' => $tag('table')]),
                '',
                __('game-tables::emails.rejection.outro'),
            ],
            default => throw new InvalidArgumentException("Unknown mail {$key}"),
        };

        $this->assertSame($subject, $mail->defaultSubject());
        $this->assertSame($body, $mail->defaultBody());
        $this->assertSame($signOff, $mail->defaultSignOff());
    }

    /**
     * The registration mail's default subject, with each status, says what the mail says today.
     *
     * @return array<string, array{ParticipantStatus, string}>
     */
    public static function statuses(): array
    {
        return [
            'confirmed' => [ParticipantStatus::Confirmed, 'subject_confirmed'],
            'waiting list' => [ParticipantStatus::WaitingList, 'subject_waiting_list'],
            'pending' => [ParticipantStatus::Pending, 'subject_pending'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_the_registration_default_subject_reads_as_today_for_every_status(ParticipantStatus $status, string $subject): void
    {
        $this->save(RegistrationEditableMail::class, new MailContentDocument(
            subject: $this->app->make(RegistrationEditableMail::class)->defaultSubject(),
            body: null,
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);

            $this->assertSame(
                __('game-tables::emails.registration_status.'.$subject, ['tableTitle' => self::TITLE]),
                $this->registration($status)->toMail(new AnonymousNotifiable)->subject,
                $locale,
            );
        }
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_placeholders_name_what_the_mail_knows(string $class, string $key, bool $buttons): void
    {
        $placeholders = [];
        foreach ($this->app->make($class)->placeholders() as $placeholder) {
            $placeholders[$placeholder->name] = $placeholder;
            $this->assertNotSame('', $placeholder->label);
        }

        [$names, $links, $empty] = match ($key) {
            'game-tables.registration' => [['name', 'site', 'table', 'date', 'location', 'role', 'status', 'table_url'], ['table_url'], ['name', 'date', 'location']],
            'game-tables.participant_confirmed', 'game-tables.waiting_list_promotion' => [['name', 'site', 'table', 'date', 'location', 'table_url'], ['table_url'], ['name', 'date', 'location']],
            'game-tables.table_reminder' => [['name', 'site', 'table', 'date', 'location', 'table_url'], ['table_url'], ['name', 'date', 'location']],
            'game-tables.campaign_session_scheduled' => [['name', 'site', 'campaign', 'session', 'date', 'location', 'session_url'], ['session_url'], ['location']],
            'game-tables.table_cancelled' => [['name', 'site', 'table', 'date', 'location'], [], ['name', 'date', 'location']],
            'game-tables.participant_rejected' => [['name', 'site', 'table', 'date', 'location', 'reason'], [], ['name', 'date', 'location', 'reason']],
            default => throw new InvalidArgumentException("Unknown mail {$key}"),
        };

        $this->assertSame($names, array_keys($placeholders));
        $this->assertSame($links, array_keys(array_filter($placeholders, static fn ($placeholder): bool => $placeholder->isLink)));
        $this->assertSame($empty, array_keys(array_filter($placeholders, static fn ($placeholder): bool => $placeholder->mayBeEmpty)));
    }

    /**
     * The notification as sent now and the mail as it was written before it became editable, with
     * the values as they are in the fixed lines.
     *
     * @param  array{name?: string, title?: string, location?: string, campaign?: string, reason?: string}  $values
     * @return array{RegistrationConfirmation|GuestRegistrationConfirmation|ParticipantConfirmedNotification|TableReminderNotification|CampaignSessionScheduledNotification|WaitingListPromotionNotification|TableCancelledNotification|ParticipantRejectedNotification, MailMessage}
     */
    private function sentAndBefore(string $mail, array $values = []): array
    {
        $v = $values + [
            'name' => self::NAME,
            'title' => self::TITLE,
            'location' => self::LOCATION,
            'campaign' => 'Crónicas del norte',
            'reason' => 'Ya está completa',
        ];
        $name = $v['name'];
        $title = $v['title'];
        $location = $v['location'];
        $campaign = $v['campaign'];
        $tableUrl = url('/mesas/'.self::TABLE_ID);
        $cancelUrl = route('gametables.cancel-confirmation', ['token' => self::TOKEN]);
        $statusSubject = static fn (string $key): string => __("game-tables::emails.registration_status.subject_{$key}", ['tableTitle' => $title]);
        $details = static function (MailMessage $message, string $prefix, bool $bare = false) use ($title, $location): MailMessage {
            $message->line('**'.__("{$prefix}.table_title").':** '.$title);
            if (! $bare) {
                $message->line('**'.__("{$prefix}.table_date").':** '.self::DATE);
                $message->line('**'.__("{$prefix}.table_location").':** '.$location);
            }

            return $message;
        };

        $registration = static function (string $status, string $line, bool $confirmed) use ($statusSubject, $details, $tableUrl, $name): MailMessage {
            $message = (new MailMessage)
                ->subject($statusSubject($status))
                ->greeting(__('game-tables::emails.user_confirmation.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.user_confirmation.intro', ['role' => __('game-tables::emails.guest_confirmation.role_player')]))
                ->line($line)
                ->line(__('game-tables::emails.user_confirmation.details'));
            $details($message, 'game-tables::emails.user_confirmation');
            $message->action(__('game-tables::emails.user_confirmation.view_table'), $tableUrl);
            if ($confirmed) {
                $message->line(__('game-tables::emails.user_confirmation.outro'));
            }

            return $message;
        };

        $guest = static function (string $status, string $line) use ($statusSubject, $details, $tableUrl, $cancelUrl, $name): MailMessage {
            $message = (new MailMessage)
                ->subject($statusSubject($status))
                ->greeting(__('game-tables::emails.guest_confirmation.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.guest_confirmation.intro', ['role' => __('game-tables::emails.guest_confirmation.role_spectator')]))
                ->line($line)
                ->line(__('game-tables::emails.guest_confirmation.details'));
            $details($message, 'game-tables::emails.guest_confirmation');

            return $message
                ->action(__('game-tables::emails.guest_confirmation.view_table'), $tableUrl)
                ->line('')
                ->line(__('game-tables::emails.guest_confirmation.cancel_intro'))
                ->line('['.__('game-tables::emails.guest_confirmation.cancel_button').']('.$cancelUrl.')')
                ->line('')
                ->line(__('game-tables::emails.guest_confirmation.gdpr_notice'));
        };

        $confirmed = static function (bool $bare) use ($details, $tableUrl, $name, $title): MailMessage {
            $message = (new MailMessage)
                ->subject(__('game-tables::emails.confirmation.subject', ['tableTitle' => $title]))
                ->greeting(__('game-tables::emails.confirmation.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.confirmation.intro', ['tableTitle' => $title]));
            $details($message, 'game-tables::emails.confirmation', $bare);

            return $message
                ->action(__('game-tables::emails.confirmation.view_table'), $tableUrl)
                ->line('')
                ->line(__('game-tables::emails.confirmation.outro'));
        };

        $reminder = static function (bool $guest) use ($cancelUrl, $name, $title, $location): MailMessage {
            $message = (new MailMessage)
                ->subject(__('game-tables::emails.table_reminder.subject', ['tableTitle' => $title, 'date' => self::DATE]))
                ->greeting($guest
                    ? __('game-tables::emails.table_reminder.greeting_anonymous')
                    : __('game-tables::emails.table_reminder.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.table_reminder.intro', ['tableTitle' => $title, 'date' => self::DATE]))
                ->line('**'.__('game-tables::emails.table_reminder.location').':** '.$location)
                ->action(__('game-tables::emails.table_reminder.view_table'), route('gametables.show', 'la-cripta-olvidada'));

            return $message->line($guest
                ? __('game-tables::emails.table_reminder.cancel_guest', ['url' => $cancelUrl])
                : __('game-tables::emails.table_reminder.cancel'));
        };

        $session = static fn (bool $waiting): MailMessage => (new MailMessage)
            ->subject(__('game-tables::emails.campaign_session_scheduled.subject', ['campaignTitle' => $campaign, 'date' => self::DATE]))
            ->greeting(__('game-tables::emails.campaign_session_scheduled.greeting', ['name' => $name]))
            ->line(__($waiting
                ? 'game-tables::emails.campaign_session_scheduled.intro_waiting'
                : 'game-tables::emails.campaign_session_scheduled.intro', ['campaignTitle' => $campaign]))
            ->line('**'.__('game-tables::emails.campaign_session_scheduled.table_title').':** '.$title)
            ->line('**'.__('game-tables::emails.campaign_session_scheduled.table_date').':** '.self::DATE)
            ->line('**'.__('game-tables::emails.campaign_session_scheduled.table_location').':** '.$location)
            ->line(__('game-tables::emails.campaign_session_scheduled.absence_hint'))
            ->action(__('game-tables::emails.campaign_session_scheduled.view_session'), $tableUrl);

        $promotion = static function (bool $confirmed) use ($details, $tableUrl, $name, $title): MailMessage {
            $message = (new MailMessage)
                ->subject(__('game-tables::emails.waiting_list_promotion.subject', ['tableTitle' => $title]))
                ->greeting(__('game-tables::emails.waiting_list_promotion.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.waiting_list_promotion.intro', ['tableTitle' => $title]));
            $details($message, 'game-tables::emails.waiting_list_promotion');

            return $message
                ->action(__('game-tables::emails.waiting_list_promotion.view_table'), $tableUrl)
                ->line('')
                ->line($confirmed
                    ? __('game-tables::emails.waiting_list_promotion.outro')
                    : __('game-tables::emails.waiting_list_promotion.outro_pending'));
        };

        $cancelled = static function () use ($details, $name, $title): MailMessage {
            $message = (new MailMessage)
                ->subject(__('game-tables::emails.table_cancelled.subject', ['tableTitle' => $title]))
                ->greeting(__('game-tables::emails.table_cancelled.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.table_cancelled.intro', ['tableTitle' => $title]))
                ->line(__('game-tables::emails.table_cancelled.details'));
            $details($message, 'game-tables::emails.table_cancelled');

            return $message->line(__('game-tables::emails.table_cancelled.outro'));
        };

        $rejected = static function (?string $reason) use ($details, $name, $title): MailMessage {
            $message = (new MailMessage)
                ->subject(__('game-tables::emails.rejection.subject', ['tableTitle' => $title]))
                ->greeting(__('game-tables::emails.rejection.greeting', ['name' => $name]))
                ->line(__('game-tables::emails.rejection.intro', ['tableTitle' => $title]));
            $details($message, 'game-tables::emails.rejection');
            if ($reason !== null) {
                $message->line(__('game-tables::emails.rejection.reason', ['reason' => $reason]));
            }

            return $message->line('')->line(__('game-tables::emails.rejection.outro'));
        };

        return match ($mail) {
            'registration-confirmed' => [$this->registration(ParticipantStatus::Confirmed, $v), $registration('confirmed', __('game-tables::emails.registration_status.confirmed'), true)],
            'registration-waiting' => [$this->registration(ParticipantStatus::WaitingList, $v), $registration('waiting_list', __('game-tables::emails.registration_status.waiting_list', ['position' => '3']), false)],
            'registration-pending' => [$this->registration(ParticipantStatus::Pending, $v), $registration('pending', __('game-tables::emails.registration_status.pending'), false)],
            'guest-confirmed' => [$this->guestRegistration(ParticipantStatus::Confirmed, $v), $guest('confirmed', __('game-tables::emails.registration_status.confirmed'))],
            'guest-pending' => [$this->guestRegistration(ParticipantStatus::Pending, $v), $guest('pending', __('game-tables::emails.registration_status.pending'))],
            'participant-confirmed' => [new ParticipantConfirmedNotification($name, self::TABLE_ID, $title, self::DATE, $location), $confirmed(false)],
            'participant-confirmed-bare' => [new ParticipantConfirmedNotification($name, self::TABLE_ID, $title, null, null), $confirmed(true)],
            'reminder' => [$this->reminder(false, $v), $reminder(false)],
            'reminder-guest' => [$this->reminder(true, $v), $reminder(true)],
            'session' => [$this->sessionMail(false, $v), $session(false)],
            'session-waiting' => [$this->sessionMail(true, $v), $session(true)],
            'promotion' => [new WaitingListPromotionNotification($name, self::TABLE_ID, $title, self::DATE, $location), $promotion(true)],
            'promotion-pending' => [new WaitingListPromotionNotification($name, self::TABLE_ID, $title, self::DATE, $location, confirmed: false), $promotion(false)],
            'cancelled' => [new TableCancelledNotification($name, $title, self::DATE, $location, self::TABLE_ID), $cancelled()],
            'rejected' => [new ParticipantRejectedNotification($name, $title, self::DATE, $location, $v['reason'], self::TABLE_ID), $rejected($v['reason'])],
            'rejected-no-reason' => [new ParticipantRejectedNotification($name, $title, self::DATE, $location, null, self::TABLE_ID), $rejected(null)],
            default => throw new InvalidArgumentException("Unknown mail {$mail}"),
        };
    }

    /**
     * @param  array{name: string, title: string, location: string}  $v
     */
    private function registration(ParticipantStatus $status, array $v = ['name' => self::NAME, 'title' => self::TITLE, 'location' => self::LOCATION]): RegistrationConfirmation
    {
        return new RegistrationConfirmation($v['name'], self::TABLE_ID, $v['title'], self::DATE, $v['location'], 'player', $status, $status === ParticipantStatus::WaitingList ? 3 : null);
    }

    /**
     * @param  array{name: string, title: string, location: string}  $v
     */
    private function guestRegistration(ParticipantStatus $status, array $v = ['name' => self::NAME, 'title' => self::TITLE, 'location' => self::LOCATION]): GuestRegistrationConfirmation
    {
        return new GuestRegistrationConfirmation($v['name'], self::TABLE_ID, $v['title'], self::DATE, $v['location'], self::TOKEN, 'spectator', $status);
    }

    private function participantConfirmed(): ParticipantConfirmedNotification
    {
        return new ParticipantConfirmedNotification(self::NAME, self::TABLE_ID, self::TITLE, self::DATE, self::LOCATION);
    }

    /**
     * @param  array{name: string, title: string, location: string}  $v
     */
    private function reminder(bool $guest, array $v = ['name' => self::NAME, 'title' => self::TITLE, 'location' => self::LOCATION]): TableReminderNotification
    {
        return new TableReminderNotification(
            participantName: $guest ? '' : $v['name'],
            tableTitle: $v['title'],
            tableSlug: 'la-cripta-olvidada',
            tableDate: self::DATE,
            tableLocation: $v['location'],
            cancellationToken: $guest ? self::TOKEN : null,
            tableId: self::TABLE_ID,
        );
    }

    /**
     * @param  array{name: string, title: string, location: string, campaign: string}  $v
     */
    private function sessionMail(bool $waiting, array $v = ['name' => self::NAME, 'title' => self::TITLE, 'location' => self::LOCATION, 'campaign' => 'Crónicas del norte']): CampaignSessionScheduledNotification
    {
        return new CampaignSessionScheduledNotification($v['name'], $v['campaign'], self::TABLE_ID, $v['title'], self::DATE, $v['location'], $waiting, self::CAMPAIGN_ID);
    }

    private function cancelled(): TableCancelledNotification
    {
        return new TableCancelledNotification(self::NAME, self::TITLE, self::DATE, self::LOCATION, self::TABLE_ID);
    }

    private function rejected(?string $reason): ParticipantRejectedNotification
    {
        return new ParticipantRejectedNotification(self::NAME, self::TITLE, self::DATE, self::LOCATION, $reason, self::TABLE_ID);
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    private function save(string $class, MailContentDocument $document): void
    {
        $this->app->make(MailContentStoreInterface::class)->save($this->app->make($class)->key(), $document);
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
