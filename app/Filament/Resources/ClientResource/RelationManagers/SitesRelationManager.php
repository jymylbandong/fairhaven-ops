<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * A client can have more than one site — see docs/findings.md #3.
 */
class SitesRelationManager extends RelationManager
{
    protected static string $relationship = 'sites';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('address')->required(),
                TextInput::make('suburb')->required(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('address')
            ->columns([
                TextColumn::make('address'),
                TextColumn::make('suburb'),
                TextColumn::make('jobs_count')
                    ->label('Jobs')
                    ->counts('jobs'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon('heroicon-o-map-pin')
            ->emptyStateHeading('No sites yet')
            ->emptyStateDescription('Add the first address this client works from — jobs are booked against a site.')
            ->emptyStateActions([
                CreateAction::make(),
            ]);
    }
}
