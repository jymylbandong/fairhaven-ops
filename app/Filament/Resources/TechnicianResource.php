<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TechnicianResource\Pages;
use App\Filament\Resources\TechnicianResource\RelationManagers\TimesheetsRelationManager;
use App\Models\Technician;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TechnicianResource extends Resource
{
    protected static ?string $model = Technician::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('role')
                    ->maxLength(255),
                TextInput::make('charge_rate')
                    ->label('Charge rate (ex GST, $/hr)')
                    ->numeric()
                    ->prefix('$')
                    ->helperText('What the client is billed per hour.'),
                TextInput::make('cost_rate')
                    ->label('Cost rate ($/hr)')
                    ->numeric()
                    ->prefix('$')
                    ->helperText('What this technician costs the business per hour.'),
                DatePicker::make('start_date'),
                TextInput::make('licence_no')
                    ->label('Licence number'),
                Toggle::make('active')
                    ->default(true)
                    ->helperText('Inactive technicians can\'t be assigned to new jobs — see docs/findings.md #11.'),
            ])
            ->columns(2);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('role')->placeholder('—'),
                        TextEntry::make('active')->badge()->formatStateUsing(fn (bool $state) => $state ? 'Active' : 'Inactive')
                            ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                        TextEntry::make('charge_rate')->label('Charge rate')->money('AUD')->placeholder('Not on file'),
                        TextEntry::make('cost_rate')->label('Cost rate')->money('AUD')->placeholder('Not on file'),
                        TextEntry::make('licence_no')->label('Licence No')->placeholder('—'),
                        TextEntry::make('start_date')->date('d M Y')->placeholder('—'),
                        TextEntry::make('total_hours')
                            ->label('Total hours logged')
                            ->state(fn (Technician $record) => $record->totalHours() === 0.0
                                ? 'None yet'
                                : number_format($record->totalHours(), 1)),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('charge_rate')
                    ->money('AUD')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('cost_rate')
                    ->money('AUD')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('timesheets_sum_hours')
                    ->label('Total hours')
                    ->sum('timesheets', 'hours')
                    ->numeric(decimalPlaces: 1),
                IconColumn::make('active')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active'),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateIcon('heroicon-o-users')
            ->emptyStateHeading(fn () => Technician::query()->count() === 0 ? 'No technicians yet' : 'No technicians match this filter')
            ->emptyStateDescription(fn () => Technician::query()->count() === 0
                ? 'Add the first technician, or import the workbook to load the real staff list.'
                : 'Try a different filter.')
            ->emptyStateActions(Technician::query()->count() === 0 ? [CreateAction::make()] : []);
    }

    public static function getRelations(): array
    {
        return [
            TimesheetsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTechnicians::route('/'),
            'create' => Pages\CreateTechnician::route('/create'),
            'view' => Pages\ViewTechnician::route('/{record}'),
            'edit' => Pages\EditTechnician::route('/{record}/edit'),
        ];
    }
}
