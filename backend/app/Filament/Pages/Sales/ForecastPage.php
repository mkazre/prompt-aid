<?php

namespace App\Filament\Pages\Sales;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Sales\ForecastCall;
use App\Models\Sales\Territory;
use App\Models\User;
use App\Services\Sales\ForecastService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Sales → Forecast: per rep, target vs won and what is expected to close; reps call their month, managers adjust. */
class ForecastPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Forecast';

    protected static ?string $title = 'Forecast';

    protected static ?string $slug = 'sales/forecast';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.sales.forecast';

    #[Url]
    public string $month = '';

    #[Url]
    public string $range = 'month';

    #[Url]
    public ?string $territory = null;

    public static function canAccess(): bool
    {
        return Sales::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
        $this->range = $this->range === 'quarter' ? 'quarter' : 'month';
    }

    public function getSubheading(): ?string
    {
        return Sales::can('manage') ? 'The team\'s month or quarter. Amounts exclude VAT.' : 'Your month or quarter. Amounts exclude VAT.';
    }

    public function shift(int $by): void
    {
        $step = $this->range === 'quarter' ? 3 : 1;
        $this->month = \Illuminate\Support\Carbon::parse($this->month.'-01')->addMonthsNoOverflow($by * $step)->format('Y-m');
    }

    public function updatedRange(): void
    {
        $this->range = $this->range === 'quarter' ? 'quarter' : 'month';
    }

    /** The month a call is for: the chosen month, or this month when looking at a quarter. */
    private function callMonth(): string
    {
        $months = ForecastService::months($this->month, $this->range);
        $now = now()->format('Y-m');
        foreach ($months as $m) {
            if ($m->format('Y-m') === $now) {
                return $now;
            }
        }

        return $months[0]->format('Y-m');
    }

    public function submitCallAction(): Action
    {
        return Action::make('submitCall')->label('Submit my call')->icon('heroicon-o-megaphone')
            ->modalHeading(fn () => 'My call for '.\Illuminate\Support\Carbon::parse($this->callMonth().'-01')->format('F Y'))
            ->modalDescription('What do you expect to have won by the end of the month (excl. VAT)? Count deals already won plus the ones you are confident about.')
            ->visible(fn () => \Illuminate\Support\Carbon::parse($this->callMonth().'-01')->gte(now()->startOfMonth()))
            ->fillForm(function () {
                $c = ForecastCall::query()->where('user_id', Auth::id())->whereDate('month', $this->callMonth().'-01')->first();

                return ['amount' => $c?->amount, 'note' => $c?->note];
            })
            ->schema([
                TextInput::make('amount')->label('I expect to win')->numeric()->prefix('R')->minValue(0)->required(),
                TextInput::make('note')->label('Why / risks')->maxLength(500)->placeholder('e.g. Sunrise signs on the 20th; Corner Pharmacy might slip'),
            ])
            ->action(fn (array $data) => Acc::orHalt(fn () => app(ForecastService::class)->submitCall(Auth::user(), $this->callMonth(), $data['amount'], $data['note'] ?? null), 'Call submitted'));
    }

    public function adjustAction(): Action
    {
        return Action::make('adjust')->label('Adjust')
            ->modalHeading(fn (array $arguments) => 'Adjust '.(User::query()->whereKey($arguments['user'] ?? 0)->value('name') ?? '').'\'s forecast')
            ->modalDescription(fn () => 'For '.\Illuminate\Support\Carbon::parse($this->callMonth().'-01')->format('F Y').'. Leave the amount blank to go back to the rep\'s own call.')
            ->visible(fn () => Sales::can('manage'))
            ->fillForm(function (array $arguments) {
                $c = ForecastCall::query()->where('user_id', (int) ($arguments['user'] ?? 0))->whereDate('month', $this->callMonth().'-01')->first();

                return ['manager_amount' => $c?->manager_amount, 'manager_note' => $c?->manager_note];
            })
            ->schema(fn (array $arguments) => [
                Placeholder::make('rep_call')->label('Rep\'s call')->content(function () use ($arguments) {
                    $c = ForecastCall::query()->where('user_id', (int) ($arguments['user'] ?? 0))->whereDate('month', $this->callMonth().'-01')->first();

                    return $c?->submitted_at ? \App\Services\Crm\Crm::money($c->amount).($c->note ? ' · '.$c->note : '') : 'Not submitted yet';
                }),
                TextInput::make('manager_amount')->label('Manager\'s figure')->numeric()->prefix('R')->minValue(0),
                TextInput::make('manager_note')->label('Note')->maxLength(500),
            ])
            ->action(fn (array $data, array $arguments) => Acc::orHalt(fn () => app(ForecastService::class)->adjust(Auth::user(), (int) ($arguments['user'] ?? 0), $this->callMonth(),
                $data['manager_amount'] ?? null, $data['manager_note'] ?? null), 'Forecast adjusted'));
    }

    protected function getHeaderActions(): array
    {
        return [$this->submitCallAction()];
    }

    protected function getViewData(): array
    {
        $months = ForecastService::months($this->month, $this->range);
        $tid = $this->territory !== null && $this->territory !== '' && Sales::can('manage') ? (int) $this->territory : null;

        return [
            'f' => app(ForecastService::class)->build(Auth::user(), $months, $tid),
            'territories' => Sales::can('manage') ? Territory::options() : [],
            'callMonth' => \Illuminate\Support\Carbon::parse($this->callMonth().'-01')->format('F'),
        ];
    }
}
