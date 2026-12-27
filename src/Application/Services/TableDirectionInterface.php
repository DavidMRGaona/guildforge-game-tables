<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

/**
 * Who directs a table now, and so manages it and hears about it: its own game masters and those who direct
 * its campaign today, not excluded, that have an account. Not whoever a played session only keeps written
 * down (GameTableModel::effective_game_masters).
 */
interface TableDirectionInterface
{
    public function isDirector(string $gameTableId, string $userId): bool;

    /**
     * Unique ids of the active accounts that direct the table.
     *
     * @return list<string>
     */
    public function directorUserIds(string $gameTableId): array;

    /**
     * @return list<string>
     */
    public function tableIdsDirectedBy(string $userId): array;
}
