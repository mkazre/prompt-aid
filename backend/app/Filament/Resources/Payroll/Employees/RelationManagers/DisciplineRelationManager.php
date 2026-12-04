<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Discipline\DisciplinaryCaseResource;
use App\Filament\Support\TalentActions;
use App\Models\Hr\DisciplinaryCase;
use App\Services\Hr\DisciplineService;
use App\Services\Hr\EssAccess;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Employee → Discipline: confidential; only case handlers, and never on their own record. */
class DisciplineRelationManager extends RelationManager
{
    protected static string $relationship = 'disciplinaryCases';

    protected static ?string $title = 'Discipline';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Acc::can('cases') && EssAccess::employee()?->id !== $ownerRecord->getKey();
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->description(function () {
                $w = app(DisciplineService::class)->activeWarnings($this->getOwnerRecord());

                return $w->isEmpty() ? 'No valid warnings.' : 'Valid warnings: '.$w->map(fn ($x) => DisciplinaryCase::OUTCOMES[$x->outcome].' until '.$x->warning_expires_on->format('j M Y'))->implode('; ').'.';
            })
            ->columns([
                TextColumn::make('reference')->label('Ref.'),
                TextColumn::make('offence')->label('Matter')->weight('bold')->wrap()->description(fn (DisciplinaryCase $r) => $r->incident_date?->format('j M Y')),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => DisciplinaryCase::STATUSES[$state] ?? $state)->color(fn ($state) => DisciplinaryCase::COLORS[$state] ?? 'gray'),
                TextColumn::make('outcome')->formatStateUsing(fn ($state) => DisciplinaryCase::OUTCOMES[$state] ?? $state)->placeholder('—')->wrap()
                    ->description(fn (DisciplinaryCase $r) => $r->warning_expires_on ? ($r->isActiveWarning() ? 'Valid until ' : 'Expired ').$r->warning_expires_on->format('j M Y') : null),
            ])
            ->headerActions([
                Action::make('open')->label('Open a case')->icon('heroicon-o-scale')->modalWidth('3xl')
                    ->schema(fn () => DisciplinaryCaseResource::openForm())
                    ->fillForm(fn () => ['employee_id' => $this->getOwnerRecord()->id, 'category' => 'misconduct'])
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->open(['employee_id' => $this->getOwnerRecord()->id] + $data, Auth::user()), 'Case opened')),
                Action::make('all')->label('All cases')->color('gray')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn () => DisciplinaryCaseResource::getUrl('index', ['filters' => ['employee_id' => ['value' => $this->getOwnerRecord()->id]]])),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (DisciplinaryCase $record) => $record->reference)
                    ->modalContent(fn (DisciplinaryCase $record) => TalentActions::caseDetail($record)),
            ]);
    }
}
