<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\PersonalData\Sources;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;

/**
 * The campaigns an account plays and its requests to join one. Both need an account, so an address
 * alone finds nothing. Who answered a request is somebody else's data and never comes out.
 */
final readonly class CampaignsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private ExportText $text,
        private ActivityLocks $locks,
    ) {}

    public function key(): string
    {
        return 'game-tables.campaigns';
    }

    public function label(): string
    {
        return __('game-tables::personal_data.sources.campaigns.label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.campaigns.rosters'),
                __('game-tables::personal_data.sources.campaigns.rosters_purpose'),
                PersonalDataLegalBasis::Contract,
            ),
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.campaigns.requests'),
                __('game-tables::personal_data.sources.campaigns.requests_purpose'),
                PersonalDataLegalBasis::Contract,
            ),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $userId = $subject->userId();

        if ($userId === null) {
            return PersonalDataExportDTO::nothing();
        }

        $rosters = [];
        $requests = [];
        $records = [];

        $played = CampaignModel::query()
            ->join('gametables_campaign_players as roster', 'roster.campaign_id', '=', 'gametables_campaigns.id')
            ->where('roster.user_id', $userId)
            ->orderBy('roster.created_at')
            ->orderBy('gametables_campaigns.id')
            ->get(['gametables_campaigns.*', 'roster.created_at as joined_at']);

        foreach ($played as $campaign) {
            $stored = $campaign->getAttribute('joined_at');
            // Read beside the model, so in the storage zone like any other column
            $joinedAt = is_string($stored) ? Carbon::parse($stored) : null;

            $rosters[] = ['campaign' => $campaign->title, 'joined_at' => $this->text->iso($joinedAt)];
            $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.roster'), $this->text->fields([
                'campaign' => $campaign->title,
                'joined_at' => $this->text->when($joinedAt),
            ]));
        }

        $asked = CampaignJoinRequestModel::query()->with('campaign')->where('user_id', $userId)->orderBy('created_at')->orderBy('id')->get();

        foreach ($asked as $request) {
            $requests[] = [
                'campaign' => $request->campaign?->title,
                'status' => $request->status->value,
                'message' => $request->message,
                'decision_reason' => $request->decision_reason,
                'requested_at' => $this->text->iso($request->created_at),
                'decided_at' => $this->text->iso($request->decided_at),
            ];
            $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.join_request'), $this->text->fields([
                'campaign' => $this->text->text($request->campaign?->title),
                'status' => $request->status->label(),
                'message' => $this->text->text($request->message),
                'reason' => $this->text->text($request->decision_reason),
                'requested_at' => $this->text->when($request->created_at),
                'decided_at' => $this->text->when($request->decided_at),
            ]));
        }

        return $records === [] ? PersonalDataExportDTO::nothing() : new PersonalDataExportDTO(['rosters' => $rosters, 'join_requests' => $requests], $records);
    }

    /**
     * The place in the roster and the request stay, tied to an account that no longer names anybody.
     */
    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        if ($subject->userId() === null) {
            return PersonalDataErasureDTO::erased();
        }

        $this->locks->holdFor($subject);

        CampaignJoinRequestModel::query()
            ->where('user_id', $subject->userId())
            // One with nothing written is not touched, nor its last change
            ->where(static fn (Builder $written): Builder => $written->whereNotNull('message')->orWhereNotNull('decision_reason'))
            ->update(['message' => null, 'decision_reason' => null]);

        return PersonalDataErasureDTO::anonymized();
    }
}
