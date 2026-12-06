<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use Filament\Pages\Page;

/** Base for the payroll compliance screens (payroll permission only). */
abstract class PayrollPage extends Page
{
    public static function canAccess(): bool
    {
        return Acc::can('payroll');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->boot2();
    }

    protected function boot2(): void {}

    protected function download(string $content, string $name, string $type = 'text/csv')
    {
        return response()->streamDownload(fn () => print ($content), $name, ['Content-Type' => $type]);
    }

    /** Inline styles shared by the payroll screens (the panel uses inline styles only). */
    public static function styles(): array
    {
        $th = 'padding:7px 8px;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;border-bottom:1px solid rgba(127,127,127,.25);text-align:left;white-space:nowrap';
        $td = 'padding:7px 8px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';

        return [
            'm' => fn ($v) => Acc::money($v),
            'card' => 'border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px;background:#fff;box-shadow:0 1px 2px rgba(16,17,21,.04),0 1px 3px rgba(16,17,21,.05)',
            'lab' => 'font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280',
            'val' => 'font-size:20px;font-weight:800;margin-top:4px;font-variant-numeric:tabular-nums',
            'input' => 'height:38px;padding:0 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:#fff;font-size:13px;min-width:160px',
            'flab' => 'display:flex;flex-direction:column;gap:4px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#6b7280',
            'bar' => 'display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:14px 16px;border:1px solid rgba(127,127,127,.18);border-radius:14px;background:#fff;box-shadow:0 1px 2px rgba(16,17,21,.04),0 1px 3px rgba(16,17,21,.05)',
            'panel' => 'border:1px solid rgba(127,127,127,.18);border-radius:16px;padding:18px 20px;overflow-x:auto;background:#fff;box-shadow:0 1px 2px rgba(16,17,21,.04),0 1px 3px rgba(16,17,21,.05)',
            'th' => $th, 'td' => $td, 'thr' => $th.';text-align:right', 'tr' => $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap',
        ];
    }

    /** Last N months as "YYYY-MM" => "Month YYYY", newest first. */
    public static function monthOptions(int $back = 24): array
    {
        $out = [];
        for ($i = 0; $i <= $back; $i++) {
            $m = now()->startOfMonth()->subMonths($i);
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return $out;
    }
}
