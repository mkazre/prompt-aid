<?php

namespace App\Filament\Resources\Payroll\PayItems;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\PayItems\Pages\ManagePayItems;
use App\Models\Accounting\Account;
use App\Models\Accounting\PayItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

class PayItemResource extends Resource
{
    protected static ?string $model = PayItem::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-list-bullet';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Pay items';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'payroll/pay-items';

    public static function canViewAny(): bool
    {
        return Acc::can('payroll');
    }

    public static function canCreate(): bool
    {
        return Acc::can('payroll');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('payroll');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->schema([
                TextInput::make('code')->required()->maxLength(20)->alphaDash()->disabled(fn (?PayItem $record) => (bool) $record?->is_system)
                    ->rule(fn (?PayItem $record) => Rule::unique('acc_pay_items', 'code')->ignore($record?->id)),
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                Select::make('category')->options(PayItem::CATEGORIES)->required()->live()->disabled(fn (?PayItem $record) => (bool) $record?->is_system),
                Select::make('calc_type')->label('Calculated as')->options(PayItem::CALC_TYPES)->required()->default('fixed')->live(),
                TextInput::make('multiplier')->numeric()->default(1)->helperText('e.g. 1.5 for overtime')
                    ->visible(fn (Get $get) => in_array($get('calc_type'), ['hours_x_rate', 'days_x_rate'], true)),
                TextInput::make('default_percent')->label('Default %')->numeric()->suffix('%')
                    ->visible(fn (Get $get) => in_array($get('calc_type'), ['percent_of_basic', 'percent_of_value'], true)),
                Select::make('deduction_type')->label('Type')->options(PayItem::DEDUCTION_TYPES)
                    ->visible(fn (Get $get) => in_array($get('category'), ['deduction', 'company_contribution'], true))
                    ->helperText('Pension, provident and retirement annuities reduce PAYE (within the 27.5% cap); medical aid gives tax credits.'),
            ]),
            Section::make('Tax & statutory')->schema([Grid::make(3)->schema([
                TextInput::make('irp5_code')->label('SARS IRP5 code')->maxLength(4)->helperText('e.g. 3601 salary, 3605 bonus, 3701 travel, 4001 pension'),
                TextInput::make('fringe_irp5_code')->label('Fringe benefit code')->maxLength(4)->helperText('Company contributions: 3817 retirement, 3810 medical')
                    ->visible(fn (Get $get) => $get('category') === 'company_contribution'),
                TextInput::make('taxable_percent')->label('Taxable portion')->numeric()->default(100)->minValue(0)->maxValue(100)->suffix('%')
                    ->visible(fn (Get $get) => in_array($get('category'), ['earning', 'allowance', 'fringe_benefit'], true)),
                Toggle::make('is_irregular')->label('Irregular (bonus-type) — annual-payment tax method')->inline(false)
                    ->visible(fn (Get $get) => in_array($get('category'), ['earning', 'allowance'], true)),
                Toggle::make('uif_applies')->label('Counts for UIF')->default(true)->inline(false),
                Toggle::make('sdl_applies')->label('Counts for SDL')->default(true)->inline(false),
                Toggle::make('coida_applies')->label('Counts for COIDA')->default(true)->inline(false),
            ])]),
            Section::make('Accounts')->schema([Grid::make(2)->schema([
                Select::make('expense_account_id')->label('Expense account (cost)')->options(fn () => Account::options(['expense']))->searchable()
                    ->helperText('Blank = Salaries & Wages'),
                Select::make('liability_account_id')->label('Liability account (paid over to)')->options(fn () => Account::options(['liability', 'asset']))->searchable()
                    ->helperText('For deductions and contributions; blank = Other deductions payable'),
            ])])->collapsed(),
            Grid::make(2)->schema([
                TextInput::make('sort')->numeric()->default(100),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')
            ->columns([
                TextColumn::make('code')->badge()->color('gray')->searchable(),
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('category')->formatStateUsing(fn ($state) => PayItem::CATEGORIES[$state] ?? $state)->badge()
                    ->color(fn ($state) => match ($state) { 'deduction' => 'danger', 'company_contribution' => 'info', 'fringe_benefit' => 'warning', default => 'success' }),
                TextColumn::make('calc_type')->label('Calculated as')->formatStateUsing(fn ($state) => PayItem::CALC_TYPES[$state] ?? $state)->toggleable(),
                TextColumn::make('irp5_code')->label('IRP5')->placeholder('—'),
                TextColumn::make('taxable_percent')->label('Taxable')->suffix('%')->toggleable(),
                IconColumn::make('is_irregular')->label('Irregular')->boolean()->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([SelectFilter::make('category')->options(PayItem::CATEGORIES)])
            ->recordActions([EditAction::make()->modalWidth('4xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayItems::route('/')];
    }
}
