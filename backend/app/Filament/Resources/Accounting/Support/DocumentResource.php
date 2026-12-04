<?php

namespace App\Filament\Resources\Accounting\Support;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Accounting\TaxRate;
use App\Services\Accounting\DocumentService;
use App\Services\Accounting\PaymentService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** Shared screen for invoices (money owed to Prompt Aid) and bills (money Prompt Aid owes suppliers). */
abstract class DocumentResource extends Resource
{
    abstract public static function kind(): string; // invoice | bill

    public static function isInvoice(): bool
    {
        return static::kind() === 'invoice';
    }

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return Acc::can('post');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('post');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function lineAccountOptions(): array
    {
        return static::isInvoice()
            ? Account::options(['income', 'liability'])
            : Account::options(['expense', 'asset', 'liability']);
    }

    public static function formSchema(): array
    {
        $vat = AccountingSetting::current()->vat_registered;
        $contactKind = static::isInvoice() ? 'customer' : 'supplier';
        $dueDays = (int) AccountingSetting::current()->invoice_due_days;
        $cc = \App\Models\Accounting\CostCentre::query()->where('is_active', true)->exists();

        return [
            Grid::make(4)->schema([
                Select::make('contact_id')->label(static::isInvoice() ? 'Customer' : 'Supplier')->required()->searchable()
                    ->options(fn () => Contact::options($contactKind))
                    ->createOptionForm([
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('email')->email()->maxLength(255),
                        TextInput::make('phone')->maxLength(40),
                        TextInput::make('vat_number')->label('VAT number')->maxLength(30),
                    ])
                    ->createOptionUsing(fn (array $data) => Contact::query()->create($data + ['type' => $contactKind])->id)
                    ->columnSpan(2),
                DatePicker::make('date')->required()->default(now()->toDateString())->native(false)->displayFormat('d M Y'),
                DatePicker::make('due_date')->label('Due')->required()->default(now()->addDays($dueDays)->toDateString())->native(false)->displayFormat('d M Y'),
                TextInput::make('reference')->label(static::isInvoice() ? 'Customer reference / order no.' : 'Supplier invoice no.')->maxLength(255)->columnSpan(2),
                Textarea::make('notes')->rows(1)->maxLength(2000)->columnSpan(2),
            ]),
            Repeater::make('lines')->label('Lines')->required()->minItems(1)->reorderable()->live()
                ->defaultItems(1)
                ->addActionLabel('Add line')
                ->schema([
                    Grid::make(12)->schema([
                        Select::make('account_id')->label('Account')->required()->searchable()->options(fn () => static::lineAccountOptions())->columnSpan(3),
                        TextInput::make('description')->required()->maxLength(255)->columnSpan(($vat ? 4 : 5) - ($cc ? 2 : 0)),
                        TextInput::make('quantity')->label('Qty')->numeric()->required()->default(1)->minValue(0.01)->live(onBlur: true)->columnSpan(1),
                        TextInput::make('unit_price')->label('Unit price (excl. VAT)')->numeric()->required()->step(0.01)->live(onBlur: true)->columnSpan($vat ? 2 : 3),
                        Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId())
                            ->visible($vat)->live()->columnSpan(2),
                        Select::make('cost_centre_id')->label('Cost centre')->options(fn () => \App\Models\Accounting\CostCentre::options())->visible($cc)->columnSpan(2),
                    ]),
                ]),
            Placeholder::make('totals')->hiddenLabel()->content(fn (Get $get) => static::totalsHtml((array) $get('lines'))),
        ];
    }

    public static function totalsHtml(array $lines): HtmlString
    {
        $rates = TaxRate::query()->pluck('rate', 'id');
        $sub = 0;
        $vat = 0;
        foreach ($lines as $l) {
            $net = round((float) ($l['quantity'] ?? 0) * (float) ($l['unit_price'] ?? 0), 2);
            $sub += $net;
            $vat += round($net * (float) ($rates[$l['tax_rate_id'] ?? 0] ?? 0) / 100, 2);
        }

        return new HtmlString('<div style="text-align:right;font-variant-numeric:tabular-nums;line-height:1.7">Subtotal <b>'.e(Acc::money($sub)).'</b>'
            .($vat ? ' &nbsp; VAT <b>'.e(Acc::money($vat)).'</b>' : '').' &nbsp; Total <b style="font-size:1.1em">'.e(Acc::money($sub + $vat)).'</b></div>');
    }

    /** Form state for an existing document. */
    public static function fillFrom(Model $doc): array
    {
        return [
            'contact_id' => $doc->contact_id, 'date' => $doc->date?->toDateString(), 'due_date' => $doc->due_date?->toDateString(),
            'reference' => $doc->reference, 'notes' => $doc->notes,
            'lines' => $doc->lines->map(fn ($l) => ['account_id' => $l->account_id, 'description' => $l->description, 'quantity' => $l->quantity,
                'unit_price' => $l->unit_price, 'tax_rate_id' => $l->tax_rate_id, 'cost_centre_id' => $l->cost_centre_id])->values()->all(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formSchema());
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label(static::isInvoice() ? 'New invoice' : 'New bill')->modalWidth('6xl')
            ->using(fn (array $data) => Acc::orHalt(fn () => app(DocumentService::class)->save(new (static::getModel()), $data, Auth::user())))
            ->successNotificationTitle(static::isInvoice() ? 'Draft invoice saved' : 'Draft bill saved');
    }

    public static function table(Table $table): Table
    {
        $isInvoice = static::isInvoice();

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('contact'))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('contact.name')->label($isInvoice ? 'Customer' : 'Supplier')->searchable()->wrap(),
                TextColumn::make('reference')->searchable()->toggleable()->limit(30),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('due_date')->label('Due')->date('d M Y')->sortable()
                    ->color(fn (Model $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->sortable(),
                TextColumn::make('balance')->label('Balance due')->state(fn (Model $r) => in_array($r->status, ['draft', 'void'], true) ? null : $r->balanceDue())
                    ->formatStateUsing(fn ($state) => Acc::money($state))->placeholder('—')->alignEnd(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, Model $r) => $r->isOverdue() ? 'Overdue' : (Invoice::STATUSES[$state] ?? $state))
                    ->color(fn ($state, Model $r) => $r->isOverdue() ? 'danger' : match ($state) { 'paid' => 'success', 'partial' => 'warning', 'approved' => 'info', 'void' => 'gray', default => 'gray' }),
            ])
            ->filters([
                SelectFilter::make('status')->options(Invoice::STATUSES),
                Filter::make('overdue')->label('Overdue')->query(fn (Builder $query) => $query->whereIn('status', ['approved', 'partial'])->whereDate('due_date', '<', now()->toDateString())),
                SelectFilter::make('contact_id')->label($isInvoice ? 'Customer' : 'Supplier')->options(fn () => Contact::options())->searchable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->modalWidth('6xl')
                        ->visible(fn (Model $r) => Acc::can('post') && ! in_array($r->status, ['paid', 'void'], true))
                        ->fillForm(fn (Model $record) => static::fillFrom($record->load('lines')))
                        ->using(fn (Model $record, array $data) => Acc::orHalt(fn () => app(DocumentService::class)->save($record, $data, Auth::user())))
                        ->successNotificationTitle('Saved'),
                    Action::make('approve')->label('Approve & post')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (Model $r) => Acc::can('post') && $r->status === 'draft')
                        ->requiresConfirmation()
                        ->modalDescription($isInvoice ? 'Posts the invoice to the books (debtors and income). It can still be edited until it is paid.' : 'Posts the bill to the books (creditors and expenses).')
                        ->action(fn (Model $record) => Acc::attempt(fn () => app(DocumentService::class)->approve($record, Auth::user()), 'Approved and posted')),
                    static::paymentAction(),
                    Action::make('print')->label($isInvoice ? 'Print / PDF' : 'Print')->icon('heroicon-o-printer')
                        ->url(fn (Model $r) => route('accounting.print.document', ['kind' => static::kind(), 'id' => $r->id]), shouldOpenInNewTab: true),
                    ...($isInvoice ? [Acc::emailAction('invoice')] : []),
                    Action::make('creditNote')->label($isInvoice ? 'Raise credit note' : 'Capture supplier credit')->icon('heroicon-o-receipt-refund')
                        ->visible(fn (Model $r) => Acc::can('post') && $r->isOpen())
                        ->requiresConfirmation()
                        ->modalDescription('Creates a draft credit note with the same lines. Adjust the amounts, then approve it: it is applied to this '.($isInvoice ? 'invoice' : 'bill').' automatically.')
                        ->action(fn (Model $record) => Acc::attempt(function () use ($record, $isInvoice) {
                            $cn = app(\App\Services\Accounting\CreditNoteService::class)->save(new \App\Models\Accounting\CreditNote(['kind' => $isInvoice ? 'customer' : 'supplier']),
                                \App\Services\Accounting\CreditNoteService::fromDocument($record), Auth::user());
                            $res = $isInvoice ? \App\Filament\Resources\Accounting\CreditNotes\CustomerCreditNoteResource::class : \App\Filament\Resources\Accounting\CreditNotes\SupplierCreditNoteResource::class;
                            \Filament\Notifications\Notification::make()->title('Draft '.$cn->number.' created')->body('Edit the amounts if it is a partial credit, then approve it.')
                                ->success()->actions([Action::make('open')->label('Open credit notes')->url($res::getUrl())])->send();
                        })),
                    ...($isInvoice ? [Action::make('writeOff')->label('Write off (bad debt)')->icon('heroicon-o-archive-box-x-mark')->color('danger')
                        ->visible(fn (Model $r) => Acc::can('post') && $r->isOpen())
                        ->fillForm(fn (Model $record) => ['amount' => $record->balanceDue(), 'date' => now()->toDateString()])
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('amount')->numeric()->required()->prefix('R')->minValue(0.01),
                                DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                                TextInput::make('reason')->maxLength(255)->columnSpanFull()->placeholder('e.g. Customer liquidated / uncollectable after 120 days'),
                            ]),
                        ])
                        ->modalDescription('Posts the unpaid amount to Bad Debts and closes it on this invoice (a write-off credit note is created for the audit trail).')
                        ->action(fn (Model $record, array $data) => Acc::orHalt(fn () => app(\App\Services\Accounting\CreditNoteService::class)
                            ->writeOff($record, (float) $data['amount'], $data['date'], $data['reason'] ?? null, Auth::user()), 'Written off'))] : []),
                    Action::make('duplicate')->label('Duplicate')->icon('heroicon-o-document-duplicate')
                        ->visible(fn () => Acc::can('post'))
                        ->action(fn (Model $record) => Acc::attempt(function () use ($record) {
                            $data = static::fillFrom($record->load('lines'));
                            $days = max(0, (int) $record->date->diffInDays($record->due_date));
                            $data['date'] = now()->toDateString();
                            $data['due_date'] = now()->addDays($days)->toDateString();
                            app(DocumentService::class)->save(new (static::getModel()), $data, Auth::user());
                        }, 'Copied as a new draft')),
                    Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (Model $r) => Acc::can('post') && $r->status !== 'void' && (float) $r->amount_paid <= 0 && (float) $r->amount_credited <= 0)
                        ->requiresConfirmation()->modalDescription('Voiding removes it from the books (the posting stays in the audit trail).')
                        ->action(fn (Model $record) => Acc::attempt(fn () => app(DocumentService::class)->void($record), 'Voided')),
                    Action::make('deleteDraft')->label('Delete draft')->icon('heroicon-o-trash')->color('danger')
                        ->visible(fn (Model $r) => Acc::can('post') && $r->status === 'draft')
                        ->requiresConfirmation()
                        ->action(function (Model $record) {
                            $record->lines()->delete();
                            $record->delete();
                        }),
                ]),
            ]);
    }

    public static function paymentAction(): Action
    {
        $isInvoice = static::isInvoice();

        return Action::make('pay')->label($isInvoice ? 'Record receipt' : 'Record payment')->icon('heroicon-o-banknotes')->color('primary')
            ->visible(fn (Model $r) => Acc::can('post') && $r->isOpen())
            ->fillForm(fn (Model $record) => [
                'bank_account_id' => AccountingSetting::current()->default_bank_account_id, 'date' => now()->toDateString(),
                'amount' => $record->balanceDue(), 'method' => 'eft',
            ])
            ->schema([
                Grid::make(2)->schema([
                    Select::make('bank_account_id')->label('Bank / cash account')->options(fn () => Account::options(subtypes: ['bank']))->required(),
                    DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                    TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('R'),
                    Select::make('method')->options(Payment::METHODS)->required(),
                    TextInput::make('reference')->maxLength(255)->columnSpanFull(),
                ]),
            ])
            ->action(fn (Model $record, array $data) => Acc::orHalt(fn () => app(PaymentService::class)->record([
                'direction' => $isInvoice ? 'received' : 'made', 'bank_account_id' => $data['bank_account_id'], 'date' => $data['date'],
                'contact_id' => $record->contact_id, 'method' => $data['method'], 'reference' => $data['reference'] ?? $record->number,
                'allocations' => [['id' => $record->id, 'amount' => $data['amount']]],
            ], Auth::user()), $isInvoice ? 'Receipt recorded' : 'Payment recorded'));
    }
}
