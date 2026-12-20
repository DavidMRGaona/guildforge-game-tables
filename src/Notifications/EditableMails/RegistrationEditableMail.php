<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Notifications\GuestRegistrationConfirmation;
use Modules\GameTables\Notifications\RegistrationConfirmation;

/**
 * The mail sent right after signing up for a table, with an account or as a guest, whatever the
 * result (a spot, the waiting list or pending the game master): one mail for the person, so one
 * customization covers every version.
 */
final readonly class RegistrationEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.registration';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [
            ...$this->tablePlaceholders(),
            $this->placeholder('role'),
            $this->placeholder('status'),
            $this->placeholder('table_url', isLink: true),
        ];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.registration_status.subject', ['status' => '{{status}}', 'tableTitle' => '{{table}}']);
    }

    public function defaultSignOff(): string
    {
        return __('game-tables::emails.user_confirmation.outro');
    }

    public function variants(): array
    {
        return [
            'account' => $this->variant('account_confirmed'),
            'waiting_list' => $this->variant('account_waiting_list'),
            'pending' => $this->variant('account_pending'),
            'guest' => $this->variant('guest'),
        ];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        if ($variant === 'guest') {
            return (new GuestRegistrationConfirmation(
                $sample->name, ParticipantMailSample::TABLE_ID, $sample->table, $sample->date, $sample->location,
                ParticipantMailSample::CANCELLATION_TOKEN, 'player', ParticipantStatus::Confirmed,
            ))->previewing($document)->toMail(new AnonymousNotifiable);
        }

        $status = match ($variant) {
            'waiting_list' => ParticipantStatus::WaitingList,
            'pending' => ParticipantStatus::Pending,
            default => ParticipantStatus::Confirmed,
        };

        return (new RegistrationConfirmation(
            $sample->name, ParticipantMailSample::TABLE_ID, $sample->table, $sample->date, $sample->location,
            'player', $status, $status === ParticipantStatus::WaitingList ? 2 : null,
        ))->previewing($document)->toMail(new AnonymousNotifiable);
    }
}
