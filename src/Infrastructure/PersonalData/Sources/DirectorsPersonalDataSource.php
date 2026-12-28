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
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;

/**
 * The records of who directs tables and campaigns: an account's, and those of a director without
 * one, found by the address. What they direct is listed by its title, never with the other directors.
 */
final readonly class DirectorsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private ExportText $text,
        private PersonalDataEraser $eraser,
        private ActivityLocks $locks,
    ) {}

    public function key(): string
    {
        return 'game-tables.directors';
    }

    public function label(): string
    {
        return __('game-tables::personal_data.sources.directors.label');
    }

    public function describe(): array
    {
        $category = static fn (string $name, PersonalDataLegalBasis $basis): PersonalDataCategoryDTO => new PersonalDataCategoryDTO(
            __("game-tables::personal_data.sources.directors.{$name}"),
            __('game-tables::personal_data.sources.directors.records_purpose'),
            $basis,
        );

        return [
            $category('records', PersonalDataLegalBasis::Contract),
            // Written down by whoever creates the table: they asked for nothing themselves
            $category('external_records', PersonalDataLegalBasis::LegitimateInterests),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $directors = [];
        $records = [];

        $own = $this->recordsOf($subject)
            ->with(['campaigns', 'gameTables' => fn ($tables) => $tables->wherePivotIn('source', [GameTableModel::LOCAL, GameTableModel::KEPT])->wherePivot('excluded', false)])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($own as $director) {
            $tables = array_values($director->gameTables->map(static fn (GameTableModel $table): string => $table->title)->all());
            $campaigns = array_values($director->campaigns->map(static fn (CampaignModel $campaign): string => $campaign->title)->all());

            $directors[] = [
                'id' => $director->id,
                'role' => $director->role->value,
                'custom_title' => $director->custom_title,
                'first_name' => $director->first_name,
                'last_name' => $director->last_name,
                'email' => $director->email,
                'phone' => $director->phone,
                'notes' => $director->notes,
                'notify_by_email' => $director->notify_by_email,
                'is_name_public' => $director->is_name_public,
                'tables' => $tables,
                'campaigns' => $campaigns,
                'created_at' => $this->text->iso($director->created_at),
            ];
            $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.director'), $this->text->fields([
                'role' => $director->role->label(),
                'custom_title' => $this->text->text($director->custom_title),
                'first_name' => $this->text->text($director->first_name),
                'last_name' => $this->text->text($director->last_name),
                'email' => $this->text->text($director->email),
                'phone' => $this->text->text($director->phone),
                'notes' => $this->text->text($director->notes),
                'notify_by_email' => $this->text->yesNo($director->notify_by_email),
                'is_name_public' => $this->text->yesNo($director->is_name_public),
                'tables' => $this->text->join($tables),
                'campaigns' => $this->text->join($campaigns),
            ]));
        }

        return $records === [] ? PersonalDataExportDTO::nothing() : new PersonalDataExportDTO(['director_records' => $directors], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $this->locks->holdFor($subject);

        if ($subject->userId() !== null) {
            $this->eraser->eraseDirectorRecordsOf($subject->userId());
        }

        if ($subject->email() !== null) {
            $this->eraser->eraseExternalDirectors($this->withAddress($subject->email()));

            // Typed on another account's record: the address is this person's, the rest is not. It
            // is not handed over either, or it would tell whose record it is.
            $this->withAddress($subject->email())->update(['email' => null]);
        }

        return PersonalDataErasureDTO::anonymized();
    }

    /**
     * @return Builder<GameMasterModel>
     */
    private function recordsOf(PersonalDataSubject $subject): Builder
    {
        return GameMasterModel::query()->where(function (Builder $own) use ($subject): void {
            $own->whereRaw('1 = 0');

            if ($subject->userId() !== null) {
                $own->orWhere('user_id', $subject->userId());
            }

            if ($subject->email() !== null) {
                $own->orWhereIn('id', $this->withAddress($subject->email())->whereNull('user_id')->select('id'));
            }
        });
    }

    /**
     * @return Builder<GameMasterModel>
     */
    private function withAddress(#[\SensitiveParameter] string $email): Builder
    {
        return GameMasterModel::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }
}
