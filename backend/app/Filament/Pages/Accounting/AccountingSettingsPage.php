<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\PlatformBridge;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Accounting → Settings: financial year, lock date, invoices, VAT, marketplace posting. */
class AccountingSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = Acc::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Accounting settings';

    protected static ?string $slug = 'accounting/settings';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.payment-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Acc::can('manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        ChartOfAccounts::ensure();
        $s = AccountingSetting::current();
        $this->form->fill([
            'financial_year_start_month' => (string) $s->financial_year_start_month,
            'lock_date' => $s->lock_date?->toDateString(),
            'invoice_prefix' => $s->invoice_prefix,
            'invoice_due_days' => $s->invoice_due_days,
            'invoice_footer' => $s->invoice_footer,
            'quote_prefix' => $s->quote_prefix, 'po_prefix' => $s->po_prefix, 'credit_note_prefix' => $s->credit_note_prefix,
            'quote_valid_days' => $s->quote_valid_days, 'quote_terms' => $s->quote_terms, 'email_message' => $s->email_message, 'email_reply_to' => $s->email_reply_to,
            'default_bank_account_id' => $s->default_bank_account_id,
            'vat_registered' => $s->vat_registered,
            'vat_number' => $s->vat_number,
            'platform_posting_enabled' => $s->platform_posting_enabled,
            'platform_posting_from' => $s->platform_posting_from?->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [(string) $m => Carbon::create(2000, $m, 1)->format('F')])->all();

        return $schema->components([
            Section::make('Books')->schema([
                Grid::make(3)->schema([
                    Select::make('financial_year_start_month')->label('Financial year starts in')->options($months)->required()
                        ->helperText('Most SA companies: March (year end February).'),
                    DatePicker::make('lock_date')->label('Books locked up to')->native(false)->maxDate(now())
                        ->helperText('Nothing on or before this date can be posted, edited or voided (e.g. after the year-end or a VAT return).'),
                    Select::make('default_bank_account_id')->label('Main bank account')->options(fn () => Account::options(subtypes: ['bank']))->required()
                        ->helperText('Used for provider payouts and as the default on payments.'),
                ]),
            ]),
            Section::make('VAT')->schema([
                Grid::make(3)->schema([
                    Toggle::make('vat_registered')->label('Prompt Aid is registered for VAT')->live()
                        ->helperText('When on: new lines default to 15% and platform commission / fees are booked VAT-inclusive with output VAT split out. Turn on from your VAT registration date.'),
                    TextInput::make('vat_number')->label('VAT number')->maxLength(30)->visible(fn (Get $get) => (bool) $get('vat_registered')),
                ]),
            ]),
            Section::make('Invoices')->schema([
                Grid::make(3)->schema([
                    TextInput::make('invoice_prefix')->label('Invoice number prefix')->required()->maxLength(10),
                    TextInput::make('invoice_due_days')->label('Default payment terms (days)')->numeric()->minValue(0)->maxValue(365)->required(),
                    Textarea::make('invoice_footer')->label('Invoice footer (banking details etc.)')->rows(3)->maxLength(500)->columnSpanFull(),
                ]),
            ]),
            Section::make('Quotes, purchase orders & credit notes')->schema([
                Grid::make(4)->schema([
                    TextInput::make('quote_prefix')->label('Quote prefix')->required()->maxLength(10),
                    TextInput::make('po_prefix')->label('Purchase order prefix')->required()->maxLength(10),
                    TextInput::make('credit_note_prefix')->label('Credit note prefix')->required()->maxLength(10),
                    TextInput::make('quote_valid_days')->label('Quotes valid for (days)')->numeric()->minValue(1)->maxValue(365)->required(),
                    Textarea::make('quote_terms')->label('Default terms & conditions on quotes')->rows(3)->maxLength(5000)->columnSpanFull(),
                ]),
            ]),
            Section::make('Email')->description(\App\Services\Accounting\DocumentMailer::mailConfigured()
                    ? 'Invoices, quotes, credit notes and statements can be emailed from their row menu.'
                    : 'Email is not configured on this server yet (MAIL_MAILER). Documents can still be printed / saved as PDF.')
                ->schema([
                    Grid::make(2)->schema([
                        Textarea::make('email_message')->label('Default covering message')->rows(4)->maxLength(2000)
                            ->placeholder("Good day,\n\nPlease find your document below. Contact us if you have any questions.\n\nKind regards\nPrompt Aid accounts"),
                        TextInput::make('email_reply_to')->label('Replies go to')->email()->maxLength(255)->placeholder('accounts@promptaid.co.za'),
                    ]),
                ]),
            Section::make('Marketplace → books')
                ->description('Patient payments, commission, patient fees, refunds and provider payouts are posted into the books automatically every few minutes.')
                ->schema([
                    Grid::make(3)->schema([
                        Toggle::make('platform_posting_enabled')->label('Post marketplace activity automatically'),
                        DatePicker::make('platform_posting_from')->label('Bring in activity from')->native(false)
                            ->helperText('Activity before this date stays out of the books (enter it as opening balances instead).'),
                        Placeholder::make('status')->label('Status')->content(fn () => $this->statusHtml()),
                    ]),
                ]),
        ])->statePath('data');
    }

    protected function statusHtml(): HtmlString
    {
        $s = AccountingSetting::current();
        $pending = app(PlatformBridge::class)->pendingCount();
        $html = 'Last run: <b>'.e($s->platform_last_run_at?->diffForHumans() ?? 'never').'</b><br>Waiting to post: <b>'.$pending.'</b>';
        if ($s->platform_last_error) {
            $html .= '<br><span style="color:#C8102E">Last problem: '.e($s->platform_last_error).'</span>';
        }

        return new HtmlString($html);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('postNow')->label('Post marketplace activity now')->icon('heroicon-o-arrow-path')->color('gray')
                ->action(function () {
                    $r = app(PlatformBridge::class)->backfill(AccountingSetting::current()->platform_posting_from?->toDateString() ?? now()->toDateString(), 40);
                    Notification::make()->title('Posted '.$r['journals'].' journal(s), '.$r['payouts'].' payout leg(s)')
                        ->body($r['pending'] ? $r['pending'].' still waiting — run it again.' : 'Everything is in the books.')->success()->send();
                }),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $s = AccountingSetting::current();
        $from = ! empty($d['platform_posting_from']) ? Carbon::parse($d['platform_posting_from'])->toDateString() : null;
        $s->update([
            'financial_year_start_month' => max(1, min(12, (int) $d['financial_year_start_month'])),
            'lock_date' => ! empty($d['lock_date']) ? Carbon::parse($d['lock_date'])->toDateString() : null,
            'invoice_prefix' => trim((string) $d['invoice_prefix']) ?: 'INV-',
            'invoice_due_days' => max(0, min(365, (int) $d['invoice_due_days'])),
            'invoice_footer' => $d['invoice_footer'] ?? null,
            'quote_prefix' => trim((string) ($d['quote_prefix'] ?? '')) ?: 'QUO-', 'po_prefix' => trim((string) ($d['po_prefix'] ?? '')) ?: 'PO-',
            'credit_note_prefix' => trim((string) ($d['credit_note_prefix'] ?? '')) ?: 'CN-', 'quote_valid_days' => max(1, min(365, (int) ($d['quote_valid_days'] ?? 30))),
            'quote_terms' => $d['quote_terms'] ?? null, 'email_message' => $d['email_message'] ?? null, 'email_reply_to' => $d['email_reply_to'] ?? null,
            'default_bank_account_id' => $d['default_bank_account_id'] ?: null,
            'vat_registered' => (bool) ($d['vat_registered'] ?? false),
            'vat_number' => $d['vat_number'] ?? null,
            'platform_posting_enabled' => (bool) ($d['platform_posting_enabled'] ?? false),
            'platform_posting_from' => $from,
        ]);
        Notification::make()->title('Accounting settings saved')->success()->send();
        $this->mount();
    }
}
