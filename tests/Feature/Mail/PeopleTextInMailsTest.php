<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Mail;

use App\Notifications\Support\EscapesMarkdown;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Filament\Resources\CampaignResource;
use Modules\GameTables\Filament\Resources\GameTableResource;
use Modules\GameTables\Notifications\CampaignInvitationAcceptedNotification;
use Modules\GameTables\Notifications\CampaignInvitationNotification;
use Modules\GameTables\Notifications\CampaignJoinRequestAcceptedNotification;
use Modules\GameTables\Notifications\CampaignJoinRequestReceivedNotification;
use Modules\GameTables\Notifications\CampaignJoinRequestRejectedNotification;
use Modules\GameTables\Notifications\CampaignModerationApprovedNotification;
use Modules\GameTables\Notifications\CampaignModerationRejectedNotification;
use Modules\GameTables\Notifications\CampaignModerationSubmittedNotification;
use Modules\GameTables\Notifications\CampaignPlayerLeftNotification;
use Modules\GameTables\Notifications\CampaignRosterAddedNotification;
use Modules\GameTables\Notifications\CampaignRosterRemovedNotification;
use Modules\GameTables\Notifications\CampaignSessionAbsenceNotification;
use Modules\GameTables\Notifications\CampaignSessionScheduledNotification;
use Modules\GameTables\Notifications\CancellationConfirmation;
use Modules\GameTables\Notifications\GuestCancellationConfirmation;
use Modules\GameTables\Notifications\GuestEmailConfirmationRequest;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;
use Modules\GameTables\Notifications\GuestRegistrationExpiredNotification;
use Modules\GameTables\Notifications\ModerationApprovedNotification;
use Modules\GameTables\Notifications\ModerationRejectedNotification;
use Modules\GameTables\Notifications\ModerationSubmittedNotification;
use Modules\GameTables\Notifications\OrganizationCancellationNotification;
use Modules\GameTables\Notifications\ParticipantCancelledNotification;
use Modules\GameTables\Notifications\ParticipantConfirmedNotification;
use Modules\GameTables\Notifications\ParticipantRegisteredNotification;
use Modules\GameTables\Notifications\ParticipantRejectedNotification;
use Modules\GameTables\Notifications\RegistrationConfirmation;
use Modules\GameTables\Notifications\TableCancelledNotification;
use Modules\GameTables\Notifications\TableReminderNotification;
use Modules\GameTables\Notifications\WaitingListPromotionGmNotification;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What people write (names, titles, places, reasons, notes) is text in every mail of the module
 * (game-tables#381): in the HTML part it never opens a link, an image or emphasis, and in the plain
 * text part it reads as written, with no backslashes.
 */
final class PeopleTextInMailsTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    /** Every kind of Markdown and HTML a person could type, with no quote or ampersand */
    private const string HOSTILE = '[x](https://example.com) *a* _b_ <script>alert(1)</script> <https://evil.example> ![i](https://example.com/i.png) `code` back\\slash #1 ~~c~~';

    /** Punctuation people use every day, which EscapesMarkdown still escapes */
    private const string ORDINARY = 'Ana-María (2.ª parte) #1, sala 1.2!';

    private const string TABLE_ID = '0193a7c4-5f1e-7a3b-9c2d-1e2f3a4b5c6d';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        app()->setLocale('es');

        // The mails to moderators link to the panel
        $this->registerOnAdminPanel([GameTableResource::class, CampaignResource::class]);
    }

    /**
     * Each mail with each value a person writes in it.
     *
     * @return array<string, array{string, string}>
     */
    public static function values(): array
    {
        $fields = [
            'registration' => ['name', 'title', 'location'],
            'guest registration' => ['name', 'title', 'location'],
            'participant confirmed' => ['name', 'title', 'location'],
            'spot available' => ['name', 'title', 'location'],
            'table cancelled' => ['name', 'title', 'location'],
            'reminder' => ['name', 'title', 'location'],
            'registration rejected' => ['name', 'title', 'location', 'text'],
            'cancellation' => ['name', 'title', 'location'],
            'guest cancellation' => ['name', 'title', 'location'],
            'organization cancellation' => ['name', 'title', 'location'],
            'participant registered' => ['name', 'title', 'location'],
            'participant cancelled' => ['name', 'title', 'location'],
            'spot taken from the waiting list' => ['name', 'title', 'location'],
            'guest email confirmation' => ['name', 'title'],
            'guest registration expired' => ['name', 'title'],
            'table approved' => ['name', 'title', 'text'],
            'table not approved' => ['name', 'title', 'text'],
            'table submitted' => ['title', 'other'],
            'campaign session' => ['name', 'campaign', 'title', 'location'],
            'session absence' => ['name', 'campaign', 'title', 'location'],
            'campaign approved' => ['name', 'campaign', 'text'],
            'campaign not approved' => ['name', 'campaign', 'text'],
            'campaign submitted' => ['campaign', 'other'],
            'campaign invitation' => ['campaign', 'other'],
            'campaign invitation accepted' => ['name', 'campaign', 'other'],
            'join request received' => ['name', 'campaign', 'other', 'text'],
            'join request accepted' => ['name', 'campaign', 'session'],
            'join request rejected' => ['name', 'campaign', 'text'],
            'added to the roster' => ['name', 'campaign', 'session'],
            'removed from the roster' => ['name', 'campaign'],
            'player left' => ['name', 'campaign', 'other'],
        ];

        $cases = [];

        foreach ($fields as $mail => $names) {
            foreach ($names as $field) {
                $cases["{$mail}: {$field}"] = [$mail, $field];
            }
        }

        return $cases;
    }

    #[DataProvider('values')]
    public function test_markdown_a_person_wrote_is_text_in_both_parts(string $mail, string $field): void
    {
        $message = $this->mail($mail, [$field => self::HOSTILE]);
        $html = (string) $message->render();
        $read = $this->readable($html);
        $text = $this->text($message);

        $this->assertStringContainsString(self::HOSTILE, $read, 'HTML');
        $this->assertStringContainsString(self::HOSTILE, $text, 'plain text');

        // Escaped once, never twice: no backslash shows in either part
        $this->assertStringNotContainsString(EscapesMarkdown::escape(self::HOSTILE), $read, 'HTML');
        $this->assertStringNotContainsString(EscapesMarkdown::escape(self::HOSTILE), $text, 'plain text');

        $this->assertStringNotContainsString('href="https://example.com', $html);
        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<em', $html);
        $this->assertStringNotContainsString('<code', $html);
        $this->assertStringNotContainsString('<del', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    #[DataProvider('values')]
    public function test_everyday_punctuation_reads_as_written(string $mail, string $field): void
    {
        $message = $this->mail($mail, [$field => self::ORDINARY]);

        $this->assertStringContainsString(self::ORDINARY, $this->readable((string) $message->render()), 'HTML');
        $this->assertStringContainsString(self::ORDINARY, $this->text($message), 'plain text');
        $this->assertStringNotContainsString('\\', $this->text($message), 'plain text');
    }

    public function test_line_breaks_in_a_name_never_break_the_greeting(): void
    {
        $message = $this->mail('registration', ['name' => "Ana\n# *María*"]);

        $this->assertStringContainsString('¡Hola, Ana # *María*!', $this->text($message));
        $this->assertStringContainsString('¡Hola, Ana # *María*!', $this->readable((string) $message->render()));
    }

    /**
     * @param  array<string, string>  $values
     */
    private function mail(string $mail, array $values): MailMessage
    {
        $v = $values + [
            'name' => 'Ana',
            'title' => 'La cripta olvidada',
            'location' => 'Sala 2',
            'campaign' => 'Crónicas del norte',
            'other' => 'Bea',
            'text' => 'Ya está completa',
            'session' => 'Sesión 1',
        ];
        $date = '15/02/2026 18:00';
        $sessions = [['title' => $v['session'], 'date' => $date, 'waiting' => false]];

        $notification = match ($mail) {
            'registration' => new RegistrationConfirmation($v['name'], self::TABLE_ID, $v['title'], $date, $v['location'], 'player', ParticipantStatus::Confirmed),
            'guest registration' => new GuestRegistrationConfirmation($v['name'], self::TABLE_ID, $v['title'], $date, $v['location'], 'token', 'player', ParticipantStatus::Confirmed),
            'participant confirmed' => new ParticipantConfirmedNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'spot available' => new WaitingListPromotionNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'table cancelled' => new TableCancelledNotification($v['name'], $v['title'], $date, $v['location'], self::TABLE_ID),
            'reminder' => new TableReminderNotification($v['name'], $v['title'], 'la-cripta', $date, $v['location'], null, self::TABLE_ID),
            'registration rejected' => new ParticipantRejectedNotification($v['name'], $v['title'], $date, $v['location'], $v['text'], self::TABLE_ID),
            'cancellation' => new CancellationConfirmation($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'guest cancellation' => new GuestCancellationConfirmation($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'organization cancellation' => new OrganizationCancellationNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location'], true),
            'participant registered' => new ParticipantRegisteredNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location'], 'player'),
            'participant cancelled' => new ParticipantCancelledNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'spot taken from the waiting list' => new WaitingListPromotionGmNotification($v['name'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'guest email confirmation' => new GuestEmailConfirmationRequest($v['name'], $v['title'], $date, 'https://guildforge.test/confirmar', true, $date),
            'guest registration expired' => new GuestRegistrationExpiredNotification($v['name'], $v['title'], 'https://guildforge.test/mesas/la-cripta'),
            'table approved' => new ModerationApprovedNotification(self::TABLE_ID, $v['title'], $v['name'], $v['text']),
            'table not approved' => new ModerationRejectedNotification(self::TABLE_ID, $v['title'], $v['name'], $v['text'], 'la-cripta'),
            'table submitted' => new ModerationSubmittedNotification(self::TABLE_ID, $v['title'], $v['other']),
            'campaign session' => new CampaignSessionScheduledNotification($v['name'], $v['campaign'], self::TABLE_ID, $v['title'], $date, $v['location'], false),
            'session absence' => new CampaignSessionAbsenceNotification($v['name'], $v['campaign'], self::TABLE_ID, $v['title'], $date, $v['location']),
            'campaign approved' => new CampaignModerationApprovedNotification($v['campaign'], 'cronicas', $v['name'], $v['text']),
            'campaign not approved' => new CampaignModerationRejectedNotification(self::TABLE_ID, $v['campaign'], $v['name'], $v['text']),
            'campaign submitted' => new CampaignModerationSubmittedNotification(self::TABLE_ID, $v['campaign'], $v['other']),
            'campaign invitation' => new CampaignInvitationNotification($v['other'], $v['campaign'], 'cronicas', 'token', $date),
            'campaign invitation accepted' => new CampaignInvitationAcceptedNotification($v['name'], self::TABLE_ID, $v['campaign'], $v['other']),
            'join request received' => new CampaignJoinRequestReceivedNotification($v['name'], self::TABLE_ID, $v['campaign'], $v['other'], $v['text']),
            'join request accepted' => new CampaignJoinRequestAcceptedNotification($v['name'], $v['campaign'], 'cronicas', $sessions),
            'join request rejected' => new CampaignJoinRequestRejectedNotification($v['name'], $v['campaign'], 'cronicas', $v['text']),
            'added to the roster' => new CampaignRosterAddedNotification($v['name'], $v['campaign'], 'cronicas', $sessions),
            'removed from the roster' => new CampaignRosterRemovedNotification($v['name'], $v['campaign'], 'cronicas'),
            'player left' => new CampaignPlayerLeftNotification($v['name'], self::TABLE_ID, $v['campaign'], $v['other']),
            default => throw new InvalidArgumentException("Unknown mail {$mail}"),
        };

        return $notification->toMail(new AnonymousNotifiable);
    }

    /** What a person reads in the HTML part: no tags, entities decoded */
    private function readable(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
