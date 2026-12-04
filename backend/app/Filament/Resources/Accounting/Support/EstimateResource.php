<?php

namespace App\Filament\Resources\Accounting\Support;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Estimate;
use App\Services\Accounting\EstimateService;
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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Quotes (to customers) and purchase orders (to suppliers). They never post; "Convert" creates the draft invoice / bill. */
abstract class EstimateResource extends Resource
{
    protected static ?string $model = Estimate::class;

    abstract public static function kind(): string; // quote | purchase_order

    public static function isQuote(): bool
    {
        return static::kind() === 'quote';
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
        return Acc::can('post') && ! in_array($record->status, ['converted', 'void'], true);
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function formSchema(): array
    {
        $quote = static::isQuote();
        $kind = $quote ? 'customer' : 'supplier';
        $s = AccountingSetting::current();

        return [
            Grid::make(4)->schema([
                Select::make('contact_id')->label($quote ? 'Customer' : 'Supplier')->required()->searchable()->options(fn () => Contact::options($kind))
                    ->createOptionForm([TextInput::make('name')->required()->maxLength(255), TextInput::make('email')->email(), TextInput::make('phone')->maxLength(40)])
                    ->createOptionUsing(fn (array $data) => Contact::query()->create($data + ['type' => $kind])->id)->columnSpan(2),
                DatePicker::make('date')->required()->default(now()->toDateString())->native(false)->displayFormat('d M Y'),
                DatePicker::make('expiry_date')->label($quote ? 'Valid until' : 'Deliver by')->native(false)->displayFormat('d M Y')
                    ->default($quote ? now()->addDays((int) $s->quote_valid_days ?: 30)->toDateString() : null),
                TextInput::make('title')->label($quote ? 'Quote title (e.g. "Corporate wellness programme 2027")' : 'Title')->maxLength(255)->columnSpan(2),
                TextInput::make('reference')->label($quote ? 'Customer reference' : 'Supplier quote no.')->maxLength(255)->columnSpan(2),
            ]),
            Acc::linesRepeater(fn () => $quote ? Account::options(['income', 'liability']) : Account::options(['expense', 'asset', 'liability']), false),
            Placeholder::make('totals')->hiddenLabel()->content(fn (Get $get) => Acc::totals((array) $get('lines'))),
            Grid::make(2)->schema([
                Textarea::make('notes')->label('Notes (shown on the document)')->rows(3)->maxLength(3000),
                Textarea::make('terms')->label('Terms & conditions')->rows(3)->maxLength(5000)->default($quote ? $s->quote_terms : null),
            ]),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formSchema());
    }

    public static function fillFrom(Estimate $e): array
    {
        return $e->only(['contact_id', 'reference', 'title', 'notes', 'terms']) + [
            'date' => $e->date?->toDateString(), 'expiry_date' => $e->expiry_date?->toDateString(),
            'lines' => $e->lines->map(fn ($l) => $l->only(['account_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_rate_id', 'cost_centre_id']))->values()->all(),
        ];
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label(static::isQuote() ? 'New quote' : 'New purchase order')->modalWidth('7xl')
            ->using(fn (array $data) => Acc::orHalt(fn () => app(EstimateService::class)->save(new Estimate(['kind' => static::kind()]), $data, Auth::user())))
            ->successNotificationTitle('Saved as draft');
    }

    public static function table(Table $table): Table
    {
        $quote = static::isQuote();
        $printKind = static::kind();

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('contact'))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('contact.name')->label($quote ? 'Customer' : 'Supplier')->searchable()->wrap(),
                TextColumn::make('title')->searchable()->limit(40)->toggleable(),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('expiry_date')->label($quote ? 'Valid until' : 'Deliver by')->date('d M Y')->sortable()->placeholder('—')
                    ->color(fn (Estimate $r) => $r->isExpired() ? 'danger' : null),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, Estimate $r) => $r->isExpired() ? 'Expired' : (Estimate::STATUSES[$state] ?? $state))
                    ->color(fn ($state, Estimate $r) => $r->isExpired() ? 'danger' : match ($state) { 'accepted', 'converted' => 'success', 'sent' => 'info', 'declined', 'void' => 'danger', default => 'gray' }),
                TextColumn::make('emailed_at')->label('Emailed')->since()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(Estimate::STATUSES),
                SelectFilter::make('contact_id')->label($quote ? 'Customer' : 'Supplier')->options(fn () => Contact::options())->searchable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->modalWidth('7xl')
                        ->fillForm(fn (Estimate $record) => static::fillFrom($record->load('lines')))
                        ->using(fn (Estimate $record, array $data) => Acc::orHalt(fn () => app(EstimateService::class)->save($record, $data, Auth::user())))
                        ->successNotificationTitle('Saved'),
                    Action::make('print')->label('Print / PDF')->icon('heroicon-o-printer')
                        ->url(fn (Estimate $r) => route('accounting.print.document', ['kind' => $printKind, 'id' => $r->id]), shouldOpenInNewTab: true),
                    Acc::emailAction($printKind),
                    Action::make('sent')->label('Mark as sent')->icon('heroicon-o-paper-airplane')
                        ->visible(fn (Estimate $r) => Acc::can('post') && $r->status === 'draft')
                        ->action(fn (Estimate $record) => Acc::attempt(fn () => app(EstimateService::class)->setStatus($record, 'sent'), 'Marked as sent')),
                    Action::make('accepted')->label($quote ? 'Customer accepted' : 'Supplier confirmed')->icon('heroicon-o-hand-thumb-up')->color('success')
                        ->visible(fn (Estimate $r) => Acc::can('post') && in_array($r->status, ['draft', 'sent'], true))
                        ->action(fn (Estimate $record) => Acc::attempt(fn () => app(EstimateService::class)->setStatus($record, 'accepted'), 'Marked as accepted')),
                    Action::make('declined')->label('Declined')->icon('heroicon-o-hand-thumb-down')->color('danger')
                        ->visible(fn (Estimate $r) => Acc::can('post') && in_array($r->status, ['draft', 'sent'], true))
                        ->requiresConfirmation()
                        ->action(fn (Estimate $record) => Acc::attempt(fn () => app(EstimateService::class)->setStatus($record, 'declined'), 'Marked as declined')),
                    Action::make('convert')->label($quote ? 'Convert to invoice' : 'Convert to bill')->icon('heroicon-o-arrow-right-circle')->color('primary')
                        ->visible(fn (Estimate $r) => Acc::can('post') && in_array($r->status, ['draft', 'sent', 'accepted'], true))
                        ->fillForm(['date' => now()->toDateString()])
                        ->schema([DatePicker::make('date')->label($quote ? 'Invoice date' : 'Bill date')->required()->native(false)->displayFormat('d M Y')])
                        ->modalDescription($quote ? 'Creates a draft invoice with the same lines. Review it, then approve it under Invoices.' : 'Creates a draft bill with the same lines. Review it, then approve it under Bills.')
                        ->action(fn (Estimate $record, array $data) => Acc::orHalt(function () use ($record, $data) {
                            $doc = app(EstimateService::class)->convert($record, Auth::user(), $data['date']);
                            \Filament\Notifications\Notification::make()->title('Draft '.$doc->number.' created')->success()
                                ->actions([Action::make('open')->label('Open '.($doc instanceof \App\Models\Accounting\Invoice ? 'invoices' : 'bills'))
                                    ->url(($doc instanceof \App\Models\Accounting\Invoice ? \App\Filament\Resources\Accounting\Invoices\InvoiceResource::class : \App\Filament\Resources\Accounting\Bills\BillResource::class)::getUrl())])
                                ->send();
                        })),
                    Action::make('duplicate')->label('Duplicate')->icon('heroicon-o-document-duplicate')
                        ->visible(fn () => Acc::can('post'))
                        ->action(fn (Estimate $record) => Acc::attempt(fn () => app(EstimateService::class)->duplicate($record, Auth::user()), 'Copied as a new draft')),
                    Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (Estimate $r) => Acc::can('post') && ! in_array($r->status, ['converted', 'void'], true))
                        ->requiresConfirmation()
                        ->action(fn (Estimate $record) => Acc::attempt(fn () => app(EstimateService::class)->setStatus($record, 'void'), 'Voided')),
                ]),
            ]);
    }
}
