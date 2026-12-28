<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PeriodActivities;

use App\Application\PeriodActivities\DTOs\ActivityAttendanceDTO;
use App\Application\PeriodActivities\DTOs\ActivityCampaignDTO;
use App\Application\PeriodActivities\DTOs\ActivityGameSystemDTO;
use App\Application\PeriodActivities\DTOs\ActivityPeopleDTO;
use App\Application\PeriodActivities\DTOs\PeriodActivityDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PeriodActivities\PeriodActivityAccess;
use App\Domain\PeriodActivities\PeriodActivityKind;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Domain\Enums\RegistrationType;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\ValueObjects\TimeSlot;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * The listed tables that start in a period as activities (core#1021): what tables on their own and
 * campaign sessions have in common, so both count people by the same rule.
 *
 * People are counted by their registrations and their director's records, so erasing somebody's data,
 * or deactivating or anonymizing their account, never makes a figure go down. No name nor address
 * is even read. The same answer for everybody, and whatever cannot be read goes up as an exception.
 *
 * The module keeps no prices, so none is given: unknown, never free.
 */
final readonly class TablePeriodActivities
{
    public function __construct(
        private TimezoneServiceInterface $timezone,
    ) {}

    /**
     * @return list<PeriodActivityDTO>
     */
    public function onTheirOwn(ActivityPeriod $period): array
    {
        return $this->activities($this->listed($period)->whereNull('campaign_id'), PeriodActivityKind::GameSession);
    }

    /**
     * @return list<PeriodActivityDTO>
     */
    public function campaignSessions(ActivityPeriod $period): array
    {
        return $this->activities($this->listed($period)->whereNotNull('campaign_id'), PeriodActivityKind::CampaignSession);
    }

    /**
     * @return Builder<GameTableModel>
     */
    private function listed(ActivityPeriod $period): Builder
    {
        return GameTableModel::query()
            ->publiclyListed()
            ->where('starts_at', '>=', $this->timezone->toStorage($period->start))
            ->where('starts_at', '<', $this->timezone->toStorage($period->end));
    }

    /**
     * @param  Builder<GameTableModel>  $tables
     * @return list<PeriodActivityDTO>
     */
    private function activities(Builder $tables, PeriodActivityKind $kind): array
    {
        $rows = $tables
            ->with([
                'gameSystem:id,name',
                'gameMasters:id,user_id,deleted_account_key',
                'campaign:id,title,is_published',
                'campaign.gameMasters:id,user_id,deleted_account_key',
                // The seats taken: never no-shows, nor a guest who did not confirm the email, whose
                // place lapses on its own
                'participants' => static fn (HasMany $participants): HasMany => $participants
                    ->select(['id', 'game_table_id', 'user_id'])
                    ->where('role', ParticipantRole::Player->value)
                    ->where('status', ParticipantStatus::Confirmed->value)
                    ->withConfirmedEmail(),
            ])
            ->orderedByStart()
            ->get(['id', 'game_system_id', 'campaign_id', 'event_id', 'title', 'starts_at', 'duration_minutes', 'table_format', 'status', 'location', 'registration_type', 'keeps_direction']);

        return array_values($rows->map(static fn (GameTableModel $table): PeriodActivityDTO => PeriodActivityDTO::locate(
            $table->id,
            static fn (): PeriodActivityDTO => self::activity($table, $kind),
        ))->all());
    }

    private static function activity(GameTableModel $table, PeriodActivityKind $kind): PeriodActivityDTO
    {
        $startsAt = $table->starts_at->toDateTimeImmutable();
        $directors = $table->loadedEffectiveGameMasters();

        return new PeriodActivityDTO(
            id: $table->id,
            kind: $kind,
            title: $table->title,
            startsAt: $startsAt,
            endsAt: self::end($startsAt, $table->duration_minutes),
            attendance: self::attendance($table, $directors),
            volunteers: self::volunteers($directors),
            place: self::place($table),
            eventId: $table->event_id,
            campaign: self::campaign($table->campaign),
            gameSystem: new ActivityGameSystemDTO($table->game_system_id, (string) $table->gameSystem?->name),
            access: match ($table->registration_type) {
                RegistrationType::Everyone => PeriodActivityAccess::Open,
                RegistrationType::MembersOnly => PeriodActivityAccess::MembersOnly,
                RegistrationType::Invite => PeriodActivityAccess::InviteOnly,
            },
        );
    }

    /** The end of its time slot. Without a duration that makes one it is not known, and never costs the other tables */
    private static function end(DateTimeImmutable $startsAt, int $minutes): ?DateTimeImmutable
    {
        return $minutes > 0 ? TimeSlot::create($startsAt, $minutes)->endsAt() : null;
    }

    /**
     * Who came is known once the table is completed, when no-shows are noted; until then, who has a
     * seat. Whoever runs it never attends it as well, even holding a seat.
     *
     * @param  list<GameMasterModel>  $directors
     */
    private static function attendance(GameTableModel $table, array $directors): ActivityAttendanceDTO
    {
        $running = array_map(static fn (GameMasterModel $director): ?string => $director->user_id, $directors);
        $players = array_values($table->participants
            ->map(static fn (ParticipantModel $player): ?string => $player->user_id)
            ->reject(static fn (?string $userId): bool => $userId !== null && in_array($userId, $running, true))
            ->all());

        return $table->status === TableStatus::Completed
            ? ActivityAttendanceDTO::actual(self::people($players))
            : ActivityAttendanceDTO::confirmedRegistrations(self::people($players));
    }

    /**
     * Somebody runs every table, and the module keeps no kind that does without: with nobody written down,
     * nor left once the campaign's are left out of the session, who ran it is not known, never a 0.
     *
     * Whoever deleted their account for good is told from an external director by the mark on their
     * records, the same on all of them: they count once, and nobody knows whether they were a member.
     *
     * @param  list<GameMasterModel>  $directors
     */
    private static function volunteers(array $directors): ?ActivityPeopleDTO
    {
        if ($directors === []) {
            return null;
        }

        $known = [];
        $deleted = [];

        foreach ($directors as $director) {
            if ($director->user_id === null && $director->deleted_account_key !== null) {
                $deleted[$director->deleted_account_key] = true;
            } else {
                $known[] = $director->user_id;
            }
        }

        return self::people($known, unidentified: count($deleted));
    }

    /**
     * @param  list<string|null>  $userIds  one per person, null without an account
     */
    private static function people(array $userIds, int $unidentified = 0): ActivityPeopleDTO
    {
        $accounts = array_values(array_filter($userIds, static fn (?string $userId): bool => $userId !== null));

        return new ActivityPeopleDTO($accounts, guests: count($userIds) - count($accounts), unidentified: $unidentified);
    }

    /** A hybrid table without a place is left without one: part of it was somewhere nobody wrote down */
    private static function place(GameTableModel $table): ?string
    {
        if (trim((string) $table->location) !== '') {
            return $table->location;
        }

        if ($table->table_format !== TableFormat::Online) {
            return null;
        }

        return __('game-tables::messages.period_activities.online');
    }

    /** Only a campaign whose page opens is named: nobody can know that another one exists */
    private static function campaign(?CampaignModel $campaign): ?ActivityCampaignDTO
    {
        return $campaign?->isShownOnItsPage() === true ? new ActivityCampaignDTO($campaign->id, $campaign->title) : null;
    }
}
