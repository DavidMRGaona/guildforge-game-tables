<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

/**
 * «Información para los inscritos» of tables and campaigns (game-tables#376, core#1006): what each
 * one tells the people taking part, in its mails and on its page. A campaign session has none of
 * its own: it uses its campaign's text.
 */
interface ParticipantInformationServiceInterface
{
    /**
     * The text the people taking part in a table get, as written: its campaign's for a session;
     * null when there is none or the table does not exist.
     */
    public function forTable(string $gameTableId): ?string;

    public function forCampaign(string $campaignId): ?string;

    /**
     * Who reads it on the table's page: confirmed or waiting registrations, whoever directs or
     * created the table and, for a session, its campaign's roster and direction. Never visitors.
     */
    public function seesForTable(string $gameTableId, ?string $userId): bool;

    /**
     * Who reads it on the campaign's page: its roster and its direction.
     */
    public function seesForCampaign(string $campaignId, ?string $userId): bool;

    /**
     * Who changes it from the site, at any time and without review: the author of a single table
     * and its directors, whoever finds it in «Mis mesas». Never a session's: its campaign's text applies.
     */
    public function mayEditTable(string $gameTableId, string $userId): bool;

    /**
     * Who changes a campaign's from the site: its direction (the author who created it there included).
     */
    public function mayEditCampaign(string $campaignId, string $userId): bool;

    /**
     * Stores only this field: nothing else of the table changes and it never goes back to review.
     */
    public function updateTable(string $gameTableId, ?string $text): void;

    public function updateCampaign(string $campaignId, ?string $text): void;
}
