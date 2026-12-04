<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AccountingSetting;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Attributes\Url;
use UnitEnum;

class TaxCertificatesPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_COMPLIANCE_GROUP;

    protected static ?string $navigationLabel = 'IRP5 & EMP501';

    protected static ?string $title = 'Tax certificates (IRP5 / IT3(a)) & EMP501 reconciliation';

    protected static ?string $slug = 'payroll/tax-certificates';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.payroll.certificates';

    #[Url]
    public string $year = '';

    #[Url]
    public bool $interim = false;

    protected function boot2(): void
    {
        $years = app(PayrollCompliance::class)->taxYears();
        if (! isset($years[$this->year])) {
            $this->year = (string) (array_key_first($years) ?? '');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print certificates')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('payroll.print.certificates', ['year' => $this->year, 'interim' => $this->interim ? 1 : 0]), shouldOpenInNewTab: true),
            Action::make('easyfile')->label('e@syFile export')->icon('heroicon-o-arrow-down-tray')
                ->modalDescription('Creates the employer reconciliation import file for SARS e@syFile Employer. Import it there — e@syFile checks every field and tells you if anything must be fixed first. Start with a TEST file.')
                ->schema([\Filament\Forms\Components\Toggle::make('test')->label('Test file (not for submission)')->default(true)])
                ->action(function (array $data) {
                    if (! AccountingSetting::current()->paye_reference) {
                        Notification::make()->title('Add your PAYE reference number under Payroll setup → Settings first')->danger()->send();

                        return null;
                    }
                    $csv = app(PayrollCompliance::class)->easyFile($this->year, $this->interim, (bool) $data['test']);

                    return $this->download($csv, 'EMP501-'.str_replace('/', '-', $this->year).($this->interim ? '-interim' : '').($data['test'] ? '-TEST' : '').'.csv');
                }),
        ];
    }

    protected function getViewData(): array
    {
        $c = app(PayrollCompliance::class);

        return ['years' => $c->taxYears(), 'certs' => $this->year ? $c->certificates($this->year, $this->interim) : [],
            'recon' => $this->year ? $c->emp501($this->year, $this->interim) : [], 'settings' => AccountingSetting::current()];
    }
}
