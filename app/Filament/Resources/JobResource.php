<?php

namespace App\Filament\Resources;

use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Filament\Resources\JobResource\Pages;
use App\Filament\Resources\JobResource\RelationManagers\TimesheetsRelationManager;
use App\Models\Job;
use App\Models\Site;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $navigationLabel = 'Job Book';

    protected static ?string $recordTitleAttribute = 'job_no';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('job_no')
                    ->label('Job number')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(20),

                Select::make('site_id')
                    ->label('Site')
                    ->relationship('site', 'address', fn (Builder $query) => $query->with('client'))
                    ->getOptionLabelFromRecordUsing(fn (Site $record) => "{$record->client->name} — {$record->address}, {$record->suburb}")
                    ->searchable(['address', 'suburb'])
                    ->preload()
                    ->required()
                    ->helperText('The client is implied by the site — pick the address the job is at.')
                    ->createOptionForm([
                        Select::make('client_id')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('address')->required(),
                        TextInput::make('suburb')->required(),
                    ]),

                Select::make('lead_technician_id')
                    ->label('Lead technician')
                    ->relationship('leadTechnician', 'name', fn (Builder $query) => $query->where('active', true))
                    ->searchable()
                    ->preload()
                    ->helperText('Primary technician for this job. Everyone who actually logs hours shows up below once work starts — inactive staff are not selectable.'),

                Select::make('job_type')
                    ->label('Job type')
                    ->options(collect(JobType::cases())->mapWithKeys(fn (JobType $t) => [$t->value => $t->value]))
                    ->required(),

                Select::make('status')
                    ->options(collect(JobStatus::cases())->mapWithKeys(fn (JobStatus $s) => [$s->value => $s->getLabel()]))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state) {
                        if ($state !== JobStatus::Complete->value) {
                            $set('date_completed', null);
                        }
                    }),

                DatePicker::make('date_booked')
                    ->required(),

                DatePicker::make('date_completed')
                    ->required(fn (Get $get) => $get('status') === JobStatus::Complete->value)
                    ->disabled(fn (Get $get) => $get('status') !== JobStatus::Complete->value)
                    // disabled() fields are not dehydrated by default — without this, clearing
                    // date_completed via the status afterStateUpdated() hook above would never
                    // reach the database. Caught by tests/Feature/PanelSmokeTest.php.
                    ->dehydrated()
                    ->helperText('Only set once the job is marked Complete — see docs/findings.md #12.'),

                TextInput::make('amount_ex_gst')
                    ->label('Amount (ex GST)')
                    ->numeric()
                    ->prefix('$')
                    ->helperText('Leave blank until the job has been quoted.'),

                Textarea::make('description')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('Job')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('job_no')->label('Job number'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('job_type')->label('Type')->badge(),
                        TextEntry::make('date_booked')->label('Booked')->date('d M Y'),
                        TextEntry::make('date_completed')->label('Completed')->date('d M Y')->placeholder('Not yet completed'),
                        TextEntry::make('amount_ex_gst')->label('Amount (ex GST)')->money('AUD')->placeholder('Not quoted'),
                        TextEntry::make('description')->columnSpanFull(),
                    ]),

                Section::make('Client & site')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('site.client.name')->label('Client'),
                        TextEntry::make('site.client.phone')->label('Phone'),
                        TextEntry::make('site.client.email')->label('Email'),
                        TextEntry::make('site.address')
                            ->label('Site')
                            ->formatStateUsing(fn (Job $record) => $record->site->label()),
                    ]),

                Section::make('Labour & value')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('leadTechnician.name')->label('Lead technician')->placeholder('Unassigned'),
                        TextEntry::make('total_hours')
                            ->label('Total hours logged')
                            ->state(fn (Job $record) => $record->totalHours() === 0.0
                                ? 'None yet'
                                : number_format($record->totalHours(), 1)),
                        TextEntry::make('labour_cost')
                            ->label('Labour cost')
                            ->state(function (Job $record) {
                                if ($record->totalHours() === 0.0) {
                                    return 'No hours logged yet';
                                }

                                $cost = $record->labourCost();

                                return $cost === null
                                    ? 'Not available — missing a cost rate for one of the technicians on this job'
                                    : '$'.number_format($cost, 2);
                            }),
                        TextEntry::make('margin')
                            ->label('Margin (value − labour cost)')
                            ->state(function (Job $record) {
                                $cost = $record->labourCost();

                                if ($cost === null || $record->amount_ex_gst === null) {
                                    return '—';
                                }

                                return '$'.number_format((float) $record->amount_ex_gst - $cost, 2);
                            })
                            ->columnSpanFull(),
                    ]),

                Section::make('Import note')
                    ->visible(fn (Job $record) => filled($record->import_notes))
                    ->schema([
                        TextEntry::make('import_notes')->label('')->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date_booked', 'desc')
            ->columns([
                TextColumn::make('job_no')
                    ->label('Job No')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('site.client.name')
                    ->label('Client')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('site.address')
                    ->label('Site')
                    ->formatStateUsing(fn (Job $record) => $record->site->label())
                    ->searchable(['address', 'suburb'])
                    ->toggleable(),
                TextColumn::make('job_type')
                    ->label('Type')
                    ->badge(),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('leadTechnician.name')
                    ->label('Lead Tech')
                    ->placeholder('Unassigned'),
                TextColumn::make('timesheets_sum_hours')
                    ->label('Hours')
                    ->sum('timesheets', 'hours')
                    ->numeric(decimalPlaces: 1),
                TextColumn::make('date_booked')
                    ->label('Booked')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('date_completed')
                    ->label('Completed')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('amount_ex_gst')
                    ->label('Amount')
                    ->money('AUD')
                    ->placeholder('Not quoted')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(JobStatus::cases())->mapWithKeys(fn (JobStatus $s) => [$s->value => $s->getLabel()]))
                    ->multiple(),
                SelectFilter::make('lead_technician_id')
                    ->label('Lead technician')
                    ->relationship('leadTechnician', 'name'),
            ])
            ->actions([
                \Filament\Tables\Actions\ViewAction::make(),
                \Filament\Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                \Filament\Tables\Actions\BulkActionGroup::make([
                    \Filament\Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateIcon('heroicon-o-wrench-screwdriver')
            ->emptyStateHeading(function (Table $table) {
                $livewire = $table->getLivewire();

                if (property_exists($livewire, 'activeTab') && $livewire->activeTab === 'outstanding') {
                    return 'Nothing outstanding';
                }

                return Job::query()->count() === 0 ? 'No jobs yet' : 'No jobs match this view';
            })
            ->emptyStateDescription(function (Table $table) {
                $livewire = $table->getLivewire();

                if (property_exists($livewire, 'activeTab') && $livewire->activeTab === 'outstanding') {
                    return 'Every job is complete — check the All Jobs tab for the full list.';
                }

                return Job::query()->count() === 0
                    ? 'Create the first job, or import the workbook to load the real job book.'
                    : 'Try a different search or filter.';
            })
            ->emptyStateActions(
                (property_exists($table->getLivewire(), 'activeTab') && $table->getLivewire()->activeTab === 'outstanding')
                    ? []
                    : (Job::query()->count() === 0 ? [CreateAction::make()] : [])
            );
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
            'index' => Pages\ListJobs::route('/'),
            'create' => Pages\CreateJob::route('/create'),
            'view' => Pages\ViewJob::route('/{record}'),
            'edit' => Pages\EditJob::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Job::query()->where('status', '!=', JobStatus::Complete->value)->count();
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }
}
