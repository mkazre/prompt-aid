<?php

namespace App\Filament\Resources\Payroll\TaxTables;

use App\Filament\Resources\Payroll\TaxTables\Pages\ManagePayrollTaxTables;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\PayrollTaxTable;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Payroll setup → SARS tax tables (one per tax year; update from the Budget each February). */
class PayrollTaxTableResource extends Resource
{
    protected static ?string $model = PayrollTaxTable::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'SARS tax tables';

    protected static ?string $modelLabel = 'tax table';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'payroll/tax-tables';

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
                TextInput::make('label')->label('Tax year')->required()->maxLength(20)->placeholder('2027/28')
                    ->rule(fn (?Model $record) => Rule::unique('acc_payroll_tax_tables', 'label')->ignore($record?->id)),
                DatePicker::make('starts_on')->required()->native(false),
                DatePicker::make('ends_on')->required()->native(false)->after('starts_on'),
            ]),
            Repeater::make('brackets')->label('Annual tax brackets')->required()->minItems(1)->addActionLabel('Add bracket')
                ->schema([Grid::make(3)->schema([
                    TextInput::make('from')->label('Taxable income from (R)')->numeric()->required()->minValue(0),
                    TextInput::make('rate')->label('Rate on the excess (%)')->numeric()->required()->minValue(0)->maxValue(100),
                    TextInput::make('base')->label('Plus fixed tax (R)')->numeric()->required()->minValue(0),
                ])]),
            Section::make('Rebates, credits & contributions')->schema([
                Grid::make(3)->schema([
                    TextInput::make('rebate_primary')->label('Primary rebate (annual)')->numeric()->required(),
                    TextInput::make('rebate_secondary')->label('Secondary rebate 65+ (annual)')->numeric()->required(),
                    TextInput::make('rebate_tertiary')->label('Tertiary rebate 75+ (annual)')->numeric()->required(),
                    TextInput::make('medical_credit_main')->label('Medical credit: main + first dependant (monthly, each)')->numeric()->required(),
                    TextInput::make('medical_credit_additional')->label('Medical credit: each further dependant (monthly)')->numeric()->required(),
                    TextInput::make('uif_rate')->label('UIF rate % (each side)')->numeric()->required()->default(1),
                    TextInput::make('uif_monthly_ceiling')->label('UIF monthly ceiling')->numeric()->required(),
                    TextInput::make('sdl_rate')->label('SDL rate %')->numeric()->required()->default(1),
                    TextInput::make('sdl_annual_threshold')->label('SDL annual payroll threshold')->numeric()->required()->default(500000),
                    TextInput::make('retirement_cap_percent')->label('Retirement deduction cap %')->numeric()->required()->default(27.5),
                    TextInput::make('retirement_cap_annual')->label('Retirement deduction cap (annual R)')->numeric()->required()->default(350000),
                ]),
                TextInput::make('source_note')->label('Source / note')->maxLength(255),
            ]),
            Section::make('Related rates for the year')->schema([
                Grid::make(3)->schema([
                    TextInput::make('official_interest_rate')->label('Official interest rate % (repo + 1%)')->numeric()->default(8.25)
                        ->helperText('Low-interest staff loan fringe benefit. Update when the repo rate changes.'),
                    TextInput::make('minimum_wage_hourly')->label('National minimum wage (per hour)')->numeric()->prefix('R'),
                    TextInput::make('coida_earnings_ceiling')->label('COIDA earnings ceiling (annual)')->numeric()->prefix('R')
                        ->helperText('From the Compensation Fund notice; blank = not capped'),
                ]),
                Repeater::make('eti_bands')->label('Employment Tax Incentive (monthly)')->addActionLabel('Add band')->collapsed()
                    ->helperText('ETI = base + % × (remuneration − from). First 12 qualifying months, then the second 12.')
                    ->schema([Grid::make(6)->schema([
                        TextInput::make('from')->numeric()->required()->prefix('R'),
                        TextInput::make('to')->numeric()->required()->prefix('R'),
                        TextInput::make('first_base')->label('Yr 1 base')->numeric()->required(),
                        TextInput::make('first_pct')->label('Yr 1 %')->numeric()->required(),
                        TextInput::make('second_base')->label('Yr 2 base')->numeric()->required(),
                        TextInput::make('second_pct')->label('Yr 2 %')->numeric()->required(),
                    ])]),
            ])->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('label')->label('Tax year')->weight('bold'),
                TextColumn::make('starts_on')->date('d M Y'),
                TextColumn::make('ends_on')->date('d M Y'),
                TextColumn::make('rebate_primary')->label('Primary rebate')->formatStateUsing(fn ($state) => Acc::money($state)),
                TextColumn::make('source_note')->wrap()->limit(80)->toggleable(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('5xl'),
                Action::make('copy')->label('Copy for next year')->icon('heroicon-o-document-duplicate')
                    ->requiresConfirmation()->modalDescription('Creates next year\'s table with the same figures; then edit it from the SARS Budget tables.')
                    ->action(function (PayrollTaxTable $record) {
                        $next = $record->replicate();
                        $next->starts_on = $record->starts_on->copy()->addYear();
                        $next->ends_on = $record->ends_on->copy()->addYearNoOverflow()->endOfMonth();
                        $y = (int) $next->starts_on->format('Y');
                        $next->label = $y.'/'.substr((string) ($y + 1), -2);
                        $next->source_note = 'Copied from '.$record->label.' — update from the SARS Budget tables before use.';
                        if (! PayrollTaxTable::query()->where('label', $next->label)->exists()) {
                            $next->save();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayrollTaxTables::route('/')];
    }
}
