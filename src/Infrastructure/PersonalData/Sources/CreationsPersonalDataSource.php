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
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;
use Modules\GameTables\Infrastructure\PersonalData\ExportText;
use Modules\GameTables\Infrastructure\PersonalData\PersonalDataEraser;

/**
 * Tables and campaigns an account created, with what the moderation wrote to it, and the tables that
 * send their notices to the address. What was published stays: it is content of the site.
 */
final readonly class CreationsPersonalDataSource implements PersonalDataSourceInterface
{
    /** What its author wrote on a table, or was told about it: all of it is handed over */
    private const array TABLE_TEXTS = ['synopsis', 'location', 'online_url', 'participant_information', 'notes', 'custom_warnings', 'moderation_notes'];

    private const array CAMPAIGN_TEXTS = ['description', 'schedule_notes', 'location', 'online_url', 'participant_information', 'custom_warnings', 'moderation_notes'];

    /** The texts above that are emptied with the account; the others stay as content of the site */
    private const array ERASED_TABLE_TEXTS = ['moderation_notes', ...PersonalDataEraser::ORGANIZER_TEXTS];

    private const array ERASED_CAMPAIGN_TEXTS = ['moderation_notes', ...PersonalDataEraser::ORGANIZER_TEXTS];

    public function __construct(
        private ExportText $text,
        private ActivityLocks $locks,
    ) {}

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
                PersonalDataLegalBasis::LegitimateInterests,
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
                    ...$table->only(self::TABLE_TEXTS),
                    'created_at' => $this->text->iso($table->created_at),
                ];
                $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.table_created'), $this->text->fields([
                    'title' => $table->title,
                    'starts_at' => $this->text->when($table->starts_at),
                    'status' => $table->status->label(),
                    'published' => $this->text->yesNo($table->is_published),
                    ...$this->texts($table, self::TABLE_TEXTS),
                    'created_at' => $this->text->when($table->created_at),
                ]));
            }

            foreach (CampaignModel::query()->where('created_by', $subject->userId())->orderBy('created_at')->orderBy('id')->get() as $campaign) {
                $campaigns[] = [
                    'id' => $campaign->id,
                    'title' => $campaign->title,
                    'status' => $campaign->status->value,
                    'published' => $campaign->is_published,
                    ...$campaign->only(self::CAMPAIGN_TEXTS),
                    'created_at' => $this->text->iso($campaign->created_at),
                ];
                $records[] = new PersonalDataRecordDTO(__('game-tables::personal_data.records.campaign_created'), $this->text->fields([
                    'title' => $campaign->title,
                    'status' => $campaign->status->label(),
                    'published' => $this->text->yesNo($campaign->is_published),
                    ...$this->texts($campaign, self::CAMPAIGN_TEXTS),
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
        $this->locks->holdFor($subject);

        // Through the base query: a table cancelled long ago counts its period from its last change
        if ($subject->userId() !== null) {
            $this->eraseUnpublishedProposalsOf($subject->userId());

            foreach ([[GameTableModel::query(), self::ERASED_TABLE_TEXTS], [CampaignModel::query(), self::ERASED_CAMPAIGN_TEXTS]] as [$created, $texts]) {
                $created->where('created_by', $subject->userId())->toBase()->update(array_fill_keys($texts, null));
            }
        }

        if ($subject->email() !== null) {
            $this->withNoticesTo($subject->email())->toBase()->update(['notification_email' => null]);
        }

        return PersonalDataErasureDTO::anonymized();
    }

    /**
     * What the person proposed from the site and nobody approved goes, as the core does with events
     * and articles, unless somebody signed up or somebody else with an account directs it too: then it
     * is theirs as well and stays, without the review notes nor the address of its notices. Created in
     * the panel (no review status), it belongs to the association.
     *
     * Through the models, one by one: each deletion releases its image and forgets its notices and
     * conversations, all of it after the commit.
     */
    private function eraseUnpublishedProposalsOf(string $userId): void
    {
        $this->deleteEach(
            fn (): Builder => $this->unpublishedProposals(GameTableModel::query(), $userId)
                ->whereDoesntHave('participants')
                ->whereDoesntHave('gameMasters', $this->anotherAccount($userId))
                ->whereDoesntHave('campaign.gameMasters', $this->anotherAccount($userId)),
        );

        $this->deleteEach(
            fn (): Builder => $this->unpublishedProposals(CampaignModel::query(), $userId)
                ->whereDoesntHave('players')
                ->whereDoesntHave('gameTables')
                ->whereDoesntHave('gameMasters', $this->anotherAccount($userId)),
        );

        $this->unpublishedProposals(GameTableModel::query(), $userId)->toBase()->update(['notification_email' => null]);
    }

    /**
     * @template TModel of GameTableModel|CampaignModel
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function unpublishedProposals(Builder $query, string $userId): Builder
    {
        return $query
            ->where('created_by', $userId)
            ->where('is_published', false)
            ->whereIn('frontend_creation_status', [
                FrontendCreationStatus::Draft->value,
                FrontendCreationStatus::PendingReview->value,
                FrontendCreationStatus::Rejected->value,
            ]);
    }

    /**
     * @return Closure(Builder<GameMasterModel>): mixed
     */
    private function anotherAccount(string $userId): Closure
    {
        return static fn (Builder $director): Builder => $director->whereNotNull('user_id')->where('user_id', '<>', $userId);
    }

    /**
     * Each one is locked and asked for again before it goes, in a query of its own: approving it and
     * signing up hold the same row, and may have come in between.
     *
     * @param  Closure(): Builder<covariant GameTableModel|CampaignModel>  $deletable
     */
    private function deleteEach(Closure $deletable): void
    {
        foreach ($deletable()->orderBy('id')->pluck('id') as $id) {
            $deletable()->getModel()->newQuery()->whereKey($id)->lockForUpdate()->value('id');
            $record = $deletable()->whereKey($id)->with('gameMasters')->first();

            if ($record === null) {
                continue;
            }

            $directors = $record->gameMasters->modelKeys();
            $record->delete();
            $this->deleteDirectorsOfNothing($directors);
        }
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

    /**
     * @param  list<string>  $columns
     * @return array<string, string>
     */
    private function texts(GameTableModel|CampaignModel $record, array $columns): array
    {
        $texts = [];

        foreach ($columns as $column) {
            $value = $record->getAttribute($column);
            // The warnings of their own are a list of texts
            $texts[$column] = is_array($value)
                ? $this->text->join(array_values(array_filter($value, is_string(...))))
                : $this->text->text(is_string($value) ? $value : null);
        }

        return $texts;
    }
}
