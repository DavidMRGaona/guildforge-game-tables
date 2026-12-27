<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Concerns\ChecksPermissions;
use App\Filament\Forms\Components\EndSurveyField;
use App\Filament\Forms\Components\MediaLibraryPicker;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use App\Http\Rules\ParticipantInformationLength;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\GameTables\Application\Services\AssociationRoleNameInterface;
use Modules\GameTables\Application\Services\FrontendCreationServiceInterface;
use Modules\GameTables\Application\Services\GenreCatalogInterface;
use Modules\GameTables\Domain\Enums\CampaignFrequency;
use Modules\GameTables\Domain\Enums\CampaignStatus;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\Language;
use Modules\GameTables\Domain\Enums\RosterAccess;
use Modules\GameTables\Domain\Enums\SafetyTool;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\Tone;
use Modules\GameTables\Domain\Exceptions\NotEditableException;
use Modules\GameTables\Domain\Repositories\CampaignRosterRepositoryInterface;
use Modules\GameTables\Domain\ValueObjects\CampaignId;
use Modules\GameTables\Filament\Forms\Components\GameMasterRepeater;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\CreateCampaign;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\EditCampaign;
use Modules\GameTables\Filament\Resources\CampaignResource\Pages\ListCampaigns;
use Modules\GameTables\Filament\Resources\CampaignResource\RelationManagers\InvitationsRelationManager;
use Modules\GameTables\Filament\Resources\CampaignResource\RelationManagers\JoinRequestsRelationManager;
use Modules\GameTables\Filament\Resources\CampaignResource\RelationManagers\RosterRelationManager;
use Modules\GameTables\Filament\Support\GenreTableFilter;
use Modules\GameTables\Filament\Support\PlaceRequirement;
use Modules\GameTables\Filament\Support\PublicationLock;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ContentWarningModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Services\GameTableSettingsReader;
use Modules\GameTables\Infrastructure\Surveys\CampaignSurveySubjectSource;

final class CampaignResource extends BaseResource
{
    use ChecksPermissions;

    /** The box of the form that takes a new direction to the sessions already played too */
    public const string CORRECT_PLAYED_SESSIONS = 'correct_played_sessions';

    protected static ?string $model = CampaignModel::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 10;

    /**
     * Approving or rejecting needs the update permission: seeing the campaign or being its author is not enough.
     */
    public static function canModerate(): bool
    {
        return self::userCan('gametables:campaigns.update');
    }

    /**
     * @return Builder<CampaignModel>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        /** @var Builder<CampaignModel> $query */
        $query = parent::getGlobalSearchEloquentQuery();

