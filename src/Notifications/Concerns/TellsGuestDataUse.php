<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\Concerns;

use Modules\GameTables\Infrastructure\Legal\PrivacyPolicyLink;

/**
 * The last line of the mails to guests. Looked up when the mail goes out: it names the privacy policy only
 * while there is one to read.
 */
trait TellsGuestDataUse
{
    private function guestDataLine(string $withPolicy): string
    {
        return (string) (app(PrivacyPolicyLink::class)->url() !== null
            ? __('game-tables::emails.'.$withPolicy)
            : __('game-tables::emails.guest_data_use'));
    }
}
