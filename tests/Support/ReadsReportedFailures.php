<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Support;

use App\Application\SystemErrors\Services\SystemErrorRecorderInterface;
use Illuminate\Log\Logger as LogChannel;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Domain\Exceptions\WithheldFailureException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use RuntimeException;
use Throwable;

/**
 * What a reported failure really leaves: the text written to the log, trace and previous exceptions
 * included, and what the core's «Errores» page is given. Exceptions::fake() would stop before both.
 */
trait ReadsReportedFailures
{
    private const string GUEST_NAME = 'Jane Roe';

    private const string GUEST_EMAIL = 'jane.roe@example.test';

    /** @var SystemErrorRecorderInterface&object{seen: list<Throwable>} */
    private SystemErrorRecorderInterface $recorder;

    protected function readReportedFailures(): void
    {
        config()->set('logging.channels.reported', ['driver' => 'monolog', 'handler' => TestHandler::class]);
        config()->set('logging.default', 'reported');

        $this->recorder = new class implements SystemErrorRecorderInterface
        {
            /** @var list<Throwable> */
            public array $seen = [];

            public function reported(Throwable $exception): void
            {
                $this->seen[] = $exception;
            }

            public function jobFailed(Throwable $exception, string $job): void
            {
                $this->seen[] = $exception;
            }
        };
        $this->app->instance(SystemErrorRecorderInterface::class, $this->recorder);
    }

    /** What a query or a mail server says when it fails: with the values it was given */
    protected function failureNamingSomebody(): RuntimeException
    {
        return new RuntimeException(sprintf(
            'Failing row contains (%s, %s).',
            self::GUEST_NAME,
            self::GUEST_EMAIL,
            // As a query exception, whose previous one repeats the values
        ), 0, new RuntimeException(self::GUEST_EMAIL));
    }

    /**
     * One failure reported for each group of ids, to the log and to «Errores», naming nobody.
     *
     * @param  list<array<string, string>>  $failures
     * @param  class-string<Throwable>  $cause
     */
    protected function assertFailuresReportedNamingNobody(array $failures, string $cause = RuntimeException::class): void
    {
        $this->assertCount(count($failures), $this->recorder->seen);
        $log = $this->writtenLog();

        foreach ($failures as $index => $ids) {
            $reported = $this->recorder->seen[$index];
            $this->assertInstanceOf(WithheldFailureException::class, $reported);
            $this->assertNull($reported->getPrevious());
            $this->assertStringContainsString($cause, $reported->getMessage());
            $this->assertStringContainsString($reported->getMessage(), $log);
            foreach ($ids as $name => $id) {
                $this->assertStringContainsString($name.' '.$id, $reported->getMessage());
            }
        }

        foreach ([self::GUEST_NAME, self::GUEST_EMAIL] as $personal) {
            $this->assertStringNotContainsString($personal, $log);
        }
    }

    protected function writtenLog(): string
    {
        $channel = Log::channel('reported');
        $this->assertInstanceOf(LogChannel::class, $channel);
        $logger = $channel->getLogger();
        $this->assertInstanceOf(Logger::class, $logger);
        $handler = $logger->getHandlers()[0] ?? null;
        $this->assertInstanceOf(TestHandler::class, $handler);

        return implode("\n", array_map(
            static fn (LogRecord $record): string => is_string($record->formatted) ? $record->formatted : '',
            $handler->getRecords(),
        ));
    }
}
