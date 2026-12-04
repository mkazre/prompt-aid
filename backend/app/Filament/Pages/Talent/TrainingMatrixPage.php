<?php

namespace App\Filament\Pages\Talent;

use App\Filament\Pages\Payroll\PayrollPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Hr\TrainingService;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;

/** Mandatory training compliance: every active employee × every mandatory course (done, expiring, expired, booked, missing). */
class TrainingMatrixPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Mandatory training compliance';

    protected static ?string $slug = 'people/training-matrix';

    protected string $view = 'filament.pages.talent.training-matrix';

    public const LABELS = ['ok' => 'Done', 'expiring' => 'Expiring', 'expired' => 'Expired', 'missing' => 'Missing', 'booked' => 'Booked'];

    public static function canAccess(): bool
    {
        return Acc::can('hr');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')->action(function () {
                $m = app(TrainingService::class)->matrix();
                $head = array_merge(['Employee no.', 'Employee', 'Department'], $m['courses']->pluck('name')->all());
                $rows = array_map(fn ($r) => array_merge([$r['employee']->employee_number, $r['employee']->name, $r['employee']->department?->name],
                    array_map(fn ($c) => $c === null ? 'n/a' : self::LABELS[$c['status']].($c['record']?->expires_on ? ' ('.$c['record']->expires_on->format('Y-m-d').')' : ''), array_values($r['cells']))), $m['rows']);

                return $this->download(PayrollCompliance::csv($head, $rows), 'training-compliance-'.now()->toDateString().'.csv');
            }),
        ];
    }

    protected function getViewData(): array
    {
        return ['mx' => app(TrainingService::class)->matrix()];
    }
}
