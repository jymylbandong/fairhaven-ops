<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Filament\Resources\JobResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "Open a client and see their job history" (brief, Task 2). Read-only here: Job is a
 * hasManyThrough(Site) relation from Client's side, so editing happens on the Job Book
 * itself, not inline — this list is for finding the job, not managing it.
 */
class JobsRelationManager extends RelationManager
{
    protected static string $relationship = 'jobs';

    protected static ?string $title = 'Job history';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('job_no')
            ->defaultSort('date_booked', 'desc')
            ->columns([
                TextColumn::make('job_no')->label('Job No'),
                TextColumn::make('site.address')
                    ->label('Site')
                    ->formatStateUsing(fn ($record) => $record->site->label()),
                TextColumn::make('job_type')->label('Type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('date_booked')->label('Booked')->date('d M Y'),
                TextColumn::make('amount_ex_gst')->label('Amount')->money('AUD')->placeholder('Not quoted'),
            ])
            ->actions([
                Action::make('view')
                    ->label('Open')
                    ->url(fn ($record) => JobResource::getUrl('view', ['record' => $record])),
            ])
            ->headerActions([])
            ->emptyStateIcon('heroicon-o-wrench-screwdriver')
            ->emptyStateHeading('No job history yet')
            ->emptyStateDescription('Jobs booked for this client will show up here.')
            ->emptyStateActions([
                Action::make('createJob')
                    ->label('Book a job')
                    ->icon('heroicon-o-plus')
                    ->url(fn () => JobResource::getUrl('create')),
            ]);
    }
}
