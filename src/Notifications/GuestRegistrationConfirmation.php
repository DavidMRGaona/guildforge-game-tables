<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications;

use App\Notifications\Support\EditableMailMessage;
use App\Notifications\Support\LiteralMailLine;
use App\Notifications\Support\ParticipantInformationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Notifications\Concerns\DescribesRegistrationStatus;
use Modules\GameTables\Notifications\Concerns\TellsGuestDataUse;
use Modules\GameTables\Notifications\Concerns\UsesEditableContent;
use Modules\GameTables\Notifications\EditableMails\RegistrationEditableMail;

final class GuestRegistrationConfirmation extends Notification implements ShouldQueue
{
    use DescribesRegistrationStatus;
    use Queueable;
    use TellsGuestDataUse;
    use UsesEditableContent;

    public function __construct(
        private readonly string $firstName,
        private readonly string $tableId,
        private readonly string $tableTitle,
        private readonly ?string $tableDate,
        private readonly ?string $tableLocation,
        private readonly string $cancellationToken,
        private readonly string $role,
        private readonly ParticipantStatus $status,
        private readonly ?int $waitingListPosition = null,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification: the same editable mail as an account's
     * registration (game-tables#376), with the guest's cancellation link and privacy notice.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $tableUrl = url("/mesas/{$this->tableId}");
        $cancelUrl = route('gametables.cancel-confirmation', ['token' => $this->cancellationToken]);
        $roleLabel = $this->role === 'player'
            ? __('game-tables::emails.guest_confirmation.role_player')
            : __('game-tables::emails.guest_confirmation.role_spectator');

        $content = $this->editableContent(RegistrationEditableMail::KEY, [
            'name' => $this->firstName,
            'site' => $this->siteName(),
            'table' => $this->tableTitle,
            'date' => $this->tableDate ?? '',
            'location' => $this->tableLocation ?? '',
            'role' => $roleLabel,
            'status' => $this->registrationStatusLabel($this->status),
            'table_url' => $tableUrl,
        ]);

        $message = EditableMailMessage::subject(new MailMessage, $content, $this->registrationStatusSubject($this->status, $this->tableTitle));

        LiteralMailLine::greeting($message, 'game-tables::emails.guest_confirmation.greeting', ['name' => $this->firstName])
            ->line(__('game-tables::emails.guest_confirmation.intro', ['role' => $roleLabel]))
            ->line($this->registrationStatusLine($this->status, $this->waitingListPosition))
            ->line(__('game-tables::emails.guest_confirmation.details'));

        // Add table details
        $message->line(LiteralMailLine::labelled(__('game-tables::emails.guest_confirmation.table_title'), $this->tableTitle));

        if ($this->tableDate !== null) {
            $message->line('**'.__('game-tables::emails.guest_confirmation.table_date').':** '.$this->tableDate);
        }

        if ($this->tableLocation !== null) {
            $message->line(LiteralMailLine::labelled(__('game-tables::emails.guest_confirmation.table_location'), $this->tableLocation));
        }

        // As on the page: a spot or the waiting list reads it, a pending registration does not yet
        if (in_array($this->status, [ParticipantStatus::Confirmed, ParticipantStatus::WaitingList], true)) {
            ParticipantInformationMail::addTo($message, $this->participantInformation($this->tableId));
        }

        EditableMailMessage::body($message, $content, static fn (MailMessage $mail): MailMessage => $mail);

        $message->action(__('game-tables::emails.guest_confirmation.view_table'), $tableUrl);
        EditableMailMessage::extraButtons($message, $content);

        $message->line('')
            ->line(__('game-tables::emails.guest_confirmation.cancel_intro'))
            ->line('['.__('game-tables::emails.guest_confirmation.cancel_button').']('.$cancelUrl.')');

        // A guest's mail has no closing line of its own: the association's goes before the privacy notice
        EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail);

        return $message
            ->line('')
            ->line($this->guestDataLine('guest_confirmation.gdpr_notice'));
    }
}
