<?php

namespace App\Filament\Resources\JobResource\Pages;

use App\Enums\JobStatus;
use App\Filament\Resources\JobResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJobs extends ListRecords
{
    protected static string $resource = JobResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'outstanding' => Tab::make('Outstanding')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', JobStatus::Complete->value))
                ->badge(fn () => \App\Models\Job::query()->where('status', '!=', JobStatus::Complete->value)->count()),
            'all' => Tab::make('All Jobs'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'outstanding';
    }
}