        return $query->with('gameSystem');
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof CampaignModel) {
            return [];
        }

        return [
            __('game-tables::messages.fields.game_system') => $record->gameSystem->name ?? '',
            __('game-tables::messages.fields.campaign_status') => $record->status->label(),
        ];
    }

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Activities->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('game-tables::messages.navigation.campaigns');
    }

    /**
     * Campaigns are listed under tables: Filament shows them there while one of them is open.
     */
    public static function getNavigationParentItem(): string
    {
        return GameTableResource::getNavigationLabel();
    }

    public static function getModelLabel(): string
    {
        return __('game-tables::messages.model.campaign.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('game-tables::messages.model.campaign.plural');
    }

    public static function form(Schema $schema): Schema
    {
        // The same limit tables have
        $maxPlayersLimit = app(GameTableSettingsReader::class)->maxPlayersLimit();

        return $schema
            ->components([
                // Why «Publicado» is locked, where it cannot be missed (the hint under the toggle sits
                // in the last tab)
                Callout::make(__('game-tables::messages.publication_lock.heading'))
                    ->description(fn (?Model $record): ?string => PublicationLock::notice($record))
                    ->warning()
                    ->visible(fn (?Model $record): bool => PublicationLock::notice($record) !== null),

                Tabs::make('CampaignTabs')
                    ->tabs([
                        Tab::make(__('game-tables::messages.tabs.basic_info'))
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('game-tables::messages.fields.title'))
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpanFull(),

                                Select::make('game_system_id')
                                    ->label(__('game-tables::messages.fields.game_system'))
                                    ->options(GameSystemModel::query()->where('is_active', true)->pluck('name', 'id'))
                                    ->searchable()
                                    ->native(false)
                                    ->required(),

                                Select::make('status')
                                    ->label(__('game-tables::messages.fields.campaign_status'))
                                    ->options(CampaignStatus::options())
                                    ->default(CampaignStatus::Recruiting->value)
                                    ->native(false)
                                    ->required(),

                                // Optional: campaigns created before these were stored have no value
                                Select::make('language')
                                    ->label(__('game-tables::messages.fields.language'))
                                    ->options(Language::nativeOptions())
                                    ->default(Language::Spanish->value)
                                    ->native(false),

                                Select::make('experience_level')
                                    ->label(__('game-tables::messages.fields.experience_level'))
                                    ->options(ExperienceLevel::options())
                                    ->native(false),

                                Select::make('character_creation')
                                    ->label(__('game-tables::messages.fields.character_creation'))
                                    ->options(CharacterCreation::options())
                                    ->native(false),

                                Textarea::make('description')
                                    ->label(__('game-tables::messages.fields.description'))
                                    ->rows(3)
                                    ->maxLength(2000)
                                    ->columnSpanFull(),

                                MediaLibraryPicker::attachTo(FileUpload::make('image_public_id')
                                    ->label(__('game-tables::messages.fields.image'))
                                    ->image()
                                    ->disk('images')
                                    ->directory(fn (): string => 'campaigns/'.now()->format('Y/m'))
                                    ->getUploadedFileNameForStorageUsing(
                                        fn (TemporaryUploadedFile $file): string => Str::uuid()->toString().'.'.$file->getClientOriginalExtension()
                                    )
                                    ->maxSize(2048)
                                    ->columnSpanFull()),
                            ])
                            ->columns(2),

                        Tab::make(__('game-tables::messages.tabs.direction'))
                            ->icon('heroicon-o-star')
                            ->schema([
                                Section::make(__('game-tables::messages.sections.game_masters'))
                                    ->schema([
                                        GameMasterRepeater::make('gameMasters', minItems: 0, defaultItems: 1),

                                        // Never stored: it says what this save does with what was played (game-tables#417)
                                        Checkbox::make(self::CORRECT_PLAYED_SESSIONS)
                                            ->label(__('game-tables::messages.fields.correct_played_sessions'))
                                            ->helperText(__('game-tables::messages.fields.correct_played_sessions_help'))
                                            ->default(false)
                                            ->visible(fn (?CampaignModel $record): bool => $record?->gameTables()->followingWhenPlayed()->exists() ?? false),
                                    ]),
                            ]),

                        Tab::make(__('game-tables::messages.tabs.progress'))
                            ->icon('heroicon-o-chart-bar')
                            ->schema([
                                Select::make('frequency')
                                    ->label(__('game-tables::messages.fields.frequency'))
                                    ->options(CampaignFrequency::options())
                                    ->native(false),

                                TextInput::make('min_players')
                                    ->label(__('game-tables::messages.fields.min_players'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue($maxPlayersLimit)
                                    ->rules([self::notAboveTheMaximum()]),

                                TextInput::make('max_players')
                                    ->label(__('game-tables::messages.fields.max_players'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue($maxPlayersLimit)
                                    ->rules([self::fitsTheRoster()]),

                                Select::make('roster_access')
                                    ->label(__('game-tables::messages.fields.roster_access'))
                                    ->helperText(__('game-tables::messages.fields.roster_access_help'))
                                    ->options(RosterAccess::options(app(AssociationRoleNameInterface::class)->displayName()))
                                    ->default(RosterAccess::Anyone->value)
                                    ->native(false)
                                    ->required(),

                                TextInput::make('session_count')
                                    ->label(__('game-tables::messages.fields.session_count'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->helperText(__('game-tables::messages.fields.session_count_help')),

                                TextInput::make('current_session')
                                    ->label(__('game-tables::messages.fields.current_session'))
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->helperText(__('game-tables::messages.fields.current_session_help')),

                                // Also the text of its sessions' mails and pages (game-tables#376)
                                Textarea::make('participant_information')
                                    ->label(__('game-tables::messages.fields.participant_information'))
                                    ->helperText(__('game-tables::messages.fields.campaign_participant_information_help'))
                                    ->rows(5)
                                    ->rule(new ParticipantInformationLength)
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make(__('game-tables::messages.tabs.schedule'))
                            ->icon('heroicon-o-clock')
                            ->schema([
                                Select::make('table_format')
                                    ->label(__('game-tables::messages.fields.table_format'))
                                    ->options(TableFormat::options())
                                    ->native(false)
                                    ->live(),

                                Textarea::make('schedule_notes')
                                    ->label(__('game-tables::messages.fields.schedule_notes'))
                                    ->rows(2)
                                    ->maxLength(500),

                                // Without a format (campaigns created before it was stored) both show
                                TextInput::make('location')
                                    ->label(__('game-tables::messages.fields.location'))
                                    ->maxLength(500)
                                    ->required(PlaceRequirement::location())
                                    ->visible(fn (Get $get): bool => self::formatAllows($get('table_format'), TableFormat::Online)),

                                TextInput::make('online_url')
                                    ->label(__('game-tables::messages.fields.online_url'))
                                    ->url()
                                    ->maxLength(500)
                                    ->required(PlaceRequirement::onlineUrl())
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get): bool => self::formatAllows($get('table_format'), TableFormat::InPerson)),
                            ])
                            ->columns(2),

                        Tab::make(__('game-tables::messages.tabs.content'))
                            ->icon('heroicon-o-shield-exclamation')
                            ->schema([
                                CheckboxList::make('genres')
                                    ->label(__('game-tables::messages.fields.genres'))
                                    // The active genres plus the ones the record already has; Filament accepts only these
                                    ->options(fn (?CampaignModel $record): array => app(GenreCatalogInterface::class)->options($record->genres ?? []))
                                    ->columns(4)
                                    ->columnSpanFull(),

                                Select::make('tone')
                                    ->label(__('game-tables::messages.fields.tone'))
                                    ->options(Tone::options())
                                    ->native(false),

                                CheckboxList::make('safety_tools')
                                    ->label(__('game-tables::messages.fields.safety_tools'))
                                    ->options(SafetyTool::options())
                                    ->columns(4)
                                    ->columnSpanFull(),

                                Select::make('contentWarnings')
                                    ->label(__('game-tables::messages.fields.content_warnings'))
                                    ->multiple()
                                    ->relationship('contentWarnings', 'name')
                                    ->options(ContentWarningModel::query()->where('is_active', true)->pluck('name', 'id'))
                                    ->searchable()
                                    ->native(false)
                                    ->preload()
                                    ->columnSpanFull(),

                                TagsInput::make('custom_warnings')
                                    ->label(__('game-tables::messages.fields.custom_warnings'))
                                    ->placeholder(__('game-tables::messages.fields.custom_warnings_placeholder'))
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make(__('game-tables::messages.tabs.publication'))
                            ->icon('heroicon-o-eye')
                            ->schema([
                                Toggle::make('accepts_new_players')
                                    ->label(__('game-tables::messages.fields.accepts_new_players'))
                                    ->helperText(__('game-tables::messages.fields.accepts_new_players_help'))
                                    ->default(true),

                                Toggle::make('is_published')
                                    ->label(__('game-tables::messages.fields.is_published'))
                                    // A web-created campaign is published by approving it, never from here
                                    ->disabled(fn (?Model $record): bool => PublicationLock::isLocked($record))
                                    ->helperText(fn (?Model $record): string => PublicationLock::hint($record) ?? __('game-tables::messages.fields.is_published_campaign_help'))
                                    ->default(false),

                                // Which survey goes out when the campaign ends; hidden without the surveys module
                                EndSurveyField::forSubject(CampaignSurveySubjectSource::TYPE)->columnSpanFull(),
                            ])
                            ->columns(2),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('game-tables::messages.fields.title'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('gameSystem.name')
                    ->label(__('game-tables::messages.fields.game_system'))
                    ->sortable()
                    ->wrap()
                    ->visibleFrom('xl'),

                TextColumn::make('status')
                    ->label(__('game-tables::messages.fields.campaign_status'))
                    ->wrapHeader()
                    ->badge()
                    ->color(fn (CampaignStatus $state): string => $state->color())
                    ->formatStateUsing(fn (CampaignStatus $state): string => $state->label())
                    ->sortable(),

                TextColumn::make('frequency')
                    ->label(__('game-tables::messages.fields.frequency'))
                    ->formatStateUsing(fn (?CampaignFrequency $state): string => $state?->label() ?? '-')
                    ->visibleFrom('2xl'),

                TextColumn::make('current_session')
                    ->label(__('game-tables::messages.fields.current_session'))
                    ->alignCenter()
                    ->numeric()
                    ->sortable()
                    ->wrapHeader()
                    ->visibleFrom('2xl'),

                IconColumn::make('accepts_new_players')
                    ->label(__('game-tables::messages.fields.accepts_new_players'))
                    ->wrapHeader()
                    ->boolean()
                    ->visibleFrom('lg'),

                IconColumn::make('is_published')
                    ->label(__('game-tables::messages.fields.is_published'))
                    ->boolean()
                    ->visibleFrom('lg'),

                // In words, not only an icon: a tooltip never shows on a phone
                TextColumn::make('frontend_creation_status')
                    ->label(__('game-tables::messages.fields.created_from_web'))
                    ->badge()
                    ->formatStateUsing(fn (?FrontendCreationStatus $state): ?string => $state?->label())
                    ->icon(fn (?FrontendCreationStatus $state): ?string => $state?->icon())
                    ->color(fn (?FrontendCreationStatus $state): ?string => $state?->color())
                    ->wrapHeader()
                    ->visibleFrom('2xl'),

                TextColumn::make('created_at')
                    ->label(__('game-tables::messages.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('game-tables::messages.fields.campaign_status'))
                    ->options(CampaignStatus::options()),
                SelectFilter::make('game_system_id')
                    ->label(__('game-tables::messages.fields.game_system'))
                    ->options(GameSystemModel::query()->where('is_active', true)->pluck('name', 'id')),
                GenreTableFilter::make(),
                TernaryFilter::make('is_published')
                    ->label(__('game-tables::messages.fields.is_published')),
                SelectFilter::make('frontend_creation_status')
                    ->label(__('game-tables::messages.fields.frontend_creation_status'))
                    // Rejected is no longer written (the enum case stays for old code paths that may still read it)
                    ->options(Arr::except(FrontendCreationStatus::options(), [FrontendCreationStatus::Rejected->value])),
            ])
            // One menu: the moderation actions and «Editar» as labelled links made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    Action::make('approve')
                        ->authorize(fn (): bool => self::canModerate())
                        ->label(__('game-tables::messages.moderation.approve'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading(__('game-tables::messages.moderation.campaign_approve_confirmation'))
                        ->modalDescription(__('game-tables::messages.moderation.campaign_approve_description'))
                        ->visible(fn (CampaignModel $record): bool => $record->frontend_creation_status === FrontendCreationStatus::PendingReview)
                        ->action(function (CampaignModel $record): void {
                            try {
                                app(FrontendCreationServiceInterface::class)->approveCampaign($record->id);
                            } catch (NotEditableException) {
                                self::warnStatusAlreadyChanged();

                                return;
                            }

                            Notification::make()
                                ->title(__('game-tables::messages.notifications.campaign_approved'))
                                ->success()
                                ->send();
                        }),
                    Action::make('reject')
                        ->authorize(fn (): bool => self::canModerate())
                        ->label(__('game-tables::messages.moderation.reject'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->modalHeading(__('game-tables::messages.moderation.campaign_reject_confirmation'))
                        ->modalDescription(__('game-tables::messages.moderation.campaign_reject_description'))
                        ->schema([
                            Textarea::make('reason')
                                ->label(__('game-tables::messages.moderation.rejection_reason'))
                                ->placeholder(__('game-tables::messages.moderation.campaign_rejection_reason_placeholder'))
                                ->required(),
                        ])
                        ->visible(fn (CampaignModel $record): bool => $record->frontend_creation_status === FrontendCreationStatus::PendingReview)
                        ->action(function (CampaignModel $record, array $data): void {
                            try {
                                app(FrontendCreationServiceInterface::class)->rejectCampaign($record->id, (string) $data['reason']);
                            } catch (NotEditableException) {
                                self::warnStatusAlreadyChanged();

                                return;
                            }

                            Notification::make()
                                ->title(__('game-tables::messages.notifications.campaign_rejected'))
                                ->success()
                                ->send();
                        }),
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('approve')
                        ->authorize(fn (): bool => self::canModerate())
                        ->label(__('game-tables::messages.bulk_actions.approve'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $service = app(FrontendCreationServiceInterface::class);

                            self::moderateInBulk(
                                $records,
                                fn (CampaignModel $record) => $service->approveCampaign($record->id),
                                'game-tables::messages.bulk_actions.campaigns_approved_count',
                            );
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reject')
                        ->authorize(fn (): bool => self::canModerate())
                        ->label(__('game-tables::messages.bulk_actions.reject'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->schema([
                            Textarea::make('reason')
                                ->label(__('game-tables::messages.moderation.rejection_reason'))
                                ->placeholder(__('game-tables::messages.moderation.campaign_rejection_reason_placeholder'))
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $service = app(FrontendCreationServiceInterface::class);

                            self::moderateInBulk(
                                $records,
                                fn (CampaignModel $record) => $service->rejectCampaign($record->id, (string) $data['reason']),
                                'game-tables::messages.bulk_actions.campaigns_rejected_count',
                            );
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Approves or rejects the selected campaigns that await review; the others are left as they are.
     *
     * @param  Collection<int, Model>  $records
     * @param  Closure(CampaignModel): void  $moderate
     */
    private static function moderateInBulk(Collection $records, Closure $moderate, string $countKey): void
    {
        $count = 0;
        $skipped = false;

        foreach ($records as $record) {
            // Only what the author sent to review: never a draft, an approved or a panel campaign
            if (! $record instanceof CampaignModel || $record->frontend_creation_status !== FrontendCreationStatus::PendingReview) {
                continue;
            }

            try {
                $moderate($record);
                $count++;
            } catch (NotEditableException) {
                // Another moderator got there first
                $skipped = true;
            }
        }

        // Nothing moderated and a warning shown: the warning says it all
        if ($count > 0 || ! $skipped) {
            Notification::make()
                ->title(__($countKey, ['count' => $count]))
                ->success()
                ->send();
        }

        if ($skipped) {
            self::warnStatusAlreadyChanged();
        }
    }

    private static function warnStatusAlreadyChanged(): void
    {
        Notification::make()
            ->title(__('game-tables::messages.notifications.campaign_status_already_changed'))
            ->warning()
            ->send();
    }

    public static function getRelations(): array
    {
        return [
            RosterRelationManager::class,
            JoinRequestsRelationManager::class,
            InvitationsRelationManager::class,
        ];
    }

    /**
     * Whether a location (or online link) field applies: any format but the one without it, and no format at all.
     */
    private static function formatAllows(mixed $format, TableFormat $without): bool
    {
        $format = $format instanceof TableFormat ? $format : TableFormat::tryFrom(is_string($format) ? $format : '');

        return $format !== $without;
    }

    /**
     * The minimum never goes above the maximum, when both are given.
     */
    private static function notAboveTheMaximum(): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            $maximum = $get('max_players');

            if (is_numeric($value) && is_numeric($maximum) && (int) $value > (int) $maximum) {
                $fail(__('game-tables::messages.validation.min_players_lte_max'));
            }
        };
    }

    /**
     * The maximum never goes below the players already in the roster.
     */
    private static function fitsTheRoster(): Closure
    {
        return fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if (! $record instanceof CampaignModel || ! is_numeric($value)) {
                return;
            }

            $count = app(CampaignRosterRepositoryInterface::class)->count(new CampaignId($record->id));

            if ((int) $value < $count) {
                $fail(__('game-tables::messages.roster.errors.max_below_roster', ['count' => $count]));
            }
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
