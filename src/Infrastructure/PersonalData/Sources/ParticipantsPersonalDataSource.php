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
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantStatusLogModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;
use Modules\GameTables\Infrastructure\Services\GuestSeatsOfAccount;

/**
 * Registrations at tables and the history of their status: of an account, and those a guest left
 * with the address. Never who directs the table, who else plays nor who changed the registration.
 */
final readonly class ParticipantsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private ExportText $text,
        private PersonalDataEraser $eraser,
        private GuestSeatsOfAccount $guestSeats,
        private ActivityLocks $locks,
    ) {}

    public function key(): string
    {
        return 'game-tables.participants';
    }

    public function label(): string
    {
        return __('game-tables::personal_data.sources.participants.label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.participants.registrations'),
                __('game-tables::personal_data.sources.participants.registrations_purpose'),
                PersonalDataLegalBasis::Contract,
            ),
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.participants.history'),
                __('game-tables::personal_data.sources.participants.history_purpose'),
                PersonalDataLegalBasis::LegitimateInterests,
            ),
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.participants.device'),
                __('game-tables::personal_data.sources.participants.device_purpose'),
                PersonalDataLegalBasis::LegitimateInterests,
            ),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $registrations = [];
        $history = [];
        $records = [];

        foreach ($this->registrationsOf($subject)->with('gameTable')->orderBy('created_at')->orderBy('id')->get() as $participant) {
            $registrations[] = [
                'id' => $participant->id,
                'table' => $participant->gameTable->title,
                'starts_at' => $this->text->iso($participant->gameTable->starts_at),
                'role' => $participant->role->value,
                'status' => $participant->status->value,
                'first_name' => $participant->first_name,
                'last_name' => $participant->last_name,
                'email' => $participant->email,
                'phone' => $participant->phone,
                'notes' => $participant->notes,
                'from_campaign_roster' => $participant->from_roster,
                'device_fingerprint_kept' => $participant->fingerprint !== null,
                'registered_at' => $this->text->iso($participant->created_at),
                'email_confirmed_at' => $this->text->iso($participant->email_confirmed_at),
                'confirmed_at' => $this->text->iso($participant->confirmed_at),
                'cancelled_at' => $this->text->iso($participant->cancelled_at),
                'reminder_sent_at' => $this->text->iso($participant->reminder_sent_at),
            ];
            $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.registration'), $this->text->fields([
                'table' => $participant->gameTable->title,
                'starts_at' => $this->text->when($participant->gameTable->starts_at),
                'role' => $participant->role->label(),
                'status' => $participant->status->label(),
                'first_name' => $this->text->text($participant->first_name),
                'last_name' => $this->text->text($participant->last_name),
                'email' => $this->text->text($participant->email),
                'phone' => $this->text->text($participant->phone),
                'notes' => $this->text->text($participant->notes),
                'device_fingerprint' => $this->text->yesNo($participant->fingerprint !== null),
                'registered_at' => $this->text->when($participant->created_at),
                'confirmed_at' => $this->text->when($participant->confirmed_at),
                'cancelled_at' => $this->text->when($participant->cancelled_at),
            ]));
        }

        foreach ($this->historyOf($subject)->with('gameTable')->orderBy('created_at')->orderBy('id')->get() as $change) {
            $history[] = [
                'table' => $change->gameTable?->title,
                'changed_at' => $this->text->iso($change->created_at),
                'from' => $change->from_status,
                'to' => $change->to_status,
                // The person themselves, the site or somebody of the association, never who
                'changed_by' => $change->actor_kind->value,
                'name' => $change->guest_name,
                'reason' => $change->reason,
            ];
            $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.status_change'), $this->text->fields([
                'table' => $this->text->text($change->gameTable?->title),
                'changed_at' => $this->text->when($change->created_at),
                'status' => $this->statusLabel($change->to_status),
                'changed_by' => __('game-tables::personal_data.changed_by.'.$change->actor_kind->value),
                'name' => $this->text->text($change->guest_name),
                'reason' => $this->text->text($change->reason),
            ]));
        }

        return $records === []
            ? PersonalDataExportDTO::nothing()
            : new PersonalDataExportDTO(['registrations' => $registrations, 'status_history' => $history], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $this->locks->holdFor($subject);

        // Before anything is erased: once its data goes, nobody can tell which seats were the account's
        if ($subject->userId() !== null && $subject->email() !== null) {
            $this->guestSeats->releaseBeforeErasing($subject->userId(), $subject->email());
        }

        // Then all the registrations, by id: each step below forgets notices too, and whoever deletes one
        // from the panel takes the registration before its notices
        $this->registrationsOf($subject)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($subject->userId() !== null) {
            $this->eraser->eraseRegistrationsOf($subject->userId());
        }

        if ($subject->email() !== null) {
            $this->eraser->eraseGuests($this->guestsWith($subject->email()));
        }

        return PersonalDataErasureDTO::anonymized();
    }

    /**
     * @return Builder<ParticipantModel>
     */
    private function registrationsOf(PersonalDataSubject $subject): Builder
    {
        return ParticipantModel::query()->where(function (Builder $own) use ($subject): void {
            // Neither an id nor an address finds nothing
            $own->whereRaw('1 = 0');

            if ($subject->userId() !== null) {
                $own->orWhere('user_id', $subject->userId());
            }

            if ($subject->email() !== null) {
                $own->orWhereIn('id', $this->guestsWith($subject->email())->select('id'));
            }
        });
    }

    /**
     * By account too, since the history outlives a registration that was deleted.
     *
     * @return Builder<ParticipantStatusLogModel>
     */
    private function historyOf(PersonalDataSubject $subject): Builder
    {
        return ParticipantStatusLogModel::query()->where(function (Builder $own) use ($subject): void {
            $own->whereIn('participant_id', $this->registrationsOf($subject)->select('id'));

            if ($subject->userId() !== null) {
                $own->orWhere('participant_user_id', $subject->userId());
            }
        });
    }

    /**
     * @return Builder<ParticipantModel>
     */
    private function guestsWith(#[\SensitiveParameter] string $email): Builder
    {
        return ParticipantModel::query()->whereNull('user_id')->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }

    private function statusLabel(string $status): string
    {
        return ParticipantStatus::tryFrom($status)?->label() ?? $status;
    }
}
