<?php

namespace App\Filament\Resources\Sales\Targets;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Targets\Pages\ManageTargets;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Target;
use App\Models\Sales\Territory;
use App\Models\Sales\Visit;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use App\Services\Sales\TargetService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Targets: what each rep (or the whole team) should win each month. */
class TargetResource extends Resource
{
    protected static ?string $model = Target::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Targets';

    protected static ?string $modelLabel = 'target';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'sales/targets';

    public static function canViewAny(): bool
    {
        return Sales::can('view');
    }

    public static function canCreate(): bool
    {
        return Sales::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('manage');
    }

    public static function canDelete(Model $record): bool
    {
        return Sales::can('manage');
    }

    /** Reps see their own targets and the team's; managers see all. */
    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();

        return Sales::can('manage') ? $q : $q->where(fn ($w) => $w->where('user_id', Auth::id())->orWhereNull('user_id'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            DatePicker::make('month')->label('Month')->required()->native(false)->displayFormat('F Y')->default(fn () => now()->startOfMonth()->toDateString())
                ->helperText('Any day in the month; the target covers the whole month.'),
            Select::make('user_id')->label('Who')->options(fn () => Sales::repOptions())->searchable()->placeholder('Whole team')
                ->helperText('Leave blank for a team target. Without one, the team target is the reps\' targets added up.'),
            Select::make('territory_id')->label('Territory')->options(fn () => Territory::options())->placeholder('All territories'),
            TextInput::make('amount')->label('Value to win (excl. VAT)')->numeric()->prefix('R')->minValue(0)->required(),
            TextInput::make('deals')->label('Deals to win')->numeric()->minValue(0)->integer()->placeholder('Optional'),
            TextInput::make('visits')->label('Field visits')->numeric()->minValue(0)->integer()->placeholder('Optional'),
        ])]);
    }

    /** Value won so far against a target row. */
    public static function achieved(Target $t): array
    {
        $from = $t->month->copy()->startOfMonth();
        $to = $t->month->copy()->endOfMonth();
        $q = Opportunity::query()->where('status', 'won')->whereBetween('closed_at', [$from, $to])
            ->when($t->user_id, fn ($w) => $w->where('owner_id', $t->user_id))
            ->when($t->territory_id, fn ($w) => $w->where('territory_id', $t->territory_id));
        $won = (float) (clone $q)->sum('amount');

        return ['won' => round($won, 2), 'deals' => (clone $q)->count(),
            'visits' => Visit::query()->where('status', 'completed')->whereBetween('checked_out_at', [$from, $to])->when($t->user_id, fn ($w) => $w->where('user_id', $t->user_id))->count(),
            'pct' => $t->amount > 0 ? (int) round($won / $t->amount * 100) : null];
    }

    public static function table(Table $table): Table
    {
        $bar = function (Target $r) {
            $a = self::achieved($r);
            $pct = $a['pct'];
            $w = $pct === null ? 0 : min($pct, 100);
            $grad = $pct === null ? '#cbd5e1' : ($pct >= 100 ? 'linear-gradient(90deg,#12805C,#22C38E)' : ($pct >= 60 ? 'linear-gradient(90deg,#2563EB,#0EA5E9)' : 'linear-gradient(90deg,#F59E0B,#FBBF24)'));

            return new \Illuminate\Support\HtmlString('<div style="min-width:160px"><div style="display:flex;justify-content:space-between;font-size:12.5px;font-weight:700;font-variant-numeric:tabular-nums"><span>'
                .e(Crm::money($a['won'])).'</span><span>'.($pct === null ? '—' : $pct.'%').'</span></div>'
                .'<div style="height:6px;border-radius:99px;background:#eef1f6;margin-top:5px;overflow:hidden"><div style="height:100%;width:'.$w.'%;background:'.$grad.';border-radius:99px"></div></div></div>');
        };

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'territory']))
            ->defaultSort('month')
            ->columns([
                TextColumn::make('month')->date('F Y')->sortable()->weight('bold'),
                TextColumn::make('user.name')->label('Who')->placeholder('Whole team')->description(fn (Target $r) => $r->territory?->name),
                TextColumn::make('amount')->label('Target')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd()->sortable(),
                TextColumn::make('achieved')->label('Won so far')->state(fn (Target $r) => $bar($r))->html(),
                TextColumn::make('deals')->label('Deals')->state(fn (Target $r) => $r->deals === null ? null : self::achieved($r)['deals'].' / '.$r->deals)->placeholder('—')->alignEnd(),
                TextColumn::make('visits')->label('Visits')->state(fn (Target $r) => $r->visits === null ? null : self::achieved($r)['visits'].' / '.$r->visits)->placeholder('—')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('year')->label('Year')->default((string) now()->year)
                    ->options(fn () => collect(range(now()->year + 2, now()->year - 3))->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereBetween('month', [$data['value'].'-01-01', $data['value'].'-12-31']) : $query),
                SelectFilter::make('user_id')->label('Who')->options(fn () => Sales::repOptions())->visible(fn () => Sales::can('manage')),
                SelectFilter::make('territory_id')->label('Territory')->options(fn () => Territory::options()),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl')->using(fn (Target $record, array $data) => Acc::orHalt(fn () => app(TargetService::class)->set($data, Auth::user(), $record))),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTargets::route('/')];
    }
}
