<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\TalentActions;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\Grievance;
use App\Services\Hr\DisciplineService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/** My workspace → HR matters: lodge and follow a grievance; read and acknowledge disciplinary notices and outcomes. */
class MyHrMatters extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'HR matters';

    protected static ?string $title = 'HR matters';

    protected static ?string $slug = 'me/hr-matters';

    protected static ?int $navigationSort = -45;

    #[Url]
    public string $tab = 'grievances';

    /** Disciplinary items shared with me. */
    private function cases()
    {
        return DisciplinaryCase::query()->where('employee_id', $this->me()->id)->where(fn ($query) => $query->whereNotNull('notice_issued_at')->orWhereNotNull('outcome'));
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess() || ! ($e = \App\Services\Hr\EssAccess::employee())) {
            return null;
        }
        $n = DisciplinaryCase::query()->where('employee_id', $e->id)->whereNotNull('outcome')->whereNull('acknowledged_at')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        parent::mount();
        if ($this->tab === 'grievances' && $this->cases()->whereNotNull('outcome')->whereNull('acknowledged_at')->exists()) {
            $this->tab = 'cases';
        }
        if (! in_array($this->tab, ['grievances', 'cases'], true)) {
            $this->tab = 'grievances';
        }
    }

    public function updatedTab(): void
    {
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lodge')->label('Lodge a grievance')->icon('heroicon-o-megaphone')->modalWidth('3xl')
                ->modalDescription('Your grievance goes to HR in confidence. It is never shown to the person it is about. You may bring a colleague to any meeting about it.')
                ->schema(fn () => TalentActions::grievanceForm())
                ->action(function (array $data) {
                    Acc::orHalt(fn () => app(DisciplineService::class)->lodgeGrievance($this->me(), $data, Auth::user()), 'Grievance lodged with HR');
                    $this->tab = 'grievances';
                    $this->resetTable();
                }),
        ];
    }

    public function intro(): ?Htmlable
    {
        $tabs = ['grievances' => 'My grievances'];
        if ($this->cases()->exists()) {
            $tabs['cases'] = 'Disciplinary';
        }

        return count($tabs) > 1 ? new HtmlString(self::tabsHtml($tabs, $this->tab, ['cases' => $this->cases()->whereNotNull('outcome')->whereNull('acknowledged_at')->count()])) : null;
    }

    public function table(Table $table): Table
    {
        if ($this->tab === 'cases') {
            return $table->query(fn () => $this->cases())
                ->defaultSort('created_at', 'desc')
                ->columns([
                    TextColumn::make('reference')->label('Ref.'),
                    TextColumn::make('offence')->label('Matter')->wrap()->weight('bold'),
                    TextColumn::make('hearing_at')->label('Hearing')->dateTime('D j M Y H:i')->placeholder('—'),
                    TextColumn::make('outcome')->formatStateUsing(fn ($state) => DisciplinaryCase::OUTCOMES[$state] ?? $state)->placeholder('Waiting for the hearing')
                        ->description(fn (DisciplinaryCase $r) => $r->warning_expires_on ? 'Valid until '.$r->warning_expires_on->format('j M Y') : null),
                    TextColumn::make('acknowledged_at')->label('Acknowledged')->date('j M Y')->placeholder('—'),
                ])
                ->recordActions([
                    Action::make('view')->label('Read')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalHeading(fn (DisciplinaryCase $record) => $record->reference)
                        ->modalContent(fn (DisciplinaryCase $record) => TalentActions::caseDetail($record, true)),
                    Action::make('notice')->label('Notice')->icon('heroicon-o-printer')->color('gray')->visible(fn (DisciplinaryCase $record) => (bool) $record->notice_issued_at)
                        ->url(fn (DisciplinaryCase $record) => route('hr.print.case', ['case' => $record->id, 'letter' => 'notice']), shouldOpenInNewTab: true),
                    Action::make('letter')->label('Outcome letter')->icon('heroicon-o-printer')->color('gray')->visible(fn (DisciplinaryCase $record) => (bool) $record->outcome)
                        ->url(fn (DisciplinaryCase $record) => route('hr.print.case', ['case' => $record->id, 'letter' => 'outcome']), shouldOpenInNewTab: true),
                    Action::make('ack')->label('Acknowledge')->icon('heroicon-o-check-badge')->color('primary')
                        ->visible(fn (DisciplinaryCase $record) => $record->outcome && ! $record->acknowledged_at)
                        ->modalDescription('Acknowledging means you received the outcome; it does not mean you agree. You may appeal in writing to HR within 5 working days.')
                        ->schema([Textarea::make('comment')->label('My comments (optional)')->rows(3)->maxLength(2000)])
                        ->action(fn (DisciplinaryCase $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->acknowledge($record, $data['comment'] ?? null, Auth::user()), 'Acknowledged')),
                ])
                ->emptyStateHeading('Nothing here');
        }

        return $table->query(fn () => Grievance::query()->where('employee_id', $this->me()->id)->with(['against', 'handler']))
            ->defaultSort('created_at', 'desc')
            ->columns(TalentActions::grievanceColumns(false))
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (Grievance $record) => $record->reference)->modalContent(fn (Grievance $record) => TalentActions::grievanceDetail($record)),
                Action::make('withdraw')->label('Withdraw')->icon('heroicon-o-x-mark')->color('gray')->requiresConfirmation()
                    ->visible(fn (Grievance $record) => in_array($record->status, ['lodged', 'investigating'], true))
                    ->action(fn (Grievance $record) => Acc::orHalt(fn () => app(DisciplineService::class)->withdrawGrievance($record, Auth::user()), 'Withdrawn')),
            ])
            ->emptyStateHeading('No grievances')->emptyStateDescription('If something at work is wrong and talking to your manager hasn\'t helped, lodge a grievance with HR.');
    }
}
