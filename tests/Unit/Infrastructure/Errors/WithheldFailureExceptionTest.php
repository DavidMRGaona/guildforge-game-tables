<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Unit\Infrastructure\Errors;

use Illuminate\Database\QueryException;
use LogicException;
use Modules\GameTables\Domain\Exceptions\WithheldFailureException;
use PDOException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class WithheldFailureExceptionTest extends TestCase
{
    public function test_it_tells_what_failed_by_ids_class_and_code_and_nothing_else(): void
    {
        $cause = new QueryException('pgsql', 'insert into t values (?)', ['Jane Roe'], $this->pdoException('23505'));

        $failure = WithheldFailureException::from($cause, 'The history could not be written', ['participant_id' => 'p-1', 'game_table_id' => 't-1']);

        $this->assertSame(
            'The history could not be written (participant_id p-1, game_table_id t-1): '.QueryException::class.' [23505]',
            $failure->getMessage(),
        );
        $this->assertNull($failure->getPrevious());
    }

    public function test_a_cause_without_a_code_says_only_its_class(): void
    {
        $failure = WithheldFailureException::from(new LogicException('Jane Roe'), 'It failed', ['user_id' => 'u-1']);

        $this->assertSame('It failed (user_id u-1): LogicException', $failure->getMessage());
    }

    // An anonymous class is named after the path of the file that declares it
    public function test_an_anonymous_cause_never_says_a_server_path(): void
    {
        $failure = WithheldFailureException::from(new class('x') extends RuntimeException {}, 'It failed', []);

        $this->assertSame('It failed: RuntimeException@anonymous', $failure->getMessage());
    }

    // «Errores» groups by file and line: two faults reported from the same place stay apart
    public function test_it_points_at_the_line_that_failed_not_at_the_one_reporting_it(): void
    {
        $cause = new RuntimeException('x');

        $failure = WithheldFailureException::from($cause, 'It failed', []);

        $this->assertSame(__FILE__, $failure->getFile());
        $this->assertSame($cause->getLine(), $failure->getLine());
    }

    /**
     * report($e) writes the message of whatever failed, with the values of a query in it.
     */
    public function test_no_code_of_the_module_reports_a_caught_failure_as_it_comes(): void
    {
        $src = dirname(__DIR__, 4).'/src';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || $file->getFilename() === 'WithheldFailures.php') {
                continue;
            }
            if (preg_match('/(?<![\w>:$\\\\])\\\\?(?:report|rescue|report_if|report_unless)\(/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = substr($file->getPathname(), strlen($src) + 1);
            }
        }

        $this->assertSame([], $found, 'Report it through WithheldFailures::report()');
    }

    private function pdoException(string $state): PDOException
    {
        return new class($state) extends PDOException
        {
            public function __construct(string $state)
            {
                parent::__construct('Key (first_name)=(Jane Roe) already exists.');
                $this->code = $state;
            }
        };
    }
}
