<?php

declare(strict_types=1);

namespace Modules\GameTables\Console\Commands;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\GameTables\Infrastructure\PersonalData\PastGuestAnonymizer;

final class AnonymizeGuestsCommand extends Command
{
    protected $signature = 'game-tables:anonymize-guests';

    protected $description = 'Take the names out of the guests and external directors of tables and campaigns past the retention period';

    public function handle(RetentionPolicyInterface $retention, PastGuestAnonymizer $anonymizer, TimezoneServiceInterface $timezone): int
    {
        // Whatever the period says, or if it cannot be read: it only goes over rows erased already
        $leftoversErased = $anonymizer->eraseLeftovers();

        if (! $leftoversErased) {
            $this->warn('What was written again on erased rows could not be erased.');
        }

        try {
            $period = $retention->guestAnonymization();
        } catch (RetentionPolicyUnavailableException) {
            // Erasing is not undone: nothing goes until the period can be read
            $this->warn('The retention period cannot be read: nothing was anonymized.');

            return self::FAILURE;
        }

        if (! $period instanceof RetentionPeriod) {
            $this->info('The retention period of guests is switched off: nothing was anonymized.');

            return self::SUCCESS;
        }

        // Whole days on the site's calendar: across a clock change the time of day stays the same
        $counts = $anonymizer->endedBefore($period->before($timezone->toDisplay(CarbonImmutable::now())));

        $this->info(sprintf(
            'Anonymized %d guest registration(s) and %d external director(s), failed %d.',
            $counts['guests'],
            $counts['directors'],
            $counts['failed'] + ($leftoversErased ? 0 : 1),
        ));

        return self::SUCCESS;
    }
}
