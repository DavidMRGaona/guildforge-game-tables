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
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;

/**
 * Tables and campaigns an account created, with what the moderation wrote to it, and the tables that
 * send their notices to the address. What was published stays: it is content of the site.
 */
final readonly class CreationsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(private ExportText $text) {}

    public function key(): string
    {
        return 'game-tables.creations';
    }

    public function label(): string
    {
        return __('game-tables::personal_data.sources.creations.label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.creations.creations'),
                __('game-tables::personal_data.sources.creations.creations_purpose'),
                PersonalDataLegalBasis::Contract,
            ),
            new PersonalDataCategoryDTO(
                __('game-tables::personal_data.sources.creations.notices_address'),
                __('game-tables::personal_data.sources.creations.notices_address_purpose'),
                PersonalDataLegalBasis::Contract,
            ),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $tables = [];
        $campaigns = [];
        $addresses = [];
        $records = [];

        if ($subject->userId() !== null) {
            foreach (GameTableModel::query()->where('created_by', $subject->userId())->orderBy('created_at')->orderBy('id')->get() as $table) {
                $tables[] = [
                    'id' => $table->id,
                    'title' => $table->title,
                    'starts_at' => $this->text->iso($table->starts_at),
                    'status' => $table->status->value,
                    'published' => $table->is_published,
                    'moderation_notes' => $table->moderation_notes,
                    'created_at' => $this->text->iso($table->created_at),
                ];
                $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.table_created'), $this->text->fields([
                    'title' => $table->title,
                    'starts_at' => $this->text->when($table->starts_at),
                    'status' => $table->status->label(),
                    'published' => $this->text->yesNo($table->is_published),
                    'moderation_notes' => $this->text->text($table->moderation_notes),
                    'created_at' => $this->text->when($table->created_at),
                ]));
            }

            foreach (CampaignModel::query()->where('created_by', $subject->userId())->orderBy('created_at')->orderBy('id')->get() as $campaign) {
                $campaigns[] = [
                    'id' => $campaign->id,
                    'title' => $campaign->title,
                    'status' => $campaign->status->value,
                    'published' => $campaign->is_published,
                    'moderation_notes' => $campaign->moderation_notes,
                    'created_at' => $this->text->iso($campaign->created_at),
                ];
                $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.campaign_created'), $this->text->fields([
                    'title' => $campaign->title,
                    'status' => $campaign->status->label(),
                    'published' => $this->text->yesNo($campaign->is_published),
                    'moderation_notes' => $this->text->text($campaign->moderation_notes),
                    'created_at' => $this->text->when($campaign->created_at),
                ]));
            }
        }

        if ($subject->email() !== null) {
            foreach ($this->withNoticesTo($subject->email())->orderBy('starts_at')->orderBy('id')->get() as $table) {
                $addresses[] = ['table' => $table->title, 'email' => $table->notification_email];
                $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.notices_address'), $this->text->fields([
                    'table' => $table->title,
                    'email' => $this->text->text($table->notification_email),
                ]));
            }
        }

        return $records === []
            ? PersonalDataExportDTO::nothing()
            : new PersonalDataExportDTO(['tables' => $tables, 'campaigns' => $campaigns, 'notices_address_of' => $addresses], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        // Through the base query: a table cancelled long ago counts its period from its last change
        if ($subject->userId() !== null) {
            $this->deleteUnpublishedProposalsOf($subject->userId());

            foreach ([GameTableModel::query(), CampaignModel::query()] as $created) {
                $created->where('created_by', $subject->userId())->whereNotNull('moderation_notes')->toBase()->update(['moderation_notes' => null]);
            }
        }

        if ($subject->email() !== null) {
            $this->withNoticesTo($subject->email())->toBase()->update(['notification_email' => null]);
        }

        return PersonalDataErasureDTO::anonymized();
    }

    /**
     * What the person proposed from the site and nobody approved goes, as the core does with events
     * and articles, unless somebody signed up. Created in the panel (no review status), it belongs to
     * the association. Through the models, one by one: each deletion releases its image and forgets
     * its notices and conversations, all of it after the commit.
     */
    private function deleteUnpublishedProposalsOf(string $userId): void
    {
        $open = [FrontendCreationStatus::Draft->value, FrontendCreationStatus::PendingReview->value, FrontendCreationStatus::Rejected->value];

        GameTableModel::query()
            ->where('created_by', $userId)
            ->where('is_published', false)
            ->whereIn('frontend_creation_status', $open)
            ->whereDoesntHave('participants')
            ->with('gameMasters')
            ->get()
            ->each(function (GameTableModel $table): void {
                $directors = $table->gameMasters->modelKeys();
                $table->delete();
                $this->deleteDirectorsOfNothing($directors);
            });

        CampaignModel::query()
            ->where('created_by', $userId)
            ->where('is_published', false)
            ->whereIn('frontend_creation_status', $open)
            ->whereDoesntHave('players')
            ->whereDoesntHave('gameTables')
            ->with('gameMasters')
            ->get()
            ->each(function (CampaignModel $campaign): void {
                $directors = $campaign->gameMasters->modelKeys();
                $campaign->delete();
                $this->deleteDirectorsOfNothing($directors);
            });
    }

    /**
     * The external co-directors written on a draft have nothing left to direct.
     *
     * @param  array<int, mixed>  $directorIds
     */
    private function deleteDirectorsOfNothing(array $directorIds): void
    {
        GameMasterModel::query()
            ->whereKey($directorIds)
            ->whereNull('user_id')
            ->whereDoesntHave('campaigns')
            ->whereDoesntHave('gameTables')
            ->delete();
    }

    /**
     * @return Builder<GameTableModel>
     */
    private function withNoticesTo(#[\SensitiveParameter] string $email): Builder
    {
        return GameTableModel::query()->whereRaw('LOWER(TRIM(notification_email)) = ?', [$email]);
    }
}
