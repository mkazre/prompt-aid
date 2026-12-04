<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

class Emp201Page extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_COMPLIANCE_GROUP;

    protected static ?string $navigationLabel = 'EMP201 (monthly)';

    protected static ?string $title = 'EMP201 — monthly PAYE, UIF & SDL';

    protected static ?string $slug = 'payroll/emp201';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.payroll.emp201';

    #[Url]
    public string $month = '';

    protected function boot2(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->subMonth()->format('Y-m');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('payroll.print.emp201', ['month' => $this->month]), shouldOpenInNewTab: true),
            Action::make('pay')->label('Record SARS payment')->icon('heroicon-o-banknotes')
                ->visible(fn () => ! app(PayrollCompliance::class)->emp201($this->month)['paid_entry'])
                ->modalDescription(fn () => 'Records '.Acc::money(app(PayrollCompliance::class)->emp201($this->month)['total']).' paid to SARS for '
                    .\Carbon\Carbon::parse($this->month.'-01')->format('F Y').': clears PAYE, UIF and SDL payable and books the ETI used as income.')
                ->schema([
                    Select::make('bank_account_id')->label('Paid from')->options(fn () => Account::options(['asset'], true, ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    DatePicker::make('date')->required()->native(false)->default(now()->toDateString()),
                ])
                ->action(fn (array $data) => Acc::attempt(fn () => app(PayrollCompliance::class)->recordSarsPayment($this->month, (int) $data['bank_account_id'], $data['date'], Auth::user()), 'SARS payment recorded')),
        ];
    }

    protected function getViewData(): array
    {
        $c = app(PayrollCompliance::class);
        $history = [];
        foreach (array_slice(array_keys(self::monthOptions(11)), 0, 12) as $m) {
            $history[] = $c->emp201($m);
        }

        return ['e' => $c->emp201($this->month), 'months' => self::monthOptions(), 'history' => $history];
    }
}
