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
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignInvitationModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;

/**
 * Campaign invitations: those sent to the address and those the account sent. Neither tells about
 * the other end. The log behind the sending limits keeps a keyed hash of the address for 30 days
 * and is left alone: it is what stops somebody from being invited again and again.
 */
final readonly class InvitationsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private ExportText $text,
        private ActivityLocks $locks,
    ) {}

    public function key(): string
    {
        return 'game-tables.invitations';
    }

    public function label(): string
    {
        return __('game-tables::personal_data.sources.invitations.label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.invitations.invitations'),
                __('game-tables::personal_data.sources.invitations.invitations_purpose'),
                PersonalDataLegalBasis::LegitimateInterests,
            ),
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.invitations.send_log'),
                __('game-tables::personal_data.sources.invitations.send_log_purpose'),
                PersonalDataLegalBasis::LegitimateInterests,
            ),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $received = [];
        $sent = [];
        $records = [];

        if ($subject->email() !== null) {
            foreach ($this->sentTo($subject->email())->with('campaign')->orderBy('created_at')->orderBy('id')->get() as $invitation) {
                $received[] = [...$this->row($invitation), 'email' => $invitation->email];
                $records[] = $this->record('invitation_received', $invitation, ['email' => $invitation->email]);
            }
        }

        if ($subject->userId() !== null) {
            foreach ($this->sentBy($subject->userId())->with('campaign')->orderBy('created_at')->orderBy('id')->get() as $invitation) {
                $sent[] = $this->row($invitation);
                $records[] = $this->record('invitation_sent', $invitation);
            }
        }

        return $records === [] ? PersonalDataExportDTO::nothing() : new PersonalDataExportDTO(['received' => $received, 'sent' => $sent], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $this->locks->holdFor($subject);

        if ($subject->email() !== null) {
            $this->sentTo($subject->email())->delete();
        }

        if ($subject->userId() === null) {
            return PersonalDataErasureDTO::erased();
        }

        // The person invited can still answer: only who sent it goes
        $this->sentBy($subject->userId())->update([
            'invited_by_user_id' => null,
            'inviter_name' => __('game-tables::personal_data.former_inviter'),
        ]);

        return PersonalDataErasureDTO::anonymized();
    }

    /**
     * @return Builder<CampaignInvitationModel>
     */
    private function sentTo(#[\SensitiveParameter] string $email): Builder
    {
        return CampaignInvitationModel::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }

    /**
     * @return Builder<CampaignInvitationModel>
     */
    private function sentBy(string $userId): Builder
    {
        return CampaignInvitationModel::query()->where('invited_by_user_id', $userId);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function row(CampaignInvitationModel $invitation): array
    {
        return [
            'campaign' => $invitation->campaign?->title,
            'created_at' => $this->text->iso($invitation->created_at),
            'last_sent_at' => $this->text->iso($invitation->last_sent_at),
            'times_sent' => $invitation->send_count,
            'expires_at' => $this->text->iso($invitation->expires_at),
        ];
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function record(string $title, CampaignInvitationModel $invitation, array $extra = []): PersonalDataRecordDTO
    {
        return new PersonalDataRecordDTO(__('game-tables::personal_data.records.'.$title), $this->text->fields([
            'campaign' => $this->text->text($invitation->campaign?->title),
            ...$extra,
            'last_sent_at' => $this->text->when($invitation->last_sent_at),
            'expires_at' => $this->text->when($invitation->expires_at),
        ]));
    }
}
