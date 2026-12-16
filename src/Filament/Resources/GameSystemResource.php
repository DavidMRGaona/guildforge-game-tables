<?php

declare(strict_types=1);

namespace Modules\GameTables\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\GameTables\Filament\Resources\GameSystemResource\Pages\CreateGameSystem;
use Modules\GameTables\Filament\Resources\GameSystemResource\Pages\EditGameSystem;
use Modules\GameTables\Filament\Resources\GameSystemResource\Pages\ListGameSystems;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;

final class GameSystemResource extends BaseResource
{
    protected static ?string $model = GameSystemModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Catalogues->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('game-tables::messages.navigation.game_systems');
    }

    public static function getModelLabel(): string
    {
        return __('game-tables::messages.model.game_system.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('game-tables::messages.model.game_system.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('game-tables::messages.sections.basic_info'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('game-tables::messages.fields.name'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('slug')
                            ->label(__('game-tables::messages.fields.slug'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        Select::make('publisher_id')
                            ->label(__('game-tables::messages.fields.publisher'))
                            // Active publishers, plus the one the system already has even if it is inactive now
                            ->relationship('publisher', 'name', modifyQueryUsing: static fn (Builder $query, ?GameSystemModel $record): Builder => $query
                                ->where(static fn (Builder $query): Builder => $query
                                    ->where('is_active', true)
                                    ->when($record?->publisher_id, static fn (Builder $query, string $id): Builder => $query->orWhereKey($id)))
                                ->orderBy('name'))
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label(__('game-tables::messages.fields.name'))
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('slug')
                                    ->label(__('game-tables::messages.fields.slug'))
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->native(false),

                        TextInput::make('edition')
                            ->label(__('game-tables::messages.fields.edition'))
                            ->maxLength(100),

                        TextInput::make('year')
                            ->label(__('game-tables::messages.fields.year'))
                            ->numeric()
                            ->minValue(1900)
                            ->maxValue(2100),

                        TextInput::make('description')
                            ->label(__('game-tables::messages.fields.description'))
                            ->maxLength(1000),

                        TextInput::make('logo_url')
                            ->label(__('game-tables::messages.fields.logo_url'))
                            ->url()
                            ->maxLength(500),

                        TextInput::make('website_url')
                            ->label(__('game-tables::messages.fields.website_url'))
                            ->url()
                            ->maxLength(500),

                        TextInput::make('game_master_title')
                            ->label(__('game-tables::messages.fields.game_master_title'))
                            ->default('Director de juego')
                            ->maxLength(100)
                            ->helperText(__('game-tables::messages.fields.game_master_title_help')),

                        Toggle::make('is_active')
                            ->label(__('game-tables::messages.fields.is_active'))
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('game-tables::messages.fields.name'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('publisher.name')
                    ->label(__('game-tables::messages.fields.publisher'))
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('edition')
                    ->label(__('game-tables::messages.fields.edition'))
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('year')
                    ->label(__('game-tables::messages.fields.year'))
                    ->sortable()
                    ->visibleFrom('xl'),

                IconColumn::make('is_active')
                    ->label(__('game-tables::messages.fields.is_active'))
                    ->boolean()
                    ->wrapHeader(),

                TextColumn::make('created_at')
                    ->label(__('game-tables::messages.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('game-tables::messages.fields.is_active')),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // The model refuses to delete a system in use: the rest are still deleted
                    DeleteBulkAction::make()
                        ->missingBulkProcessingFailureNotificationMessage(fn (int $failureCount): string => trans_choice(
                            'game-tables::messages.game_system_deletion.bulk_not_deleted',
                            $failureCount,
                            ['count' => $failureCount],
                        )),
                ]),
            ])
            ->defaultSort('name', 'asc');
    }

    /**
     * Why a system in use cannot be deleted, with what uses it; null when nothing does.
     */
    public static function usageDescription(GameSystemModel $record): ?string
    {
        $usage = $record->usage();
        $parts = array_values(array_filter([
            $usage['tables'] > 0 ? trans_choice('game-tables::messages.game_system_deletion.tables', $usage['tables'], ['count' => $usage['tables']]) : null,
            $usage['campaigns'] > 0 ? trans_choice('game-tables::messages.game_system_deletion.campaigns', $usage['campaigns'], ['count' => $usage['campaigns']]) : null,
        ]));

        if ($parts === []) {
            return null;
        }

        $text = count($parts) === 2
            ? __('game-tables::messages.game_system_deletion.and', ['first' => $parts[0], 'second' => $parts[1]])
            : $parts[0];

        return __(
            $record->is_active ? 'game-tables::messages.game_system_deletion.in_use' : 'game-tables::messages.game_system_deletion.in_use_inactive',
            ['usage' => $text],
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGameSystems::route('/'),
            'create' => CreateGameSystem::route('/create'),
            'edit' => EditGameSystem::route('/{record}/edit'),
        ];
    }
}
