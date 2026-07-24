<?php

namespace App\Filament\Resources\TechnicianResource\RelationManagers;

use App\Filament\Resources\JobResource;
use App\Models\Technician;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "Open a technician and see the work they have done and their total hours" (brief,
 * Task 2). Read-only: editing an hours entry happens on the job it belongs to.
 */
class TimesheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'timesheets';

    protected static ?string $title = 'Work done';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('job.job_no')->label('Job No'),
                TextColumn::make('job.site.client.name')->label('Client'),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('hours')
                    ->numeric(decimalPlaces: 1)
                    ->summarize(Sum::make()->label('Total hours')->numeric(decimalPlaces: 1)),
                TextColumn::make('notes')->wrap()->placeholder('—'),
            ])
            ->actions([
                Action::make('view')
                    ->label('Open job')
                    ->url(fn ($record) => JobResource::getUrl('view', ['record' => $record->job_id])),
            ])
            ->headerActions([])
            ->emptyStateIcon('heroicon-o-clock')
            ->emptyStateHeading('No hours logged')
            ->emptyStateDescription(function () {
                /** @var Technician $technician */
                $technician = $this->getOwnerRecord();

                return $technician->active
                    ? 'Nothing on file yet — hours will show here once they log time on a job.'
                    : 'No work on record for this technician.';
            });
    }
}
