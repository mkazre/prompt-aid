<?php

namespace App\Filament\Resources\Payroll\Runs\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Runs\PayrollRunResource;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Services\Accounting\PayrollService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ManagePayrollRuns extends ManageRecords
{
    protected static string $resource = PayrollRunResource::class;

    public function getSubheading(): ?string
    {
        return 'Calculate a draft, review the warnings and payslips, add once-off inputs (overtime, bonuses, hours), then finalise to post it to the books.';
    }

    /** Months around today for the monthly picker. */
    public static function months(): array
    {
        $out = [];
        for ($i = -12; $i <= 2; $i++) {
            $m = now()->startOfMonth()->addMonths($i);
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return array_reverse($out, true);
    }

    public static function suggestedPayDate(string $frequency, ?string $period): string
    {
        if ($frequency === 'monthly') {
            $m = Carbon::parse(($period ?: now()->format('Y-m')).'-01');
            $d = $m->copy()->day(min(AccountingSetting::current()->monthly_pay_day ?: 25, $m->daysInMonth));
            while ($d->isWeekend()) {
                $d->subDay();
            }

            return $d->toDateString();
        }
        $start = Carbon::parse($period ?: now()->toDateString());

        return $start->copy()->addDays($frequency === 'weekly' ? 6 : 13)->addDay()->toDateString();
    }

    protected function getHeaderActions(): array
    {
        $freqs = Employee::query()->where('is_active', true)->distinct()->pluck('pay_frequency')->all() ?: ['monthly'];

        return [
            Action::make('run')->label('Run payroll')->icon('heroicon-o-calculator')
                ->schema([
                    Select::make('frequency')->label('Payroll')->options(array_intersect_key(Employee::FREQUENCIES, array_flip($freqs)) ?: Employee::FREQUENCIES)
                        ->default($freqs[0] ?? 'monthly')->required()->live()
                        ->afterStateUpdated(function ($state, Set $set) {
                            $period = $state === 'monthly' ? now()->format('Y-m') : PayrollService::nextStart($state);
                            $set($state === 'monthly' ? 'month' : 'start', $period);
                            $set('pay_date', self::suggestedPayDate($state, $period));
                        }),
                    Select::make('month')->label('Month')->options(fn () => self::months())->default(now()->format('Y-m'))
                        ->visible(fn (Get $get) => ($get('frequency') ?? 'monthly') === 'monthly')->required(fn (Get $get) => ($get('frequency') ?? 'monthly') === 'monthly')
                        ->live()->afterStateUpdated(fn ($state, Set $set) => $set('pay_date', self::suggestedPayDate('monthly', $state))),
                    DatePicker::make('start')->label('Period starts')->native(false)
                        ->default(fn () => PayrollService::nextStart($freqs[0] ?? 'weekly'))
                        ->visible(fn (Get $get) => ($get('frequency') ?? 'monthly') !== 'monthly')->required(fn (Get $get) => ($get('frequency') ?? 'monthly') !== 'monthly')
                        ->live()->afterStateUpdated(fn ($state, Set $set, Get $get) => $set('pay_date', self::suggestedPayDate($get('frequency'), $state)))
                        ->helperText(fn (Get $get) => $get('frequency') === 'fortnightly' ? 'Two weeks from this day' : 'Seven days from this day'),
                    DatePicker::make('pay_date')->label('Pay date')->required()->native(false)
                        ->default(fn () => self::suggestedPayDate($freqs[0] ?? 'monthly', ($freqs[0] ?? 'monthly') === 'monthly' ? now()->format('Y-m') : PayrollService::nextStart($freqs[0])))
                        ->helperText('The pay date decides the tax year and the EMP201 month.'),
                ])
                ->action(function (array $data) {
                    $f = $data['frequency'];
                    $run = Acc::orHalt(fn () => app(PayrollService::class)->calculate($f === 'monthly' ? $data['month'] : Carbon::parse($data['start'])->toDateString(), $data['pay_date'], $f), 'Draft payroll calculated');
                    if ($run) {
                        $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                    }
                }),
        ];
    }
}
