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
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\GameTables\Filament\Resources\PublisherResource\Pages\CreatePublisher;
use Modules\GameTables\Filament\Resources\PublisherResource\Pages\EditPublisher;
use Modules\GameTables\Filament\Resources\PublisherResource\Pages\ListPublishers;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\PublisherModel;

final class PublisherResource extends BaseResource
{
    protected static ?string $model = PublisherModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Catalogues->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('game-tables::messages.navigation.publishers');
    }

    public static function getModelLabel(): string
    {
        return __('game-tables::messages.model.publisher.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('game-tables::messages.model.publisher.plural');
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

                        TextInput::make('description')
                            ->label(__('game-tables::messages.fields.description'))
                            ->maxLength(1000),

                        TextInput::make('country')
                            ->label(__('game-tables::messages.fields.country'))
                            ->maxLength(100),

                        TextInput::make('website_url')
                            ->label(__('game-tables::messages.fields.website_url'))
                            ->url()
                            ->maxLength(500),

                        TextInput::make('logo_url')
                            ->label(__('game-tables::messages.fields.logo_url'))
                            ->url()
                            ->maxLength(500),

                        Toggle::make('is_active')
                            ->label(__('game-tables::messages.fields.is_active'))
                            ->helperText(__('game-tables::messages.fields.publisher_is_active_help'))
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

                TextColumn::make('country')
                    ->label(__('game-tables::messages.fields.country'))
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('game_systems_count')
                    ->label(__('game-tables::messages.fields.game_systems_count'))
                    ->alignCenter()
                    ->counts('gameSystems')
                    ->sortable()
                    ->visibleFrom('md'),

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
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublishers::route('/'),
            'create' => CreatePublisher::route('/create'),
            'edit' => EditPublisher::route('/{record}/edit'),
        ];
    }
}
