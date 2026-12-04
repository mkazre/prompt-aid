<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\Planning;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

/** Staff → Accounting → Budgets: monthly budget per income / expense account for a financial year. */
class AccountingBudgets extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Budgets';

    protected static ?string $title = 'Budgets';

    protected static ?string $slug = 'accounting/budgets';

    protected static ?int $navigationSort = 14;

    protected string $view = 'filament.pages.accounting.budgets';

    public int $year = 0;

    /** @var array<int|string, array<string, mixed>> account_id => [YYYY-MM => amount] */
    public array $grid = [];

    public static function canAccess(): bool
    {
        return Acc::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->year = (int) AccountingSetting::current()->yearStart(now())->format('Y');
        $this->load();
    }

    public function updatedYear(): void
    {
        $this->load();
    }

    protected function load(): void
    {
        $saved = app(Planning::class)->budgets($this->year);
        [$months] = app(Planning::class)->fyMonths($this->year);
        $this->grid = [];
        foreach ($this->accounts() as $a) {
            foreach ($months as $m) {
                $v = $saved[$a->id][$m] ?? null;
                $this->grid[$a->id][$m] = $v === null ? '' : (string) round((float) $v, 2);
            }
        }
    }

    protected function accounts()
    {
        return Account::query()->whereIn('type', ['income', 'expense'])->where('is_active', true)->orderBy('code')->get();
    }

    /** Copy one account's first month to every month of the year. */
    public function fillRow(int $accountId): void
    {
        [$months] = app(Planning::class)->fyMonths($this->year);
        $first = $this->grid[$accountId][$months[0]] ?? '';
        foreach ($months as $m) {
            $this->grid[$accountId][$m] = $first;
        }
    }

    public function save(): void
    {
        abort_unless(Acc::can('post'), 403);
        $planning = app(Planning::class);
        $valid = $this->accounts()->pluck('id')->all();
        foreach ($this->grid as $accountId => $amounts) {
            if (! in_array((int) $accountId, $valid, true)) {
                continue;
            }
            $clean = [];
            foreach ((array) $amounts as $period => $v) {
                $v = is_string($v) ? trim(str_replace([' ', 'R', ','], ['', '', ''], $v)) : $v;
                $clean[$period] = ($v === '' || $v === null || ! is_numeric($v)) ? null : (float) $v;
            }
            $planning->saveBudget((int) $accountId, $clean);
        }
        Notification::make()->title('Budget saved')->success()->send();
        $this->load();
    }

    protected function getViewData(): array
    {
        [$months, $from, $to] = app(Planning::class)->fyMonths($this->year);
        $start = (int) AccountingSetting::current()->yearStart(now())->format('Y');

        return [
            'months' => $months,
            'accounts' => $this->accounts(),
            'years' => collect(range($start - 2, $start + 1))->mapWithKeys(fn ($y) => [$y => Carbon::parse($y.'-'.str_pad((string) AccountingSetting::current()->financial_year_start_month, 2, '0', STR_PAD_LEFT).'-01')->format('M Y').' – '.Carbon::parse($y.'-'.str_pad((string) AccountingSetting::current()->financial_year_start_month, 2, '0', STR_PAD_LEFT).'-01')->addYear()->subDay()->format('M Y')])->all(),
            'canEdit' => Acc::can('post'),
            'reportUrl' => \App\Filament\Pages\Accounting\Reports\BudgetVsActualReport::getUrl(),
        ];
    }
}
