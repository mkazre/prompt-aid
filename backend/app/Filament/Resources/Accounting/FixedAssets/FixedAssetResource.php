<?php

namespace App\Filament\Resources\Accounting\FixedAssets;

use App\Filament\Resources\Accounting\FixedAssets\Pages\ManageFixedAssets;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\Contact;
use App\Models\Accounting\CostCentre;
use App\Models\Accounting\FixedAsset;
use App\Services\Accounting\AssetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

class FixedAssetResource extends Resource
{
    protected static ?string $model = FixedAsset::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Fixed assets';

    protected static ?string $modelLabel = 'fixed asset';

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'accounting/fixed-assets';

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
        return Acc::can('post') && $record->status !== 'disposed';
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function formSchema(bool $creating = true): array
    {
        return [
            Section::make('Asset')->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2)->placeholder('e.g. Toyota Quantum shuttle CA 123-456'),
                Select::make('asset_account_id')->label('Category (asset account)')->required()
                    ->options(fn () => Account::options(subtypes: ['fixed_asset']))->searchable(),
                TextInput::make('serial_number')->label('Serial / registration no.')->maxLength(255),
                TextInput::make('location')->maxLength(255),
                Select::make('cost_centre_id')->label('Cost centre')->options(fn () => CostCentre::options()),
                Select::make('supplier_id')->label('Supplier')->options(fn () => Contact::options('supplier'))->searchable(),
                TextInput::make('description')->maxLength(255)->columnSpan(2),
            ]),
            Section::make('Cost & depreciation')->columns(3)->schema([
                DatePicker::make('purchase_date')->required()->native(false)->displayFormat('d M Y')->default(now()->toDateString())->live(),
                TextInput::make('cost')->label('Cost (excl. VAT if claimed)')->numeric()->required()->prefix('R')->minValue(0.01),
                TextInput::make('residual_value')->label('Residual value')->numeric()->default(0)->prefix('R'),
                Select::make('method')->options(FixedAsset::METHODS)->required()->default('straight_line')->live(),
                TextInput::make('useful_life_months')->label('Useful life (months)')->numeric()->minValue(1)
                    ->visible(fn (Get $get) => $get('method') === 'straight_line')->required(fn (Get $get) => $get('method') === 'straight_line')
                    ->helperText('SARS wear & tear guide: computers 36, vehicles 60, furniture 72, software 24.'),
                TextInput::make('rate_percent')->label('Rate per year (%)')->numeric()->minValue(0.01)
                    ->visible(fn (Get $get) => $get('method') === 'reducing_balance')->required(fn (Get $get) => $get('method') === 'reducing_balance'),
                DatePicker::make('depreciation_start')->label('Depreciate from')->native(false)->displayFormat('d M Y')
                    ->helperText('Defaults to the purchase date.'),
                TextInput::make('opening_accumulated')->label('Depreciation already written off')->numeric()->default(0)->prefix('R')
                    ->helperText('Only for assets taken on from a previous system.'),
                Select::make('expense_account_id')->label('Depreciation expense account')->options(fn () => Account::options(['expense']))
                    ->default(fn () => Account::systemId('depreciation')),
                Select::make('accumulated_account_id')->label('Accumulated depreciation account')->options(fn () => Account::options(subtypes: ['fixed_asset']))
                    ->default(fn () => Account::systemId('accumulated_depreciation')),
            ]),
            ...($creating ? [Section::make('Is the purchase already in the books?')->schema([
                Select::make('post_acquisition_from')->label('Post the purchase now, paid from…')
                    ->options(fn () => ['' => 'No: it is already captured (bill or payment coded to the asset account)'] + Account::options(['asset', 'liability', 'equity']))
                    ->helperText('Choose a bank account for a cash purchase, a loan account for financed assets, or "Opening Balance Equity" for assets taken on from before this system.'),
            ])] : []),
            Textarea::make('notes')->rows(2)->maxLength(2000),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formSchema());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('number')
            ->modifyQueryUsing(fn ($query) => $query->with('assetAccount'))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->searchable()->wrap()->description(fn (FixedAsset $r) => $r->serial_number),
                TextColumn::make('assetAccount.name')->label('Category')->toggleable(),
                TextColumn::make('purchase_date')->label('Purchased')->date('d M Y')->sortable(),
                TextColumn::make('cost')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->sortable(),
                TextColumn::make('accumulated')->label('Depreciated')->state(fn (FixedAsset $r) => $r->accumulated())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('book_value')->label('Book value')->state(fn (FixedAsset $r) => $r->status === 'disposed' ? 0 : $r->bookValue())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold'),
                TextColumn::make('method')->formatStateUsing(fn ($state, FixedAsset $r) => match ($state) {
                    'straight_line' => 'Straight line · '.$r->useful_life_months.' months', 'reducing_balance' => 'Reducing · '.$r->rate_percent.'% p.a.', default => 'Not depreciated',
                })->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state, FixedAsset $r) => $state === 'disposed' ? 'Disposed '.$r->disposed_on?->format('d M Y') : 'In use')
                    ->color(fn ($state) => $state === 'disposed' ? 'gray' : 'success'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['active' => 'In use', 'disposed' => 'Disposed'])->default('active'),
                SelectFilter::make('asset_account_id')->label('Category')->options(fn () => Account::options(subtypes: ['fixed_asset'])),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->modalWidth('5xl')
                        ->schema(static::formSchema(false))
                        ->fillForm(fn (FixedAsset $record) => $record->attributesToArray() + [
                            'purchase_date' => $record->purchase_date?->toDateString(), 'depreciation_start' => $record->depreciation_start?->toDateString()])
                        ->using(fn (FixedAsset $record, array $data) => Acc::orHalt(fn () => app(AssetService::class)->save($record, $data + [
                            'depreciation_start' => $data['depreciation_start'] ?: $data['purchase_date']], Auth::user())))
                        ->successNotificationTitle('Saved'),
                    Action::make('schedule')->label('Depreciation schedule')->icon('heroicon-o-calendar-days')->color('gray')
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (FixedAsset $record) => new HtmlString(static::scheduleHtml($record))),
                    Action::make('dispose')->label('Sell / scrap')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('danger')
                        ->visible(fn (FixedAsset $r) => Acc::can('post') && $r->status !== 'disposed')
                        ->fillForm(['date' => now()->toDateString(), 'proceeds' => 0])
                        ->schema([
                            Grid::make(2)->schema([
                                DatePicker::make('date')->label('Disposal date')->required()->native(false)->displayFormat('d M Y'),
                                TextInput::make('proceeds')->label('Sold for (0 if scrapped)')->numeric()->prefix('R')->default(0),
                                Select::make('bank_account_id')->label('Proceeds paid into')->options(fn () => Account::options(subtypes: ['bank']))->columnSpanFull(),
                            ]),
                        ])
                        ->modalDescription('Removes the asset from the books and records the profit or loss on disposal. Post depreciation up to the disposal month first.')
                        ->action(fn (FixedAsset $record, array $data) => Acc::orHalt(fn () => app(AssetService::class)->dispose($record, $data, Auth::user()), 'Disposed')),
                ]),
            ]);
    }

    protected static function scheduleHtml(FixedAsset $a): string
    {
        $svc = app(AssetService::class);
        $rows = '';
        $acc = $a->opening_accumulated;
        $posted = $a->depreciations()->pluck('amount', 'period');
        $m = $a->depreciation_start->copy()->startOfMonth();
        $nv = $a->cost - $acc;
        for ($i = 0; $i < 120 && $a->method !== 'none'; $i++, $m->addMonth()) {
            $p = $m->format('Y-m');
            if (isset($posted[$p])) {
                $amt = (float) $posted[$p];
                $state = 'Posted';
            } else {
                // Projection from the book value so far.
                $depreciable = round($a->cost - $a->residual_value - $acc, 2);
                $amt = $depreciable <= 0 ? 0 : min($depreciable, $a->method === 'reducing_balance'
                    ? round(($a->cost - $acc) * (float) $a->rate_percent / 100 / 12, 2)
                    : round(($a->cost - $a->residual_value) / max(1, (int) $a->useful_life_months), 2));
                $state = 'Planned';
            }
            if ($amt <= 0) {
                break;
            }
            $acc = round($acc + $amt, 2);
            $rows .= '<tr><td style="padding:4px 8px">'.$m->format('M Y').'</td><td style="padding:4px 8px;text-align:right">'.e(Acc::money($amt)).'</td><td style="padding:4px 8px;text-align:right">'.e(Acc::money($acc)).'</td><td style="padding:4px 8px;text-align:right">'.e(Acc::money($a->cost - $acc)).'</td><td style="padding:4px 8px;color:'.($state === 'Posted' ? '#1F7A4C' : '#6b7280').'">'.$state.'</td></tr>';
        }
        $head = '<tr style="font-size:11px;text-transform:uppercase;color:#6b7280"><th style="text-align:left;padding:4px 8px">Month</th><th style="text-align:right;padding:4px 8px">Depreciation</th><th style="text-align:right;padding:4px 8px">Accumulated</th><th style="text-align:right;padding:4px 8px">Book value</th><th></th></tr>';

        return $rows ? '<div style="max-height:60vh;overflow:auto"><table style="width:100%;border-collapse:collapse;font-size:13px;font-variant-numeric:tabular-nums">'.$head.$rows.'</table></div>'
            : '<p style="color:#6b7280">This asset is not depreciated (or is fully depreciated).</p>';
    }

    public static function getPages(): array
    {
        return ['index' => ManageFixedAssets::route('/')];
    }
}
