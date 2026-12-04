<?php

namespace App\Filament\Resources\Payroll\LeaveTypes;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\LeaveTypes\Pages\ManageLeaveTypes;
use App\Models\Hr\LeaveType;
use App\Services\Hr\LeaveService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Payroll setup → Leave types: the BCEA types (annual, sick, family responsibility…) and their rules. */
class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Leave types';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'payroll/leave-types';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
    }

    public static function canCreate(): bool
    {
        return Acc::can('hr');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('hr');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(3)->schema([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('code')->required()->maxLength(20)->disabled(fn (?LeaveType $record) => (bool) $record?->is_system)
                ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                ->rule(fn (?LeaveType $record) => Rule::unique('hr_leave_types', 'code')->ignore($record?->id)),
            ColorPicker::make('color'),
            Select::make('accrual')->label('Balance')->options(LeaveType::ACCRUALS)->required()->default('annual_grant')->live()->columnSpan(2),
            Toggle::make('is_paid')->label('Paid leave')->default(true)->inline(false)->helperText('Unpaid leave is deducted from pay'),
            TextInput::make('days_per_year')->label(fn (Get $get) => $get('accrual') === 'sick_cycle' ? 'Days per cycle (5-day week)' : 'Days a year (5-day week)')
                ->numeric()->minValue(0)->maxValue(366)->default(0)->visible(fn (Get $get) => $get('accrual') !== 'none')
                ->helperText('Scaled for other weeks (6-day week × 1.2).'),
            TextInput::make('cycle_months')->label('Cycle (months)')->numeric()->minValue(1)->maxValue(60)->default(12)->visible(fn (Get $get) => $get('accrual') !== 'none'),
            TextInput::make('max_carry_over')->label('Most days carried into the next cycle')->numeric()->minValue(0)
                ->helperText('Blank = no limit; 0 = none')->visible(fn (Get $get) => in_array($get('accrual'), ['monthly', 'annual_grant'], true)),
            TextInput::make('min_service_months')->label('Months of service before it applies')->numeric()->minValue(0)->default(0)
                ->visible(fn (Get $get) => $get('accrual') === 'annual_grant'),
            TextInput::make('note_required_after_days')->label('Certificate needed after (days)')->numeric()->minValue(1),
            Toggle::make('allow_half_days')->label('Half days allowed')->default(true)->inline(false),
            Toggle::make('allow_negative')->label('May go negative')->inline(false)->helperText('Take leave before it is earned'),
            Toggle::make('payout_on_termination')->label('Pay out on leaving')->inline(false),
            TextInput::make('sort')->numeric()->default(10),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            Textarea::make('description')->rows(2)->maxLength(1000)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (LeaveType $r) => $r->code),
                TextColumn::make('accrual')->label('Balance')->formatStateUsing(fn ($state, LeaveType $r) => match ($state) {
                    'monthly' => LeaveService::fmt($r->days_per_year).' days a year, earned monthly',
                    'sick_cycle' => LeaveService::fmt($r->days_per_year).' days per '.$r->cycle_months.'-month cycle',
                    'annual_grant' => LeaveService::fmt($r->days_per_year).' days a year'.($r->min_service_months ? ' after '.$r->min_service_months.' months' : ''),
                    default => 'No balance',
                }),
                IconColumn::make('is_paid')->label('Paid')->boolean(),
                IconColumn::make('payout_on_termination')->label('Paid out')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->modalWidth('4xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveTypes::route('/')];
    }
}
