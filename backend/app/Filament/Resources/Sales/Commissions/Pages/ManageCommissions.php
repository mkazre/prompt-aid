<?php

namespace App\Filament\Resources\Sales\Commissions\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Commissions\CommissionResource;
use App\Filament\Resources\Sales\Payouts\PayoutResource;
use App\Services\Crm\Crm;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Auth;

class ManageCommissions extends ManageRecords
{
    protected static string $resource = CommissionResource::class;

    public function mount(): void
    {
        parent::mount();
        try {
            app(CommissionService::class)->sync(); // pick up payments since the last look
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function getSubheading(): ?string
    {
        if (Sales::can('manage')) {
            return 'Earned when the customer pays a won deal\'s invoice (excl. VAT). A refund adds a negative line. Pay a month to send staff commission to payroll and bill agents.';
        }
        $t = CommissionService::totals(Auth::id(), null);
        $plan = CommissionService::planFor(Auth::user());

        return ($plan ? 'Your plan: '.$plan['plan']->name.' ('.$plan['plan']->summary().'). ' : 'You are not on a commission plan yet. ')
            .'This month '.Crm::money($t['month']).' · not paid out yet '.Crm::money($t['unpaid']).' · paid this year '.Crm::money($t['year']).'.';
    }

    private static function months(): array
    {
        return collect(range(0, 12))->mapWithKeys(function ($i) {
            $m = now()->startOfMonth()->subMonths($i);

            return [$m->format('Y-m') => $m->format('F Y')];
        })->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recalculate')->label('Recalculate')->icon('heroicon-o-arrow-path')->color('gray')->visible(fn () => Sales::can('manage'))
                ->action(function () {
                    $r = app(CommissionService::class)->sync();
                    Notification::make()->title($r['earned'] || $r['reversed'] ? $r['earned'].' new earning(s), '.$r['reversed'].' reversal(s)' : 'Up to date')->success()->send();
                }),
            Action::make('pay')->label('Pay commission')->icon('heroicon-o-banknotes')->visible(fn () => Sales::can('setup'))->modalWidth('3xl')
                ->modalDescription('Pays every unpaid line earned up to the end of the month: staff with their next salary (pay item Commission), agents by an approved supplier bill.')
                ->schema([
                    Select::make('month')->label('Pay up to the end of')->options(self::months())->default(now()->subMonthNoOverflow()->format('Y-m'))->required()->live(),
                    Placeholder::make('preview')->label('What will be paid')->content(function (Get $get) {
                        $month = $get('month');
                        if (! $month) {
                            return '—';
                        }
                        $rows = app(CommissionService::class)->preview(Carbon::parse($month.'-01'));
                        if ($rows->isEmpty()) {
                            return 'Nothing unpaid up to the end of this month.';
                        }
                        $html = '<table style="width:100%;font-size:13px;border-collapse:collapse">';
                        foreach ($rows as $p) {
                            $who = e($p['agent'] ? $p['agent']->label().' (agent, bill)' : ($p['user']?->name ?? '—').' (payroll)');
                            $html .= '<tr style="border-bottom:1px solid #eef1f6"><td style="padding:6px 4px">'.$who
                                .($p['problem'] ? '<div style="color:#b45309;font-size:12px">'.e($p['problem']).'</div>' : '').'</td>'
                                .'<td style="padding:6px 4px;text-align:right;font-variant-numeric:tabular-nums;font-weight:700">'.e(Crm::money($p['amount'])).'</td></tr>';
                        }

                        return new HtmlString($html.'</table>');
                    }),
                ])
                ->action(function (array $data) {
                    $r = Acc::orHalt(fn () => app(CommissionService::class)->payMonth(Carbon::parse($data['month'].'-01'), Auth::user()));
                    $n = Notification::make()->title(count($r['paid']).' payout(s) created')->success()
                        ->body($r['skipped'] ? 'Not paid: '.implode(' ', $r['skipped']) : 'See Commission payouts.');
                    if ($r['skipped']) {
                        $n->warning()->persistent();
                    }
                    $n->send();
                    if ($r['paid']) {
                        $this->redirect(PayoutResource::getUrl('index'));
                    }
                }),
        ];
    }
}
