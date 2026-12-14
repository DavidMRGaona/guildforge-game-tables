<?php

declare(strict_types=1);

namespace Modules\GameTables\Application\Services;

use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\GameTables\Application\DTOs\CampaignSessionBoxDTO;
use Modules\GameTables\Application\DTOs\JoinBoxDTO;
use Modules\GameTables\Application\DTOs\RosterPageDTO;
use Modules\GameTables\Domain\Exceptions\CampaignNotFoundException;

/**
 * What the pages show of a campaign roster: the direction's roster page, the join box of the
 * campaign page and the roster box of a session page. Anonymized accounts never show.
 */
interface CampaignRosterQueryInterface
{
    /**
     * The roster page of the direction: settings, pending requests, the upcoming sessions
     * (published, not started, not over) and each player's state in them. Players and requesters
     * link to the public profile the viewer may open (game-tables#366), as the core decides.
     *
     * @param  Authenticatable|null  $viewer  the person viewing the page (the request's user)
     *
     * @throws CampaignNotFoundException
     */
    public function rosterPage(string $campaignId, DateTimeImmutable $now, ?Authenticatable $viewer): RosterPageDTO;

    /**
     * What the viewer of the campaign page can do with the roster.
     *
     * @throws CampaignNotFoundException
     */
    public function joinBox(string $campaignId, ?string $userId): JoinBoxDTO;

    /**
     * The campaign side of a session page; null when the table has no campaign.
     */
    public function sessionBox(string $gameTableId, ?string $userId, DateTimeImmutable $now): ?CampaignSessionBoxDTO;
}
