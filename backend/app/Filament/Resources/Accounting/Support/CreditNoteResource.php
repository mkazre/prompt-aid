<?php

namespace App\Filament\Resources\Accounting\Support;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Contact;
use App\Models\Accounting\CreditAllocation;
use App\Models\Accounting\CreditNote;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Services\Accounting\CreditNoteService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** Customer credit notes (reduce debtors) and supplier credit notes (reduce creditors), applied to documents or refunded. */
abstract class CreditNoteResource extends Resource
{
    protected static ?string $model = CreditNote::class;

    abstract public static function kind(): string; // customer | supplier

    public static function isCustomer(): bool
    {
        return static::kind() === 'customer';
    }

    public static function printKind(): string
    {
        return static::isCustomer() ? 'credit_note' : 'supplier_credit';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('kind', static::kind());
    }

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return Acc::can('post');
    }

    public static function canEdit($record): bool
    {
        return Acc::can('post') && $record->status === 'draft';
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function formSchema(): array
    {
        $customer = static::isCustomer();
        $kind = $customer ? 'customer' : 'supplier';

        return [
            Grid::make(4)->schema([
                Select::make('contact_id')->label($customer ? 'Customer' : 'Supplier')->required()->searchable()->options(fn () => Contact::options($kind))->columnSpan(2),
                DatePicker::make('date')->required()->default(now()->toDateString())->native(false)->displayFormat('d M Y'),
                TextInput::make('reference')->label($customer ? 'Against invoice no.' : 'Supplier credit note no.')->maxLength(255)
                    ->helperText($customer ? 'If it matches an open invoice it is applied automatically on approval.' : null),
                TextInput::make('reason')->maxLength(255)->columnSpan(4)->placeholder($customer ? 'e.g. Service not delivered / overcharged' : 'e.g. Goods returned'),
            ]),
            Acc::linesRepeater(fn () => $customer ? Account::options(['income', 'liability']) : Account::options(['expense', 'asset', 'liability'])),
            Placeholder::make('totals')->hiddenLabel()->content(fn (Get $get) => Acc::totals((array) $get('lines'))),
            Textarea::make('notes')->rows(2)->maxLength(2000),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formSchema());
    }

    public static function fillFrom(CreditNote $c): array
    {
        return $c->only(['contact_id', 'reference', 'reason', 'notes']) + [
            'date' => $c->date?->toDateString(),
            'lines' => $c->lines->map(fn ($l) => $l->only(['account_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_rate_id', 'cost_centre_id']))->values()->all(),
        ];
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label(static::isCustomer() ? 'New credit note' : 'New supplier credit')->modalWidth('7xl')
            ->using(fn (array $data) => Acc::orHalt(fn () => app(CreditNoteService::class)->save(new CreditNote(['kind' => static::kind()]), $data, Auth::user())))
            ->successNotificationTitle('Saved as draft');
    }

    /** Open documents of the contact that the credit can be applied to. */
    protected static function openDocuments(CreditNote $c): array
    {
        $class = $c->isCustomer() ? Invoice::class : Bill::class;

        return $class::query()->where('contact_id', $c->contact_id)->whereIn('status', ['approved', 'partial'])->orderBy('date')->get()
            ->mapWithKeys(fn ($d) => [$d->id => $d->number.' · '.$d->date->format('d M Y').' · '.Acc::money($d->balanceDue()).' due'])->all();
    }

    public static function table(Table $table): Table
    {
        $customer = static::isCustomer();
        $printKind = static::printKind();
        $docClass = $customer ? Invoice::class : Bill::class;

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('contact'))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('contact.name')->label($customer ? 'Customer' : 'Supplier')->searchable()->wrap(),
                TextColumn::make('reference')->label('Against')->searchable()->placeholder('—'),
                TextColumn::make('reason')->limit(35)->toggleable(),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->sortable(),
                TextColumn::make('remaining')->label('Credit left')->state(fn (CreditNote $r) => in_array($r->status, ['draft', 'void'], true) ? null : $r->remaining())
                    ->formatStateUsing(fn ($state) => Acc::money($state))->placeholder('—')->alignEnd(),
                IconColumn::make('is_write_off')->label('Write-off')->boolean()->visible($customer)->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CreditNote::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'open' => 'warning', 'applied' => 'success', 'void' => 'danger', default => 'gray' }),
            ])
            ->filters([
                SelectFilter::make('status')->options(CreditNote::STATUSES),
                SelectFilter::make('contact_id')->label($customer ? 'Customer' : 'Supplier')->options(fn () => Contact::options())->searchable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->modalWidth('7xl')
                        ->fillForm(fn (CreditNote $record) => static::fillFrom($record->load('lines')))
                        ->using(fn (CreditNote $record, array $data) => Acc::orHalt(fn () => app(CreditNoteService::class)->save($record, $data, Auth::user())))
                        ->successNotificationTitle('Saved'),
                    Action::make('approve')->label('Approve & post')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (CreditNote $r) => Acc::can('post') && $r->status === 'draft')
                        ->requiresConfirmation()
                        ->modalDescription($customer ? 'Posts the credit (reduces income and what the customer owes). If the reference is one of their open invoices, the credit is applied to it.'
                            : 'Posts the credit (reduces expenses and what Prompt Aid owes). If the reference is one of their open bills, the credit is applied to it.')
                        ->action(fn (CreditNote $record) => Acc::attempt(function () use ($record, $docClass) {
                            $svc = app(CreditNoteService::class);
                            $cn = $svc->approve($record, Auth::user());
                            $doc = $cn->reference ? $docClass::query()->where('contact_id', $cn->contact_id)->where('number', $cn->reference)->whereIn('status', ['approved', 'partial'])->first() : null;
                            if ($doc) {
                                $svc->apply($cn, $doc, min($cn->remaining(), $doc->balanceDue()), null, Auth::user());
                            }
                        }, 'Approved and posted')),
                    Action::make('apply')->label($customer ? 'Apply to invoice' : 'Apply to bill')->icon('heroicon-o-link')->color('primary')
                        ->visible(fn (CreditNote $r) => Acc::can('post') && $r->status === 'open')
                        ->fillForm(fn (CreditNote $record) => ['amount' => $record->remaining(), 'date' => now()->toDateString()])
                        ->schema(fn (CreditNote $record) => [
                            Select::make('document_id')->label($customer ? 'Invoice' : 'Bill')->options(static::openDocuments($record))->required()
                                ->helperText(static::openDocuments($record) ? null : 'This contact has nothing outstanding: refund the credit instead.'),
                            Grid::make(2)->schema([
                                TextInput::make('amount')->numeric()->required()->prefix('R')->minValue(0.01),
                                DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                            ]),
                        ])
                        ->action(fn (CreditNote $record, array $data) => Acc::orHalt(fn () => app(CreditNoteService::class)->apply(
                            $record, $docClass::query()->findOrFail($data['document_id']), (float) $data['amount'], $data['date'], Auth::user()), 'Applied')),
                    Action::make('refund')->label($customer ? 'Refund to customer' : 'Record refund from supplier')->icon('heroicon-o-banknotes')
                        ->visible(fn (CreditNote $r) => Acc::can('post') && $r->status === 'open')
                        ->fillForm(fn (CreditNote $record) => ['amount' => $record->remaining(), 'date' => now()->toDateString(),
                            'bank_account_id' => AccountingSetting::current()->default_bank_account_id, 'method' => 'eft'])
                        ->schema([
                            Grid::make(2)->schema([
                                Select::make('bank_account_id')->label('Bank / cash account')->options(fn () => Account::options(subtypes: ['bank']))->required(),
                                DatePicker::make('date')->required()->native(false)->displayFormat('d M Y'),
                                TextInput::make('amount')->numeric()->required()->prefix('R')->minValue(0.01),
                                Select::make('method')->options(Payment::METHODS)->required(),
                                TextInput::make('reference')->maxLength(255)->columnSpanFull(),
                            ]),
                        ])
                        ->action(fn (CreditNote $record, array $data) => Acc::orHalt(fn () => app(CreditNoteService::class)->refund($record, $data, Auth::user()), 'Refund recorded')),
                    Action::make('usage')->label('Where it was used')->icon('heroicon-o-list-bullet')->color('gray')
                        ->visible(fn (CreditNote $r) => $r->allocations()->exists())
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (CreditNote $record) => new HtmlString(static::usageHtml($record)))
                        ->schema(fn (CreditNote $record) => $record->allocations()->whereNull('payment_id')->exists() && Acc::can('post') ? [
                            Select::make('remove')->label('Take the credit off a document (optional)')
                                ->options($record->allocations()->whereNull('payment_id')->get()->mapWithKeys(fn ($a) => [$a->id => ($a->document?->number ?? '?').' · '.Acc::money($a->amount)])->all())
                                ->live()->afterStateUpdated(function ($state, CreditNote $record) {
                                    if ($state && ($a = CreditAllocation::query()->where('credit_note_id', $record->id)->find($state))) {
                                        Acc::attempt(fn () => app(CreditNoteService::class)->unapply($a), 'Removed from '.($a->document?->number ?? 'the document'));
                                    }
                                }),
                        ] : []),
                    Action::make('print')->label('Print / PDF')->icon('heroicon-o-printer')
                        ->url(fn (CreditNote $r) => route('accounting.print.document', ['kind' => $printKind, 'id' => $r->id]), shouldOpenInNewTab: true),
                    Acc::emailAction($printKind),
                    Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (CreditNote $r) => Acc::can('post') && $r->status !== 'void' && ! $r->allocations()->exists())
                        ->requiresConfirmation()->modalDescription('Voiding removes it from the books (the posting stays in the audit trail).')
                        ->action(fn (CreditNote $record) => Acc::attempt(fn () => app(CreditNoteService::class)->void($record), 'Voided')),
                    Action::make('deleteDraft')->label('Delete draft')->icon('heroicon-o-trash')->color('danger')
                        ->visible(fn (CreditNote $r) => Acc::can('post') && $r->status === 'draft')
                        ->requiresConfirmation()
                        ->action(function (CreditNote $record) {
                            $record->lines()->delete();
                            $record->delete();
                        }),
                ]),
            ]);
    }

    protected static function usageHtml(CreditNote $c): string
    {
        $rows = $c->allocations()->with(['document', 'payment'])->orderBy('date')->get()->map(function ($a) {
            $what = $a->payment_id ? 'Refund '.($a->payment?->number ?? '').($a->payment?->status === 'void' ? ' (voided)' : '') : 'Applied to '.($a->document?->number ?? '?');

            return '<tr><td style="padding:6px 8px">'.e($a->date->format('d M Y')).'</td><td style="padding:6px 8px">'.e($what).'</td><td style="padding:6px 8px;text-align:right">'.e(Acc::money($a->amount)).'</td></tr>';
        })->implode('');

        return '<table style="width:100%;border-collapse:collapse;font-size:13px">'.$rows.'<tr><td></td><td style="padding:6px 8px;font-weight:700">Credit left</td><td style="padding:6px 8px;text-align:right;font-weight:700">'.e(Acc::money($c->remaining())).'</td></tr></table>';
    }
}
