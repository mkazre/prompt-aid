<?php

namespace App\Filament\Resources\Talent\Discipline;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Discipline\Pages\ManageDisciplinaryCases;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\DisciplinaryCase;
use App\Services\Hr\DisciplineService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → People & talent → Discipline: cases, hearings, outcomes and warnings (confidential: hr.cases). */
class DisciplinaryCaseResource extends Resource
{
    protected static ?string $model = DisciplinaryCase::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Discipline';

    protected static ?string $modelLabel = 'disciplinary case';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'people/discipline';

    public static function canViewAny(): bool
    {
        return Acc::can('cases');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Nobody handles a case about themselves. */
    public static function getEloquentQuery(): Builder
    {
        $me = \App\Services\Hr\EssAccess::employee();

        return parent::getEloquentQuery()->when($me, fn ($query) => $query->where('employee_id', '!=', $me->id));
    }

    public static function openForm(): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_id')->label('Employee')->required()->searchable()
                ->options(fn () => Employee::query()->where('is_active', true)->when(\App\Services\Hr\EssAccess::employee(), fn ($q2, $me) => $q2->whereKeyNot($me->id))->orderBy('name')->pluck('name', 'id')),
            Select::make('category')->options(DisciplinaryCase::CATEGORIES)->required()->default('misconduct'),
            TextInput::make('offence')->label('Alleged offence / matter')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('incident_date')->label('Incident date')->native(false)->maxDate(now()),
            TextInput::make('reported_by')->maxLength(255),
            Textarea::make('description')->label('What happened')->rows(4)->maxLength(5000)->columnSpanFull(),
            TextInput::make('investigator')->maxLength(255),
            Toggle::make('suspended')->label('Precautionary suspension (on full pay)')->live()->inline(false),
            DatePicker::make('suspended_from')->label('Suspended from')->native(false)->visible(fn (Get $get) => (bool) $get('suspended')),
        ])];
    }

    public static function table(Table $table): Table
    {
        $svc = fn () => app(DisciplineService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('employee.department'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->label('Ref.')->searchable(),
                TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()->description(fn (DisciplinaryCase $r) => $r->employee?->department?->name),
                TextColumn::make('offence')->label('Matter')->wrap()->description(fn (DisciplinaryCase $r) => (DisciplinaryCase::CATEGORIES[$r->category] ?? '').($r->incident_date ? ' · '.$r->incident_date->format('j M Y') : '')),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => DisciplinaryCase::STATUSES[$state] ?? $state)->color(fn ($state) => DisciplinaryCase::COLORS[$state] ?? 'gray')
                    ->description(fn (DisciplinaryCase $r) => $r->suspended ? 'Suspended' : ($r->status === 'hearing' ? $r->hearing_at?->format('D j M H:i') : null)),
                TextColumn::make('outcome')->formatStateUsing(fn ($state) => DisciplinaryCase::OUTCOMES[$state] ?? $state)->placeholder('—')->wrap()
                    ->description(fn (DisciplinaryCase $r) => $r->warning_expires_on ? ($r->isActiveWarning() ? 'Valid until ' : 'Expired ').$r->warning_expires_on->format('j M Y') : null),
                TextColumn::make('acknowledged_at')->label('Acknowledged')->date('j M Y')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(DisciplinaryCase::STATUSES),
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                Filter::make('active')->label('Valid warnings')->query(fn (Builder $query) => $query->whereIn('outcome', DisciplinaryCase::WARNINGS)
                    ->whereDate('warning_expires_on', '>=', now()->toDateString())->where(fn ($q2) => $q2->whereNull('appeal_outcome')->orWhere('appeal_outcome', '!=', 'overturned'))),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (DisciplinaryCase $record) => $record->reference.' · '.$record->employee->name)
                    ->modalContent(fn (DisciplinaryCase $record) => TalentActions::caseDetail($record)),
                ActionGroup::make([
                    Action::make('edit')->label('Edit details')->icon('heroicon-o-pencil-square')->visible(fn (DisciplinaryCase $record) => $record->status !== 'closed')->modalWidth('3xl')
                        ->fillForm(fn (DisciplinaryCase $record) => $record->only(['category', 'offence', 'incident_date', 'description', 'reported_by', 'investigator', 'investigation_notes', 'suspended', 'suspended_from']))
                        ->schema([Grid::make(2)->schema([
                            Select::make('category')->options(DisciplinaryCase::CATEGORIES)->required(),
                            DatePicker::make('incident_date')->native(false)->maxDate(now()),
                            TextInput::make('offence')->required()->maxLength(255)->columnSpanFull(),
                            Textarea::make('description')->rows(3)->maxLength(5000)->columnSpanFull(),
                            TextInput::make('reported_by')->maxLength(255),
                            TextInput::make('investigator')->maxLength(255),
                            Textarea::make('investigation_notes')->label('Investigation findings')->rows(4)->maxLength(10000)->columnSpanFull(),
                            Toggle::make('suspended')->label('Precautionary suspension (on full pay)')->live(),
                            DatePicker::make('suspended_from')->native(false)->visible(fn (Get $get) => (bool) $get('suspended')),
                        ])])
                        ->action(fn (DisciplinaryCase $record, array $data) => $record->update($data + ['suspended_from' => ($data['suspended'] ?? false) ? ($data['suspended_from'] ?? now()->toDateString()) : null])),
                    Action::make('hearing')->label('Set hearing & issue notice')->icon('heroicon-o-calendar')->modalWidth('3xl')
                        ->visible(fn (DisciplinaryCase $record) => in_array($record->status, ['open', 'hearing'], true))
                        ->modalDescription('The employee sees the notice in My workspace and may bring a colleague or shop steward and an interpreter. Give at least 48 hours to prepare.')
                        ->fillForm(fn (DisciplinaryCase $record) => ['charges' => $record->charges ?: $record->offence, 'hearing_at' => $record->hearing_at, 'hearing_location' => $record->hearing_location, 'chairperson' => $record->chairperson])
                        ->schema([Grid::make(2)->schema([
                            DateTimePicker::make('hearing_at')->label('Hearing date & time')->required()->native(false)->seconds(false),
                            TextInput::make('hearing_location')->label('Venue')->maxLength(255),
                            TextInput::make('chairperson')->label('Chairperson')->maxLength(255)->helperText('Should be impartial: not the complainant or investigator'),
                            Toggle::make('short_notice_ok')->label('Employee agreed to less than 48 hours\' notice')->inline(false),
                            Textarea::make('charges')->label('Charges')->required()->rows(4)->maxLength(5000)->columnSpanFull(),
                        ])])
                        ->action(fn (DisciplinaryCase $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->scheduleHearing($record, $data, Auth::user()), 'Notice issued')),
                    Action::make('notice')->label('Print hearing notice')->icon('heroicon-o-printer')->visible(fn (DisciplinaryCase $record) => (bool) $record->notice_issued_at)
                        ->url(fn (DisciplinaryCase $record) => route('hr.print.case', ['case' => $record->id, 'letter' => 'notice']), shouldOpenInNewTab: true),
                    Action::make('outcome')->label('Record outcome')->icon('heroicon-o-scale')->modalWidth('3xl')
                        ->visible(fn (DisciplinaryCase $record) => in_array($record->status, ['open', 'hearing'], true))
                        ->modalDescription(fn (DisciplinaryCase $record) => ($w = $svc()->activeWarnings($record->employee, $record->id))->isNotEmpty()
                            ? 'Valid warnings on file: '.$w->map(fn ($x) => DisciplinaryCase::OUTCOMES[$x->outcome].' (until '.$x->warning_expires_on->format('j M Y').')')->implode('; ').'.'
                            : 'No valid warnings on file.')
                        ->fillForm(['outcome_date' => now()->toDateString()])
                        ->schema([Grid::make(2)->schema([
                            Select::make('outcome')->options(DisciplinaryCase::OUTCOMES)->required()->live()
                                ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('warning_expires_on', $state ? app(DisciplineService::class)->warningExpiry($state, $get('outcome_date') ?: now()->toDateString()) : null)),
                            DatePicker::make('outcome_date')->label('Date')->required()->native(false)->maxDate(now()),
                            DatePicker::make('warning_expires_on')->label('Warning valid until')->native(false)
                                ->visible(fn (Get $get) => in_array($get('outcome'), DisciplinaryCase::WARNINGS, true)),
                            Textarea::make('outcome_notes')->label('Findings and reasons')->rows(4)->maxLength(10000)->columnSpanFull(),
                        ])])
                        ->action(fn (DisciplinaryCase $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->recordOutcome($record, $data, Auth::user()), 'Outcome recorded')),
                    Action::make('letter')->label('Print outcome letter')->icon('heroicon-o-printer')->visible(fn (DisciplinaryCase $record) => (bool) $record->outcome)
                        ->url(fn (DisciplinaryCase $record) => route('hr.print.case', ['case' => $record->id, 'letter' => 'outcome']), shouldOpenInNewTab: true),
                    Action::make('appeal')->label('Appeal lodged')->icon('heroicon-o-arrow-up-tray')->visible(fn (DisciplinaryCase $record) => $record->status === 'outcome')
                        ->fillForm(['date' => now()->toDateString()])
                        ->schema([DatePicker::make('date')->label('Lodged on')->required()->native(false)->maxDate(now()), Textarea::make('notes')->label('Grounds')->rows(3)->maxLength(5000)])
                        ->action(fn (DisciplinaryCase $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->lodgeAppeal($record, $data['date'], $data['notes'] ?? null), 'Appeal recorded')),
                    Action::make('appealOutcome')->label('Appeal decision')->icon('heroicon-o-scale')->visible(fn (DisciplinaryCase $record) => $record->status === 'appeal')
                        ->schema([Select::make('result')->options(DisciplinaryCase::APPEAL_OUTCOMES)->required()->live(),
                            Select::make('new_outcome')->label('New outcome')->options(DisciplinaryCase::OUTCOMES)->visible(fn (Get $get) => $get('result') === 'varied')->required(fn (Get $get) => $get('result') === 'varied'),
                            Textarea::make('notes')->rows(3)->maxLength(5000)])
                        ->action(fn (DisciplinaryCase $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->decideAppeal($record, $data['result'], $data['new_outcome'] ?? null, $data['notes'] ?? null), 'Appeal decided')),
                    Action::make('close')->label('Close case')->icon('heroicon-o-lock-closed')->requiresConfirmation()->visible(fn (DisciplinaryCase $record) => $record->status !== 'closed')
                        ->action(fn (DisciplinaryCase $record) => app(DisciplineService::class)->close($record)),
                ])->label('Actions')->button()->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDisciplinaryCases::route('/')];
    }
}
