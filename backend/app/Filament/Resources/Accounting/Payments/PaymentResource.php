<?php

namespace App\Filament\Resources\Accounting\Payments;

use App\Filament\Resources\Accounting\Payments\Pages\ManagePayments;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Accounting\TaxRate;
use App\Services\Accounting\PaymentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Accounting → Payments: money in and out of bank, cash and gateway accounts. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Payments & receipts';

    protected static ?string $modelLabel = 'payment';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'accounting/payments';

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
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    protected static function openDocuments(string $direction, ?int $contactId): array
    {
        $class = $direction === 'made' ? Bill::class : Invoice::class;

        return $class::query()->with('contact')->whereIn('status', ['approved', 'partial'])
            ->when($contactId, fn ($q) => $q->where('contact_id', $contactId))
            ->orderBy('due_date')->limit(200)->get()
            ->mapWithKeys(fn ($d) => [$d->id => $d->number.' · '.$d->contact->name.' · '.Acc::money($d->balanceDue()).' due'])->all();
    }

    protected static function lineSchema(bool $vat): array
    {
        return [
            Grid::make(12)->schema([
                Select::make('account_id')->label('Account')->required()->searchable()->options(fn () => Account::options())->columnSpan(4),
                TextInput::make('description')->maxLength(255)->columnSpan($vat ? 4 : 5),
                TextInput::make('amount')->label($vat ? 'Amount (incl. VAT)' : 'Amount')->numeric()->required()->minValue(0.01)->live(onBlur: true)->columnSpan($vat ? 2 : 3),
                Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId())->visible($vat)->columnSpan(2),
            ]),
        ];
    }

    public static function createAction(): CreateAction
    {
        $vat = AccountingSetting::current()->vat_registered;

        return CreateAction::make()->label('Record payment / receipt')->modalWidth('6xl')
            ->schema([
                Grid::make(4)->schema([
                    ToggleButtons::make('direction')->label('Money')->options(['received' => 'In (receipt)', 'made' => 'Out (payment)'])
                        ->colors(['received' => 'success', 'made' => 'danger'])->inline()->required()->default('made')->live()->columnSpan(2),
                    Radio::make('mode')->label('This is for')->options(['lines' => 'Coding to accounts (spend / receive money)', 'documents' => 'Paying invoices / bills'])
                        ->default('lines')->required()->live()->columnSpan(2),
                    Select::make('bank_account_id')->label('Bank / cash / gateway')->options(fn () => Account::options(subtypes: ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    DatePicker::make('date')->required()->default(now()->toDateString())->native(false)->displayFormat('d M Y'),
                    Select::make('contact_id')->label('Customer / supplier')->searchable()->options(fn () => Contact::options())->live(),
                    Select::make('method')->options(Payment::METHODS)->default('eft')->required(),
                    TextInput::make('reference')->maxLength(255)->columnSpan(2),
                    TextInput::make('memo')->label('Description')->maxLength(255)->columnSpan(2),
                ]),
                Repeater::make('allocations')->label('Invoices / bills paid')->visible(fn (Get $get) => $get('mode') === 'documents')
                    ->addActionLabel('Add invoice / bill')->defaultItems(1)->live()
                    ->schema([
                        Grid::make(12)->schema([
                            Select::make('id')->label('Document')->required()->searchable()
                                ->options(fn (Get $get) => static::openDocuments((string) $get('../../direction'), $get('../../contact_id') ? (int) $get('../../contact_id') : null))
                                ->columnSpan(9),
                            TextInput::make('amount')->numeric()->required()->minValue(0.01)->live(onBlur: true)->columnSpan(3),
                        ]),
                    ]),
                Repeater::make('lines')->label('Lines')->visible(fn (Get $get) => $get('mode') !== 'documents')
                    ->addActionLabel('Add line')->defaultItems(1)->live()->schema(static::lineSchema($vat)),
                Placeholder::make('total')->hiddenLabel()->content(function (Get $get) {
                    $rows = $get('mode') === 'documents' ? (array) $get('allocations') : (array) $get('lines');

                    return new HtmlString('<div style="text-align:right">Total <b style="font-size:1.1em">'.e(Acc::money(collect($rows)->sum(fn ($r) => (float) ($r['amount'] ?? 0)))).'</b></div>');
                }),
                FileUpload::make('receipt')->label('Proof of payment / slip (optional)')->disk('local')->directory('accounting/receipts')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(8192),
            ])
            ->using(function (array $data) {
                $payload = ['direction' => $data['direction'], 'bank_account_id' => $data['bank_account_id'], 'date' => $data['date'],
                    'contact_id' => $data['contact_id'] ?? null, 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'memo' => $data['memo'] ?? null];
                if (($data['mode'] ?? 'lines') === 'documents') {
                    $payload['allocations'] = array_values($data['allocations'] ?? []);
                } else {
                    $payload['lines'] = array_values($data['lines'] ?? []);
                }
                $payment = Acc::orHalt(fn () => app(PaymentService::class)->record($payload, Auth::user()));
                if (! empty($data['receipt'])) {
                    $payment->update(['receipt_path' => is_array($data['receipt']) ? reset($data['receipt']) : $data['receipt']]);
                }

                return $payment;
            })
            ->successNotificationTitle('Recorded and posted');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contact', 'bankAccount']))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->weight('bold'),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('direction')->label('')->badge()->formatStateUsing(fn ($state) => $state === 'received' ? 'In' : 'Out')
                    ->color(fn ($state) => $state === 'received' ? 'success' : 'danger'),
                TextColumn::make('contact.name')->label('Contact')->searchable()->placeholder('—')->wrap(),
                TextColumn::make('bankAccount.name')->label('Account')->toggleable(),
                TextColumn::make('reference')->searchable()->limit(30)->toggleable(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->sortable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'void' ? 'gray' : 'success'),
            ])
            ->filters([
                SelectFilter::make('direction')->options(['received' => 'Money in', 'made' => 'Money out']),
                SelectFilter::make('bank_account_id')->label('Account')->options(fn () => Account::options(subtypes: ['bank'], activeOnly: false)),
                SelectFilter::make('status')->options(['posted' => 'Posted', 'void' => 'Void']),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')->label('View posting')->icon('heroicon-o-eye')
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (Payment $r) => view('filament.accounting.journal', ['entry' => $r->journal?->load('lines.account', 'lines.contact'), 'payment' => $r->load('allocations.document')])),
                    Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')
                        ->visible(fn (Payment $r) => Acc::can('post') && $r->status === 'posted')
                        ->fillForm(fn (Payment $record) => app(PaymentService::class)->snapshot($record))
                        ->schema(fn (Payment $record) => [
                            Grid::make(2)->schema([
                                DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                                Select::make('method')->options(Payment::METHODS)->required(),
                                TextInput::make('reference')->maxLength(255),
                                TextInput::make('memo')->label('Description')->maxLength(255),
                            ]),
                            Repeater::make('lines')->visible($record->allocations()->doesntExist())->schema(static::lineSchema(AccountingSetting::current()->vat_registered))
                                ->addActionLabel('Add line'),
                        ])
                        ->action(fn (Payment $record, array $data) => Acc::orHalt(fn () => app(PaymentService::class)->update($record, $data, Auth::user()), 'Payment updated')),
                    Action::make('receipt')->label('Attach slip')->icon('heroicon-o-paper-clip')
                        ->visible(fn (Payment $r) => Acc::can('post'))
                        ->schema([FileUpload::make('file')->disk('local')->directory('accounting/receipts')->required()
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)])
                        ->action(function (Payment $record, array $data) {
                            if ($record->receipt_path) {
                                Storage::disk('local')->delete($record->receipt_path);
                            }
                            $record->update(['receipt_path' => is_array($data['file']) ? reset($data['file']) : $data['file']]);
                        }),
                    Action::make('download')->label('Download slip')->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (Payment $r) => (bool) $r->receipt_path)
                        ->action(fn (Payment $record) => Storage::disk('local')->download($record->receipt_path)),
                    Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (Payment $r) => Acc::can('post') && $r->status === 'posted')
                        ->requiresConfirmation()->modalDescription('The posting is reversed out of the books and any invoices/bills it paid become open again.')
                        ->action(fn (Payment $record) => Acc::attempt(fn () => app(PaymentService::class)->void($record), 'Payment voided')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayments::route('/')];
    }
}
