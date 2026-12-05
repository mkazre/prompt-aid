<?php

namespace App\Filament\Pages\Crm;

use App\Services\Crm\Crm;
use App\Services\Crm\CrmReports;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → CRM → Reports: sales, revenue by customer, projects & time, business support and credential compliance. */
class CrmReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'CRM reports';

    protected static ?string $slug = 'crm/reports';

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament.pages.crm.reports';

    #[Url]
    public string $tab = 'sales';

    #[Url]
    public string $period = 'this_month';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public const PERIODS = ['this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'last_quarter' => 'Last quarter',
        'this_year' => 'This year', 'last_12' => 'Last 12 months', 'custom' => 'Choose dates'];

    public static function canAccess(): bool
    {
        return Crm::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! array_key_exists($this->tab, CrmReports::REPORTS)) {
            $this->tab = 'sales';
        }
        if (! array_key_exists($this->period, self::PERIODS)) {
            $this->period = 'this_month';
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function range(): array
    {
        $now = CarbonImmutable::now();
        $parse = function (?string $d, CarbonImmutable $fallback) {
            try {
                return $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? CarbonImmutable::parse($d) : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };
        [$a, $b] = match ($this->period) {
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->startOfQuarter(), $now->endOfQuarter()],
            'last_quarter' => [$now->subQuarterNoOverflow()->startOfQuarter(), $now->subQuarterNoOverflow()->endOfQuarter()],
            'this_year' => [$now->startOfYear(), $now->endOfYear()],
            'last_12' => [$now->subMonthsNoOverflow(11)->startOfMonth(), $now->endOfMonth()],
            'custom' => [$parse($this->from, $now->startOfMonth()), $parse($this->to, $now)],
            default => [$now->startOfMonth(), $now->endOfMonth()],
        };

        return $a->gt($b) ? [$b, $a] : [$a, $b];
    }

    private function report(): array
    {
        [$a, $b] = $this->range();

        return app(CrmReports::class)->run($this->tab, $a, $b);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    [$a, $b] = $this->range();
                    $csv = app(CrmReports::class)->csv($this->report());
                    $name = 'crm-'.$this->tab.'-'.($this->tab === 'credentials' ? now()->toDateString() : $a->toDateString().'-to-'.$b->toDateString()).'.csv';

                    return response()->streamDownload(fn () => print ($csv), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    protected function getViewData(): array
    {
        [$a, $b] = $this->range();

        return ['r' => $this->report(), 'reports' => CrmReports::REPORTS, 'periods' => self::PERIODS, 'rangeLabel' => $a->format('j M Y').' – '.$b->format('j M Y')];
    }
}
