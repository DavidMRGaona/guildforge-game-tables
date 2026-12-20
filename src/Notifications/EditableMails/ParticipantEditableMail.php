<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\EditableMails;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\DTOs\EditableMailSlotsDTO;
use App\Application\Mail\Content\DTOs\MailPlaceholderDTO;
use App\Domain\Mail\Content\MailButton;

/**
 * What the mails people taking part in a table receive have in common as editable mails
 * (game-tables#376): the association may change the subject, add its own text after the table's
 * data, change the closing line and, except in «only text» mails, add two buttons of its own. The
 * greeting, the lines with the table's data and the «Ver mesa» button stay the module's.
 */
abstract readonly class ParticipantEditableMail implements EditableMailInterface
{
    private const string MODULE_PREFIX = 'game-tables.';

    public function label(): string
    {
        return __($this->editableTranslation('label'));
    }

    public function description(): string
    {
        return __($this->editableTranslation('description'));
    }

    public function slots(): EditableMailSlotsDTO
    {
        return new EditableMailSlotsDTO(subject: true, body: true, signOff: true, mainButton: false, extraButtons: $this->offersButtons());
    }

    public function defaultBody(): string
    {
        return '';
    }

    public function defaultSignOff(): string
    {
        return '';
    }

    public function defaultMainButton(): ?MailButton
    {
        return null;
    }

    public function variants(): array
    {
        return [];
    }

    /**
     * Whether the association may add buttons of its own; «only text» otherwise.
     */
    protected function offersButtons(): bool
    {
        return true;
    }

    /**
     * Who, the site, and the table: what every one of these mails knows. The name may be empty
     * (a guest registered without one is greeted without it) and so may the date (notifications
     * carry it as optional).
     *
     * @return list<MailPlaceholderDTO>
     */
    protected function tablePlaceholders(): array
    {
        return [
            $this->placeholder('name', mayBeEmpty: true),
            $this->placeholder('site'),
            $this->placeholder('table'),
            $this->placeholder('date', mayBeEmpty: true),
            $this->placeholder('location', mayBeEmpty: true),
        ];
    }

    protected function placeholder(string $name, bool $isLink = false, bool $mayBeEmpty = false): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO(
            $name,
            __('game-tables::emails.editable.placeholders.'.$name),
            isLink: $isLink,
            mayBeEmpty: $mayBeEmpty,
        );
    }

    protected function variant(string $name): string
    {
        return __('game-tables::emails.editable.variants.'.$name);
    }

    /**
     * The panel's texts of this mail, `registration` for `game-tables.registration`.
     */
    private function editableTranslation(string $line): string
    {
        return 'game-tables::emails.editable.'.substr($this->key(), strlen(self::MODULE_PREFIX)).'.'.$line;
    }
}
