<?php

namespace App\Filament\Resources\JobResource\RelationManagers;

use App\Enums\JobStatus;
use App\Models\Job;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/**
 * "Who worked on it, and how many hours each person put in" (brief, Task 2). Grouped by
 * technician with a per-group + grand total hours summary, rather than a flat list, so
 * the answer is visible without mental arithmetic.
 */
class TimesheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'timesheets';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('technician_id')
                    ->relationship('technician', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                DatePicker::make('date')
                    ->required(),
                TextInput::make('hours')
                    ->numeric()
                    ->required()
                    ->minValue(0.01)
                    ->step(0.5)
                    ->helperText('Must be greater than zero — see docs/findings.md #10.'),
                Textarea::make('notes')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultGroup('technician.name')
            ->groups([
                Group::make('technician.name')->label('Technician'),
            ])
            ->columns([
                TextColumn::make('technician.name')
                    ->label('Technician'),
                TextColumn::make('date')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('hours')
                    ->numeric(decimalPlaces: 1)
                    ->summarize(
                        \Filament\Tables\Columns\Summarizers\Sum::make()->label('Total')->numeric(decimalPlaces: 1)
                    ),
                TextColumn::make('notes')
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon('heroicon-o-clock')
            ->emptyStateHeading('No hours logged yet')
            ->emptyStateDescription(function () {
                /** @var Job $job */
                $job = $this->getOwnerRecord();

                return match ($job->status) {
                    JobStatus::Open => 'Nothing to log until this job is scheduled and staffed.',
                    JobStatus::Scheduled => 'Work hasn\'t started — hours will show here once a technician logs time.',
                    default => 'Add the first entry once a technician has time to log.',
                };
            });
    }
}
