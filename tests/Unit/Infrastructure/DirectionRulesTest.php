<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Whoever directed a session is not whoever manages it (game-tables#417). Each place that reads the first
 * is here with its reason: a permission, a notice or a way into something private never is one.
 */
final class DirectionRulesTest extends TestCase
{
    private const string WHO_DIRECTED_IT = '/effective_game_masters|loadedEffectiveGameMasters\(|loadedMainGameMaster\(|(?<!\$this)->(?:directedBy|withDirector)\(/';

    /** @var array<string, string> */
    private const array NAMES_WHO_DIRECTED_IT = [
        'Infrastructure/Activity/AnnouncesActivityChanges.php' => 'Whose facts change',
        'Infrastructure/Activity/SessionActivitySource.php' => 'Who ran it, for the achievements',
        'Infrastructure/Calendar/GameTableAttendanceSource.php' => 'Their own calendar, of what the public one shows',
        'Infrastructure/EventParticipants/GameTableEventParticipantSource.php' => 'Who was at the event, as its players',
        'Infrastructure/PeriodActivities/TablePeriodActivities.php' => 'Who ran it, for the yearly report',
        'Infrastructure/Persistence/Eloquent/Models/GameTableModel.php' => 'The rule itself',
        'Infrastructure/PersonalData/PersonalDataEraser.php' => 'Whose texts they were',
        'Infrastructure/Services/CampaignQueryService.php' => 'The cards of the sessions',
        'Infrastructure/Services/GameTableQueryService.php' => 'The page and the cards',
        'Infrastructure/Services/ProfileActivityQuery.php' => 'The published tables they ran, on their profile',
    ];

    public function test_every_place_that_reads_who_directed_a_table_was_thought_about(): void
    {
        $src = dirname(__DIR__, 3).'/src/';
        $found = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $code = $file->getExtension() === 'php' ? preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($file->getPathname())) : '';

            if (preg_match(self::WHO_DIRECTED_IT, (string) $code) === 1) {
                $found[] = substr($file->getPathname(), strlen($src));
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::NAMES_WHO_DIRECTED_IT), $found);
    }
}
