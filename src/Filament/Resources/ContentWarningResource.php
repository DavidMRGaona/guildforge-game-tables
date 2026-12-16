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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\GameTables\Domain\Enums\WarningSeverity;
use Modules\GameTables\Filament\Resources\ContentWarningResource\Pages\CreateContentWarning;
use Modules\GameTables\Filament\Resources\ContentWarningResource\Pages\EditContentWarning;
use Modules\GameTables\Filament\Resources\ContentWarningResource\Pages\ListContentWarnings;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ContentWarningModel;

final class ContentWarningResource extends BaseResource
{
    protected static ?string $model = ContentWarningModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Catalogues->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('game-tables::messages.navigation.content_warnings');
    }

    public static function getModelLabel(): string
    {
        return __('game-tables::messages.model.content_warning.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('game-tables::messages.model.content_warning.plural');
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

                        TextInput::make('label')
                            ->label(__('game-tables::messages.fields.label'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('description')
                            ->label(__('game-tables::messages.fields.description'))
                            ->maxLength(1000),

                        Select::make('severity')
                            ->label(__('game-tables::messages.fields.severity'))
                            ->options(WarningSeverity::options())
                            ->native(false)
                            ->required(),

                        TextInput::make('icon')
                            ->label(__('game-tables::messages.fields.icon'))
                            ->maxLength(100)
                            ->placeholder('heroicon-o-exclamation-triangle'),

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

                TextColumn::make('label')
                    ->label(__('game-tables::messages.fields.label'))
                    ->searchable()
                    ->visibleFrom('sm'),

                TextColumn::make('severity')
                    ->label(__('game-tables::messages.fields.severity'))
                    ->badge()
                    ->color(fn (WarningSeverity $state): string => $state->color())
                    ->formatStateUsing(fn (WarningSeverity $state): string => $state->label())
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
                SelectFilter::make('severity')
                    ->label(__('game-tables::messages.fields.severity'))
                    ->options(WarningSeverity::options()),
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
            ->defaultSort('severity', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentWarnings::route('/'),
            'create' => CreateContentWarning::route('/create'),
            'edit' => EditContentWarning::route('/{record}/edit'),
        ];
    }
}
