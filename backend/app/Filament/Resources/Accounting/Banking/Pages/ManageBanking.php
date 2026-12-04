<?php

namespace App\Filament\Resources\Accounting\Banking\Pages;

use App\Filament\Resources\Accounting\Banking\BankTransactionResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\BankReconciliation;
use App\Services\Accounting\BankService;
use App\Services\Accounting\Reports;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class ManageBanking extends ManageRecords
{
    protected static string $resource = BankTransactionResource::class;

    public function getSubheading(): ?string
    {
        $reports = app(Reports::class);
        $parts = Account::query()->bank()->where('is_active', true)->orderBy('code')->get()
            ->map(fn ($a) => $a->name.': '.Acc::money($reports->balance($a)))->implode(' · ');

        return 'Import CSV statements from your bank (FNB, Standard Bank, Absa, Nedbank, Capitec) or the payment gateway settlement report, match each line, then reconcile. Book balances — '.$parts;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('transfer')->label('Transfer between accounts')->icon('heroicon-o-arrows-right-left')->color('gray')
                ->visible(fn () => Acc::can('post'))
                ->fillForm(['date' => now()->toDateString()])
                ->schema([
                    \Filament\Schemas\Components\Grid::make(2)->schema([
                        \Filament\Forms\Components\Select::make('from_account_id')->label('From')->options(fn () => \App\Models\Accounting\Account::options(subtypes: ['bank']) + \App\Models\Accounting\Account::options(['liability']))->searchable()->required(),
                        \Filament\Forms\Components\Select::make('to_account_id')->label('To')->options(fn () => \App\Models\Accounting\Account::options(subtypes: ['bank']) + \App\Models\Accounting\Account::options(['liability']))->searchable()->required(),
                        \Filament\Forms\Components\TextInput::make('amount')->numeric()->required()->prefix('R')->minValue(0.01),
                        \Filament\Forms\Components\DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                        \Filament\Forms\Components\TextInput::make('fee')->label('Bank fee (optional)')->numeric()->prefix('R'),
                        \Filament\Forms\Components\TextInput::make('reference')->maxLength(255),
                    ]),
                ])
                ->modalDescription('E.g. current account → savings, gateway payout → bank, or paying the credit card. Match the two bank lines to this transfer afterwards.')
                ->action(fn (array $data) => Acc::orHalt(fn () => app(\App\Services\Accounting\Bookkeeping::class)->transfer($data, \Illuminate\Support\Facades\Auth::user()), 'Transfer posted')),
            Action::make('import')->label('Import statement')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => Acc::can('post'))
                ->schema([
                    Select::make('bank_account_id')->label('Into account')->options(fn () => Account::options(subtypes: ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    FileUpload::make('file')->label('CSV statement')->disk('local')->directory('accounting/imports')->required()
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])->maxSize(5120)
                        ->helperText('Needs Date, Description and Amount (or Debit / Credit) columns. Lines already imported are skipped.'),
                ])
                ->action(function (array $data) {
                    $path = is_array($data['file']) ? reset($data['file']) : $data['file'];
                    $csv = (string) Storage::disk('local')->get($path);
                    Storage::disk('local')->delete($path);
                    $r = Acc::attempt(fn () => app(BankService::class)->import(Account::query()->findOrFail($data['bank_account_id']), $csv));
                    if ($r) {
                        Notification::make()->title('Imported '.$r['imported'].' line(s)')->body($r['skipped'] ? $r['skipped'].' already imported, skipped.' : null)->success()->send();
                    }
                }),
            Action::make('reconcile')->label('Reconcile')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => Acc::can('manage'))
                ->modalDescription('Locks in every matched statement line up to the statement date. The closing balance on your statement must equal the last reconciled balance plus those lines.')
                ->schema([
                    Select::make('bank_account_id')->label('Account')->options(fn () => Account::options(subtypes: ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    DatePicker::make('statement_date')->required()->default(now()->toDateString())->native(false),
                    TextInput::make('statement_balance')->label('Closing balance on the statement')->numeric()->required()->prefix('R'),
                ])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(BankService::class)->reconcile(
                    Account::query()->findOrFail($data['bank_account_id']), $data['statement_date'], (float) $data['statement_balance'], Auth::user()
                ), 'Reconciled')),
            Action::make('history')->label('Reconciliations')->icon('heroicon-o-clock')->color('gray')
                ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(function () {
                    $rows = BankReconciliation::query()->with(['bankAccount', 'completedBy'])->latest('statement_date')->limit(50)->get();
                    if ($rows->isEmpty()) {
                        return new HtmlString('<p style="color:#6b7280">No reconciliations yet.</p>');
                    }
                    $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15);font-size:13px';
                    $html = '<table style="width:100%;border-collapse:collapse"><thead><tr><th style="'.$td.';text-align:left">Account</th><th style="'.$td.';text-align:left">Statement date</th><th style="'.$td.';text-align:right">Statement</th><th style="'.$td.';text-align:right">Books</th><th style="'.$td.';text-align:left">By</th></tr></thead><tbody>';
                    foreach ($rows as $r) {
                        $html .= '<tr><td style="'.$td.'">'.e($r->bankAccount?->name).'</td><td style="'.$td.'">'.e($r->statement_date?->format('d M Y')).'</td><td style="'.$td.';text-align:right">'.e(Acc::money($r->statement_balance)).'</td><td style="'.$td.';text-align:right">'.e(Acc::money($r->ledger_balance)).'</td><td style="'.$td.'">'.e($r->completedBy?->name ?? '—').'</td></tr>';
                    }

                    return new HtmlString($html.'</tbody></table>');
                }),
        ];
    }
}
