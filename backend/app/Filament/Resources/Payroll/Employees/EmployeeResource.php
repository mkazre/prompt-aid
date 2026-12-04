<?php

namespace App\Filament\Resources\Payroll\Employees;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Payroll\Employees\Pages\EditEmployee;
use App\Filament\Resources\Payroll\Employees\Pages\ListEmployees;
use App\Filament\Resources\Payroll\Employees\RelationManagers;
use App\Models\Accounting\CostCentre;
use App\Models\Accounting\Employee;
use App\Models\Hr\Department;
use App\Models\Hr\Position;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Payroll & HR → Employees: the HR record and payroll set-up. ID, passport, tax and bank numbers are encrypted at rest. */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Employees';

    protected static ?string $modelLabel = 'employee';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'payroll/employees';

    protected static ?string $recordTitleAttribute = 'name';

    /** South African banks with their universal branch codes. */
    public const BANKS = [
        'ABSA' => '632005', 'African Bank' => '430000', 'Bidvest Bank' => '462005', 'Capitec' => '470010', 'Discovery Bank' => '679000',
        'FNB' => '250655', 'Investec' => '580105', 'Nedbank' => '198765', 'Standard Bank' => '051001', 'TymeBank' => '678910', 'Other' => '',
    ];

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

    /** Users who can be linked to an employee: staff-type logins not already linked to someone else. */
    public static function userSelect(): Select
    {
        return Select::make('user_id')->label('Staff login (self-service)')->searchable()
            ->getSearchResultsUsing(fn (string $search, ?Model $record) => User::query()->whereNotIn('role', \App\Services\Hr\EssAccess::NON_STAFF_ROLES)
                ->whereNotIn('id', Employee::query()->whereNotNull('user_id')->when($record?->id, fn ($query, $id) => $query->whereKeyNot($id))->pluck('user_id'))
                ->where(fn ($query) => $query->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%"))->orderBy('name')->limit(30)->get()
                ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' — '.$u->email.' ('.str_replace('_', ' ', $u->role).')'])->all())
            ->getOptionLabelUsing(fn ($value) => ($u = User::query()->find($value)) ? $u->name.' — '.$u->email : null)
            ->rule(fn (?Model $record) => function ($attribute, $value, $fail) use ($record) {
                if (! $value || ! ($u = User::query()->find($value))) {
                    return;
                }
                try {
                    \App\Services\Hr\EssAccess::assertLinkable($u, $record instanceof Employee ? $record : null);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $fail(collect($e->errors())->flatten()->first());
                }
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Existing user')->visibleOn('create')->compact()
                ->description('Is this person already on Prompt Aid (e.g. an admin)? Pick their user to fill in the name and contact details and link their login — they then also get My workspace in /staff. Leave blank for someone new; you can give them a login afterwards.')
                ->schema([Grid::make(2)->schema([
                    self::userSelect()->label('Link an existing user (optional)')->live()
                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                            $u = $state ? User::query()->find($state) : null;
                            if (! $u) {
                                return;
                            }
                            $parts = preg_split('/\s+/', trim($u->name));
                            $last = count($parts) > 1 ? array_pop($parts) : '';
                            foreach (['first_name' => implode(' ', $parts), 'last_name' => $last, 'email' => $u->email, 'phone' => $u->phone] as $k => $v) {
                                if (! $get($k) && $v) {
                                    $set($k, $v);
                                }
                            }
                        }),
                ])]),
            Tabs::make('employee')->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Personal')->icon('heroicon-o-identification')->schema([
                    Grid::make(4)->schema([
                        Select::make('title')->options(['Mr' => 'Mr', 'Ms' => 'Ms', 'Mrs' => 'Mrs', 'Dr' => 'Dr', 'Prof' => 'Prof', 'Mx' => 'Mx']),
                        TextInput::make('first_name')->label('First names')->required()->maxLength(255),
                        TextInput::make('last_name')->label('Surname')->required()->maxLength(255),
                        TextInput::make('preferred_name')->label('Known as')->maxLength(255),
                        TextInput::make('employee_number')->label('Employee no.')->maxLength(20)
                            ->default(fn () => 'E'.str_pad((string) ((int) Employee::query()->max('id') + 1), 3, '0', STR_PAD_LEFT))
                            ->rule(fn (?Model $record) => Rule::unique('acc_employees', 'employee_number')->ignore($record?->id)),
                        Select::make('id_type')->label('Identification')->options(['sa_id' => 'SA ID', 'passport' => 'Passport', 'asylum' => 'Asylum seeker permit'])
                            ->default('sa_id')->required()->live(),
                        TextInput::make('id_number')->label('ID number')->maxLength(20)->live(onBlur: true)
                            ->visible(fn (Get $get) => $get('id_type') !== 'passport')
                            ->rule(fn (Get $get) => fn ($attr, $value, $fail) => $get('id_type') === 'sa_id' && $value && ! Employee::validSaId($value) ? $fail('This is not a valid SA ID number.') : null)
                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                if ($get('id_type') === 'sa_id' && Employee::validSaId($state)) {
                                    if (! $get('date_of_birth')) {
                                        $set('date_of_birth', Employee::birthDateFromId($state));
                                    }
                                    if (! $get('gender')) {
                                        $set('gender', (int) substr($state, 6, 4) >= 5000 ? 'male' : 'female');
                                    }
                                }
                            }),
                        TextInput::make('passport_number')->maxLength(30)->visible(fn (Get $get) => $get('id_type') !== 'sa_id'),
                        TextInput::make('passport_country')->label('Passport country (ISO, e.g. ZWE)')->maxLength(3)->visible(fn (Get $get) => $get('id_type') === 'passport'),
                        DatePicker::make('date_of_birth')->native(false)->helperText('Age 65+ / 75+ adds the SARS rebates; 18–29 may qualify for ETI'),
                        Select::make('gender')->options(Employee::GENDERS),
                        Select::make('race')->label('Race (Employment Equity)')->options(Employee::RACES),
                        Select::make('citizenship')->options(['sa_citizen' => 'SA citizen', 'permanent_resident' => 'Permanent resident', 'foreign_national' => 'Foreign national'])
                            ->default('sa_citizen')->live(),
                        TextInput::make('nationality')->maxLength(60),
                        DatePicker::make('work_permit_expiry')->native(false)->visible(fn (Get $get) => $get('citizenship') === 'foreign_national'),
                        Select::make('marital_status')->options(['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'partner' => 'Life partner']),
                        TextInput::make('home_language')->maxLength(40),
                        Toggle::make('has_disability')->label('Person with a disability')->inline(false)->live(),
                        TextInput::make('disability_note')->label('Disability (optional detail)')->maxLength(255)->visible(fn (Get $get) => $get('has_disability')),
                    ]),
                ]),
                Tab::make('Contact')->icon('heroicon-o-phone')->schema([
                    Grid::make(3)->schema([
                        TextInput::make('email')->label('Work email')->email()->maxLength(255),
                        TextInput::make('personal_email')->email()->maxLength(255),
                        TextInput::make('phone')->label('Mobile')->tel()->maxLength(40),
                        TextInput::make('alt_phone')->label('Other phone')->tel()->maxLength(40),
                        self::userSelect()->hiddenOn('create')->helperText('Their /staff sign-in. Use "Give self-service access" at the top to create one.'),
                    ]),
                    Grid::make(2)->schema([
                        Textarea::make('residential_address')->rows(3)->maxLength(500),
                        Textarea::make('postal_address')->rows(3)->maxLength(500),
                        TextInput::make('residential_postal_code')->label('Postal code')->maxLength(10),
                    ]),
                    Section::make('Emergency contact')->schema([Grid::make(3)->schema([
                        TextInput::make('emergency_name')->label('Name')->maxLength(255),
                        TextInput::make('emergency_relationship')->label('Relationship')->maxLength(60),
                        TextInput::make('emergency_phone')->label('Phone')->tel()->maxLength(40),
                    ])]),
                ]),
                Tab::make('Employment')->icon('heroicon-o-briefcase')->schema([
                    Grid::make(3)->schema([
                        Select::make('department_id')->label('Department')->options(fn () => Department::options())->searchable(),
                        Select::make('position_id')->label('Position')->options(fn () => Position::options())->searchable()->live()
                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                $p = $state ? Position::query()->find($state) : null;
                                if ($p && ! $get('job_title')) {
                                    $set('job_title', $p->title);
                                }
                                if ($p?->department_id && ! $get('department_id')) {
                                    $set('department_id', $p->department_id);
                                }
                            }),
                        TextInput::make('job_title')->maxLength(255),
                        Select::make('manager_id')->label('Reports to')->searchable()
                            ->options(fn (?Employee $record) => Employee::query()->where('is_active', true)->when($record, fn ($query) => $query->whereKeyNot($record->id))->orderBy('name')->pluck('name', 'id')),
                        Select::make('employment_type')->options(Employee::EMPLOYMENT_TYPES)->default('permanent')->required()->live(),
                        TextInput::make('work_location')->maxLength(255),
                        DatePicker::make('start_date')->label('Start date')->required()->native(false)->default(now()->toDateString()),
                        DatePicker::make('group_join_date')->label('Continuous service from (if earlier)')->native(false),
                        DatePicker::make('probation_end')->native(false),
                        DatePicker::make('contract_end')->native(false)->visible(fn (Get $get) => in_array($get('employment_type'), ['fixed_term', 'temporary', 'contractor'], true)),
                        TextInput::make('notice_period_days')->label('Notice period (days)')->numeric()->minValue(0),
                        Select::make('cost_centre_id')->label('Cost centre (if not the department\'s)')->options(fn () => CostCentre::options()),
                    ]),
                    Section::make('Professional registration')->schema([Grid::make(3)->schema([
                        Select::make('professional_body')->options(['HPCSA' => 'HPCSA', 'SANC' => 'SANC (nursing)', 'SAPC' => 'SAPC (pharmacy)', 'SADTC' => 'SADTC',
                            'SACSSP' => 'SACSSP (social work)', 'PrDP' => 'PrDP (driver)', 'Other' => 'Other']),
                        TextInput::make('professional_number')->label('Registration no.')->maxLength(40),
                        DatePicker::make('professional_expiry')->label('Valid until')->native(false),
                    ])])->collapsed(),
                ]),
                Tab::make('Pay')->icon('heroicon-o-banknotes')->schema([
                    Grid::make(4)->schema([
                        Select::make('pay_frequency')->label('Paid')->options(Employee::FREQUENCIES)->default('monthly')->required()->live(),
                        Select::make('pay_basis')->label('Pay basis')->options(Employee::PAY_BASES)->default('salary')->required()->live(),
                        TextInput::make('basic_salary')->label(fn (Get $get) => 'Basic salary per '.['monthly' => 'month', 'fortnightly' => 'fortnight', 'weekly' => 'week'][$get('pay_frequency') ?? 'monthly'])
                            ->numeric()->minValue(0)->prefix('R')->default(0)->required(fn (Get $get) => ($get('pay_basis') ?? 'salary') === 'salary')
                            ->visible(fn (Get $get) => ($get('pay_basis') ?? 'salary') === 'salary'),
                        TextInput::make('hourly_rate')->numeric()->minValue(0)->prefix('R')->required(fn (Get $get) => $get('pay_basis') === 'hourly')
                            ->visible(fn (Get $get) => $get('pay_basis') === 'hourly'),
                        TextInput::make('daily_rate')->numeric()->minValue(0)->prefix('R')->required(fn (Get $get) => $get('pay_basis') === 'daily')
                            ->visible(fn (Get $get) => $get('pay_basis') === 'daily'),
                        TextInput::make('hours_per_day')->label('Normal hours a day')->numeric()->default(8)->minValue(1)->maxValue(24)->required(),
                        TextInput::make('days_per_week')->label('Days a week')->numeric()->default(5)->minValue(1)->maxValue(7)->required(),
                        TextInput::make('medical_aid_members')->label('Medical aid members (incl. employee)')->numeric()->default(0)->minValue(0)->maxValue(20)
                            ->helperText('For the medical tax credits'),
                    ]),
                    Grid::make(2)->schema([
                        Select::make('salary_change_reason')->label('Reason for a pay change')->options(\App\Models\Hr\SalaryChange::REASONS)->dehydrated()
                            ->helperText('Recorded in the salary history when the rate changes'),
                        DatePicker::make('salary_change_date')->label('Change effective from')->native(false)->default(now()->toDateString())->dehydrated(),
                    ])->visibleOn('edit'),
                    \Filament\Forms\Components\Placeholder::make('payitems_hint')->hiddenLabel()
                        ->content('Allowances, overtime rates, pension, medical aid, union fees, garnishees and other recurring lines are added under "Pay items" below, after saving.'),
                ]),
                Tab::make('Tax & statutory')->icon('heroicon-o-building-library')->schema([
                    Grid::make(3)->schema([
                        TextInput::make('tax_number')->label('SARS income tax number')->maxLength(10)
                            ->rule(fn () => fn ($attr, $value, $fail) => $value && ! preg_match('/^[01239]\d{9}$/', $value) ? $fail('A SARS tax number is 10 digits and starts with 0, 1, 2, 3 or 9.') : null),
                        Select::make('tax_status')->label('PAYE method')->options(['normal' => 'Normal (tax tables)', 'directive' => 'Fixed % per SARS directive'])->default('normal')->live(),
                        TextInput::make('tax_directive_percent')->label('Directive rate')->numeric()->suffix('%')->minValue(0)->maxValue(100)
                            ->visible(fn (Get $get) => $get('tax_status') === 'directive'),
                        TextInput::make('tax_directive_number')->label('Directive number')->maxLength(40)->visible(fn (Get $get) => $get('tax_status') === 'directive'),
                        Toggle::make('uif_exempt')->label('UIF exempt')->inline(false)->live()
                            ->helperText('E.g. works fewer than 24 hours a month, or is a learner / foreign contract worker'),
                        TextInput::make('uif_exempt_reason')->label('Reason')->maxLength(60)->visible(fn (Get $get) => $get('uif_exempt')),
                        Toggle::make('sdl_exempt')->label('No SDL on this employee')->inline(false),
                        Toggle::make('eti_excluded')->label('Exclude from ETI')->inline(false)->helperText('Connected persons, domestic workers or anyone else who may not be claimed'),
                    ]),
                ]),
                Tab::make('Banking')->icon('heroicon-o-credit-card')->schema([
                    Grid::make(3)->schema([
                        Select::make('payment_method')->options(['eft' => 'EFT', 'cash' => 'Cash', 'cheque' => 'Cheque'])->default('eft')->required(),
                        Select::make('bank_name')->label('Bank')->options(array_combine(array_keys(self::BANKS), array_keys(self::BANKS)))->searchable()->live()
                            ->afterStateUpdated(fn ($state, Set $set, Get $get) => ! $get('bank_branch_code') && ($code = self::BANKS[$state] ?? '') ? $set('bank_branch_code', $code) : null),
                        TextInput::make('bank_branch_code')->label('Branch code')->maxLength(10),
                        TextInput::make('bank_account_number')->label('Account number')->maxLength(30),
                        Select::make('bank_account_type')->label('Account type')->options(['cheque' => 'Cheque / current', 'savings' => 'Savings', 'transmission' => 'Transmission']),
                        TextInput::make('bank_account_holder')->label('Account holder')->maxLength(255),
                        Select::make('bank_relationship')->label('Account belongs to')->options(['own' => 'The employee', 'joint' => 'Joint', 'third_party' => 'Someone else'])->default('own'),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('employee_number')->label('No.')->searchable()->sortable(),
                TextColumn::make('name')->searchable(['name', 'first_name', 'last_name'])->sortable()->weight('bold')
                    ->description(fn (Employee $r) => trim(($r->job_title ?: $r->position?->title).($r->department ? ' · '.$r->department->name : ''), ' ·')),
                TextColumn::make('pay_frequency')->label('Paid')->formatStateUsing(fn ($state) => Employee::FREQUENCIES[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('rate')->label('Rate')->state(fn (Employee $r) => $r->rateAmount())
                    ->formatStateUsing(fn ($state, Employee $r) => Acc::money($state).match ($r->pay_basis) { 'hourly' => ' /h', 'daily' => ' /day', default => '' })->alignEnd(),
                TextColumn::make('employment_type')->label('Type')->formatStateUsing(fn ($state) => Employee::EMPLOYMENT_TYPES[$state] ?? $state)->toggleable(),
                TextColumn::make('start_date')->date('d M Y')->sortable()->toggleable(),
                TextColumn::make('status')->state(fn (Employee $r) => $r->is_active ? ($r->end_date ? 'Leaving '.$r->end_date->format('j M') : 'Active') : 'Left')
                    ->badge()->color(fn ($state) => $state === 'Active' ? 'success' : ($state === 'Left' ? 'gray' : 'warning')),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('On payroll')->default(true),
                SelectFilter::make('department_id')->label('Department')->options(fn () => Department::options()),
                SelectFilter::make('pay_frequency')->label('Paid')->options(Employee::FREQUENCIES),
            ])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PayItemsRelationManager::class,
            RelationManagers\LoansRelationManager::class,
            RelationManagers\DependantsRelationManager::class,
            RelationManagers\DocumentsRelationManager::class,
            RelationManagers\LeaveRelationManager::class,
            RelationManagers\SalaryHistoryRelationManager::class,
            RelationManagers\TrainingRelationManager::class,
            RelationManagers\DisciplineRelationManager::class,
            RelationManagers\PayslipsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
