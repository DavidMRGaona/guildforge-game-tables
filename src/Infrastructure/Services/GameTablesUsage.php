<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Analytics\Services\UsagePublisherInterface;
use Modules\GameTables\Domain\Entities\Participant;
use Modules\GameTables\Domain\Enums\CampaignFrequency;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Throwable;

/**
 * The usage events of the module (core#943), recorded from the services the web calls. Only closed
 * values, buckets and booleans leave: never a title, a name, a message, a reason nor any id.
 *
 * The publisher is asked for on every call (a queue worker keeps its services between jobs) and
 * waits for the transaction it is called inside; whatever fails here costs nothing to the caller.
 */
final class GameTablesUsage
{
    public const string TABLE_CREATED = 'game-tables.table.created';

    public const string CAMPAIGN_SESSION_CREATED = 'game-tables.campaign_session.created';

    public const string CAMPAIGN_CREATED = 'game-tables.campaign.created';

    public const string TABLE_JOINED = 'game-tables.table.joined';

    public const string TABLE_LEFT = 'game-tables.table.left';

    public const string CAMPAIGN_REQUEST_SENT = 'game-tables.campaign.request_sent';

    public const string CAMPAIGN_REQUEST_WITHDRAWN = 'game-tables.campaign.request_withdrawn';

    public const string CAMPAIGN_REQUEST_ANSWERED = 'game-tables.campaign.request_answered';

    public const string CAMPAIGN_INVITATION_ANSWERED = 'game-tables.campaign.invitation_answered';

    public const string CAMPAIGN_LEFT = 'game-tables.campaign.left';

    public const string PROPOSAL_SUBMITTED = 'game-tables.proposal.submitted';

    public function tableCreated(TableType $type, TableFormat $format, bool $published, bool $inEvent): void
    {
        if ($type === TableType::CampaignSession) {
            $this->record(self::CAMPAIGN_SESSION_CREATED, ['format' => $format, 'published' => $published]);

            return;
        }

        $this->record(self::TABLE_CREATED, [
            'format' => $format,
            'type' => $type,
            'published' => $published,
            'in_event' => $inEvent,
        ]);
    }

    public function campaignCreated(CampaignFrequency $frequency, ?TableFormat $format, bool $published): void
    {
        $this->record(self::CAMPAIGN_CREATED, array_filter([
            'frequency' => $frequency,
            'format' => $format,
            'published' => $published,
        ], static fn (mixed $value): bool => $value !== null));
    }

    public function tableJoined(Participant $participant): void
    {
        $this->safely(function () use ($participant): void {
            $seats = $this->seatsOf($participant);

            if ($seats === null) {
                return;
            }

            $this->record(self::TABLE_JOINED, [
                'seats_bucket' => $seats,
                'role' => $participant->role,
                'status' => $participant->status,
                'from_roster' => $participant->fromRoster,
                'account' => $participant->userId !== null,
            ]);
        });
    }

    public function tableLeft(Participant $participant): void
    {
        $this->safely(function () use ($participant): void {
            $seats = $this->seatsOf($participant);

            if ($seats === null) {
                return;
            }

            $this->record(self::TABLE_LEFT, [
                'seats_bucket' => $seats,
                'from_roster' => $participant->fromRoster,
                'account' => $participant->userId !== null,
            ]);
        });
    }

    public function requestSent(?string $message): void
    {
        $this->record(self::CAMPAIGN_REQUEST_SENT, ['with_message' => $message !== null]);
    }

    public function requestWithdrawn(): void
    {
        $this->record(self::CAMPAIGN_REQUEST_WITHDRAWN);
    }

    public function requestAnswered(bool $accepted): void
    {
        $this->record(self::CAMPAIGN_REQUEST_ANSWERED, ['answer' => $accepted ? 'accepted' : 'rejected']);
    }

    public function invitationAnswered(bool $accepted): void
    {
        $this->record(self::CAMPAIGN_INVITATION_ANSWERED, ['answer' => $accepted ? 'accepted' : 'declined']);
    }

    public function campaignLeft(): void
    {
        $this->record(self::CAMPAIGN_LEFT);
    }

    /**
     * @param  'table'|'campaign'  $target
     */
    public function proposalSubmitted(string $target, bool $published): void
    {
        $this->record(self::PROPOSAL_SUBMITTED, ['target' => $target, 'published' => $published]);
    }

    /**
     * The table's capacity, read from the row: the services hold the participant, not the table.
     */
    private function seatsOf(Participant $participant): ?int
    {
        $seats = GameTableModel::query()->whereKey($participant->gameTableId->value)->value('max_players');

        return is_numeric($seats) ? (int) $seats : null;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(string $name, array $properties = []): void
    {
        $this->safely(static function () use ($name, $properties): void {
            app(UsagePublisherInterface::class)->record($name, $properties);
        });
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
            // Counting never costs the action: nothing of the failure is kept
        }
    }
}
