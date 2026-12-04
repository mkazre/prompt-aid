<?php

namespace App\Filament\Resources\Accounting\Employees;

use App\Filament\Resources\Accounting\Employees\Pages\ManageEmployees;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Employee;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Accounting → Employees (payroll register). ID, tax and bank numbers are encrypted at rest. */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Employees';

    protected static ?string $modelLabel = 'employee';

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'accounting/employees';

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
            Section::make('Employee')->schema([
                Grid::make(3)->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('employee_number')->label('Employee no.')->maxLength(20)
                        ->rule(fn (?Model $record) => Rule::unique('acc_employees', 'employee_number')->ignore($record?->id)),
                    TextInput::make('job_title')->maxLength(255),
                    TextInput::make('email')->email()->maxLength(255),
                    TextInput::make('phone')->maxLength(40),
                    Select::make('user_id')->label('Staff login (optional)')->searchable()
                        ->getSearchResultsUsing(fn (string $search) => User::query()->whereNotIn('role', [User::ROLE_PATIENT])
                            ->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%"))->limit(30)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value) => User::query()->whereKey($value)->value('name')),
                    DatePicker::make('start_date')->native(false),
                    DatePicker::make('end_date')->label('Last day (if left)')->native(false),
                    DatePicker::make('date_of_birth')->native(false)->helperText('Age 65+ / 75+ adds the SARS secondary / tertiary rebate'),
                    TextInput::make('id_number')->label('SA ID / passport no.')->maxLength(20),
                    TextInput::make('tax_number')->label('SARS income tax no.')->maxLength(20),
                    Toggle::make('is_active')->label('On payroll')->default(true),
                ]),
            ]),
            Section::make('Monthly pay')->schema([
                Grid::make(3)->schema([
                    TextInput::make('basic_salary')->label('Basic salary (monthly)')->numeric()->required()->minValue(0)->prefix('R'),
                    TextInput::make('taxable_allowances')->label('Taxable allowances')->numeric()->default(0)->minValue(0)->prefix('R'),
                    TextInput::make('retirement_contribution')->label('Pension / RA (employee)')->numeric()->default(0)->minValue(0)->prefix('R'),
                    TextInput::make('medical_aid_members')->label('Medical aid members (incl. employee)')->numeric()->default(0)->minValue(0)->maxValue(20),
                    TextInput::make('other_deductions')->label('Other deductions (after tax)')->numeric()->default(0)->minValue(0)->prefix('R'),
                    Toggle::make('uif_exempt')->label('UIF exempt'),
                ]),
            ]),
            Section::make('Bank details')->schema([
                Grid::make(3)->schema([
                    TextInput::make('bank_name')->maxLength(255),
                    TextInput::make('bank_account_number')->label('Account number')->maxLength(30),
                    TextInput::make('bank_branch_code')->label('Branch code')->maxLength(10),
                ]),
            ])->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('employee_number')->label('No.')->searchable(),
                TextColumn::make('name')->searchable()->sortable()->weight('bold')->description(fn (Employee $r) => $r->job_title),
                TextColumn::make('basic_salary')->label('Basic')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('taxable_allowances')->label('Allowances')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->toggleable(),
                TextColumn::make('start_date')->date('d M Y')->toggleable(),
                IconColumn::make('is_active')->label('On payroll')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('On payroll')->default(true)])
            ->recordActions([EditAction::make()->modalWidth('5xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEmployees::route('/')];
    }
}
