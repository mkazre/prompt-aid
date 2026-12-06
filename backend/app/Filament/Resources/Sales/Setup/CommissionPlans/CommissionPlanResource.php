<?php

namespace App\Filament\Resources\Sales\Setup\CommissionPlans;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Setup\CommissionPlans\Pages\ManageCommissionPlans;
use App\Models\Sales\CommissionPlan;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales setup → Commission plans: rates per deal type, the above-target rate, and who is on each plan. */
class CommissionPlanResource extends Resource
{
    protected static ?string $model = CommissionPlan::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|UnitEnum|null $navigationGroup = Sales::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Commission plans';

    protected static ?string $modelLabel = 'commission plan';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'sales/setup/commission-plans';

    public static function canViewAny(): bool
    {
        return Sales::can('setup') && CommissionService::ready();
    }

    public static function canCreate(): bool
    {
        return Sales::can('setup');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('setup');
    }

    public static function canDelete(Model $record): bool
    {
        return Sales::can('setup') && ! \App\Models\Sales\Commission::query()->where('plan_id', $record->getKey())->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $pct = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(100)->step(0.25)->suffix('%');

        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->placeholder('e.g. Field reps 2027'),
                Select::make('applies_to')->label('For')->options(CommissionPlan::APPLIES)->default('staff')->required()->live(),
                Textarea::make('description')->rows(2)->maxLength(2000)->columnSpanFull(),
            ]),
            Section::make('Rates')->description('A % of what the customer has paid on the deal\'s invoice, excluding VAT. A part-paid invoice earns part.')
                ->columns(3)->schema([
                    $pct('rate_new', 'New business')->required()->default(5),
                    $pct('rate_upsell', 'Upsell / more sites')->required()->default(5),
                    $pct('rate_renewal', 'Renewal')->required()->default(2),
                    $pct('accelerator_rate', 'Above-target rate')->placeholder('None')
                        ->helperText('For new business and upsells once the month passes the threshold. Renewals keep their rate. Staff only.'),
                    TextInput::make('accelerator_from')->label('Starts at')->numeric()->integer()->minValue(1)->maxValue(1000)->default(100)->suffix('% of target')
                        ->helperText('Measured on what was collected that month against the rep\'s monthly target.'),
                    Toggle::make('is_active')->label('Active')->default(true)->inline(false),
                ]),
            Section::make('Reps on this plan')->visible(fn (Get $get) => $get('applies_to') !== 'agents')->columns(2)->schema([
                Select::make('members')->label('Reps')->multiple()->searchable()->options(fn () => Sales::repOptions())
                    ->afterStateHydrated(fn (Select $component, ?CommissionPlan $record) => $component->state($record ? $record->members()->pluck('users.id')->map(fn ($id) => (string) $id)->all() : []))
                    ->helperText('A rep is on one plan at a time: adding them here takes them off their old plan.'),
                DatePicker::make('members_start')->label('New reps earn on invoices from')->native(false)->default(fn () => now()->toDateString())
                    ->helperText('Invoices dated before this earn nothing under the plan. Reps already on the plan keep their date.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('members')->withCount('agents'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (CommissionPlan $r) => $r->summary()),
                TextColumn::make('applies_to')->label('For')->badge()->color('gray')->formatStateUsing(fn ($state) => CommissionPlan::APPLIES[$state] ?? $state),
                TextColumn::make('members.name')->label('Reps')->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('—'),
                TextColumn::make('agents_count')->label('Agents')->alignEnd(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl')->using(fn (CommissionPlan $record, array $data) => Acc::orHalt(fn () => app(CommissionService::class)->savePlan($record, $data, Auth::user()))),
                DeleteAction::make()->visible(fn (CommissionPlan $record) => self::canDelete($record))->modalDescription('Only plans that never earned anything can be deleted. Switch it off instead to stop new earnings.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCommissionPlans::route('/')];
    }
}
