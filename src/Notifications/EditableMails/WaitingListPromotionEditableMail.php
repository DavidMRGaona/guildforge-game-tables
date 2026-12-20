<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\GameTables\Notifications\WaitingListPromotionNotification;

/**
 * The mail sent to whoever was on the waiting list when a spot frees up, confirmed at once or
 * pending the game master; to an account or a guest.
 */
final readonly class WaitingListPromotionEditableMail extends ParticipantEditableMail
{
    public const string KEY = 'game-tables.waiting_list_promotion';

    public function key(): string
    {
        return self::KEY;
    }

    public function placeholders(): array
    {
        return [...$this->tablePlaceholders(), $this->placeholder('table_url', isLink: true)];
    }

    public function defaultSubject(): string
    {
        return __('game-tables::emails.waiting_list_promotion.subject', ['tableTitle' => '{{table}}']);
    }

    public function variants(): array
    {
        return ['confirmed' => $this->variant('promotion_confirmed'), 'pending' => $this->variant('promotion_pending')];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $sample = ParticipantMailSample::make();

        return (new WaitingListPromotionNotification(
            $sample->name, ParticipantMailSample::TABLE_ID, $sample->table, $sample->date, $sample->location,
            confirmed: $variant !== 'pending',
        ))->previewing($document)->toMail(new AnonymousNotifiable);
    }
}
