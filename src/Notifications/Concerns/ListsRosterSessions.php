<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\Concerns;

use App\Notifications\Support\LiteralMailLine;
use Closure;

trait ListsRosterSessions
{
    /**
     * One line per session: «Title» — date, plus the waiting-list note when the member is waiting.
     * The title is the directors' text: literal, never Markdown. An empty list yields the "no
     * sessions yet" line.
     *
     * @param  list<array{title: string, date: string, waiting: bool}>  $sessions
     * @return list<string|LiteralMailLine>
     */
    protected function sessionLines(array $sessions): array
    {
        if ($sessions === []) {
            return [__('game-tables::emails.campaign_sessions.no_sessions')];
        }

        return array_map(
            static function (array $session): string|LiteralMailLine {
                $after = '" — '.$session['date']
                    .($session['waiting'] ? __('game-tables::emails.campaign_sessions.waiting_suffix') : '');

                return LiteralMailLine::of(static fn (Closure $literal): string => '"'.$literal($session['title']).$after);
            },
            $sessions,
        );
    }
}
