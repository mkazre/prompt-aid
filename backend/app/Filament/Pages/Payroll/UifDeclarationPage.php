<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Livewire\Attributes\Url;
use UnitEnum;

class UifDeclarationPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_COMPLIANCE_GROUP;

    protected static ?string $navigationLabel = 'UIF declarations';

    protected static ?string $title = 'UIF monthly declaration (uFiling)';

    protected static ?string $slug = 'payroll/uif';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.payroll.uif';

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
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => $this->download(app(PayrollCompliance::class)->uifCsv($this->month), 'UIF-declaration-'.$this->month.'.csv')),
        ];
    }

    protected function getViewData(): array
    {
        return ['rows' => app(PayrollCompliance::class)->uifDeclaration($this->month), 'months' => self::monthOptions()];
    }
}
