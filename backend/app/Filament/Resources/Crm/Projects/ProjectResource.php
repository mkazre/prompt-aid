<?php

namespace App\Filament\Resources\Crm\Projects;

use App\Filament\Resources\Crm\Projects\Pages\CreateProject;
use App\Filament\Resources\Crm\Projects\Pages\EditProject;
use App\Filament\Resources\Crm\Projects\Pages\ListProjects;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Project;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\ProjectService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → CRM → Projects. */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Projects';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'crm/projects';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return Crm::can('view');
    }

    public static function canCreate(): bool
    {
        return Crm::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Crm::can('view');
    }

    public static function canDelete(Model $record): bool
    {
        return Crm::can('manage') && ! $record->timeEntries()->exists() && ! $record->tasks()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([Placeholder::make('overview')->hiddenLabel()->content(fn (?Project $record) => $record?->exists ? self::overview($record) : null)])
                ->visible(fn (?Project $record) => (bool) $record?->exists)->columnSpanFull(),
            Section::make('Project')->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->required()
                    ->default(fn () => request()->integer('customer') ?: null),
                Select::make('owner_id')->label('Project lead')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable()->required(),
                Select::make('members')->label('Team')->multiple()->options(fn () => Crm::teamOptions())->searchable()->columnSpan(2)
                    ->helperText('Team members can add tasks and log time. The project lead is always on the team.'),
                DatePicker::make('start_date')->label('Start')->native(false)->default(now()->toDateString()),
                DatePicker::make('due_date')->label('Deadline')->native(false)->afterOrEqual('start_date'),
                TextInput::make('budget_hours')->label('Budget (hours)')->numeric()->minValue(0),
                Textarea::make('description')->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make('Billing')->columns(3)->schema([
                Select::make('billing_type')->label('How it is billed')->options(Project::BILLING)->default('hourly')->required()->live(),
                TextInput::make('hourly_rate')->label('Hourly rate (excl. VAT)')->numeric()->prefix('R')->minValue(0)
                    ->placeholder(fn () => number_format((float) AccountingSetting::current()->default_hourly_rate, 2, '.', ''))
                    ->helperText('Blank uses the default rate from CRM settings.')->visible(fn (Get $get) => $get('billing_type') === 'hourly'),
                TextInput::make('fixed_price')->label('Fixed price (excl. VAT)')->numeric()->prefix('R')->minValue(0)->visible(fn (Get $get) => $get('billing_type') === 'fixed'),
                Select::make('account_id')->label('Income account')->options(fn () => Account::options(['income']))->searchable()
                    ->required(fn (Get $get) => $get('billing_type') !== 'none')->visible(fn (Get $get) => $get('billing_type') !== 'none'),
            ]),
        ]);
    }

    public static function overview(Project $p): HtmlString
    {
        $s = app(ProjectService::class)->summary($p);
        $tile = fn ($label, $value, $sub = null, $color = null) => '<div style="border:1px solid rgba(127,127,127,.18);border-radius:12px;padding:10px 14px">'
            .'<div style="font-size:12px;color:#6b7280;font-weight:600">'.e($label).'</div><div style="font-size:20px;font-weight:800;'.($color ? 'color:'.$color : '').'">'.e($value).'</div>'
            .($sub ? '<div style="font-size:12px;color:#6b7280">'.e($sub).'</div>' : '').'</div>';
        $bar = '<div style="height:6px;border-radius:3px;background:rgba(127,127,127,.15);margin-top:6px"><div style="height:6px;border-radius:3px;background:#257de0;width:'.$s['progress'].'%"></div></div>';
        $tiles = [
            '<div style="border:1px solid rgba(127,127,127,.18);border-radius:12px;padding:10px 14px"><div style="font-size:12px;color:#6b7280;font-weight:600">Progress</div>'
                .'<div style="font-size:20px;font-weight:800">'.$s['progress'].'%</div><div style="font-size:12px;color:#6b7280">'.$s['tasks_done'].' of '.$s['tasks'].' tasks done</div>'.$bar.'</div>',
            $tile('Time logged', TimeEntry::format($s['minutes']).' h', $p->budget_hours ? $s['budget_used'].'% of '.rtrim(rtrim(number_format($p->budget_hours, 2), '0'), '.').' h budget' : null,
                $s['budget_used'] !== null && $s['budget_used'] > 100 ? '#dc2626' : null),
            $p->billing_type === 'hourly'
                ? $tile('Not yet invoiced', Crm::money($s['unbilled_amount']), TimeEntry::format($s['unbilled_minutes']).' h at '.Crm::money($p->rate()).'/h')
                : $tile($p->billing_type === 'fixed' ? 'Fixed price' : 'Billing', $p->billing_type === 'fixed' ? Crm::money($p->fixed_price) : 'Not billed', $s['milestones'] ? $s['milestones_done'].' of '.$s['milestones'].' milestones reached' : null),
            $tile('Invoiced (excl. VAT)', Crm::money($s['invoiced'])),
            $tile('Deadline', $p->due_date?->format('j M Y') ?? '—', $p->isOverdue() ? 'Overdue' : ($p->due_date && $p->isOpen() ? $p->due_date->diffForHumans() : null), $p->isOverdue() ? '#dc2626' : null),
        ];

        return new HtmlString('<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">'.implode('', $tiles).'</div>');
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'owner'])->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])
            ->withSum(['timeEntries as minutes' => fn ($q) => $q->whereNull('started_at')], 'minutes'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("CASE WHEN status IN ('completed','cancelled') THEN 1 ELSE 0 END")->orderByRaw('due_date IS NULL')->orderBy('due_date'))
            ->columns([
                TextColumn::make('name')->label('Project')->weight('bold')->searchable()->description(fn (Project $r) => $r->number.' · '.$r->customer?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Project::STATUSES[$state] ?? $state)->color(fn ($state) => Project::COLORS[$state] ?? 'gray'),
                TextColumn::make('progress')->label('Progress')->state(fn (Project $r) => $r->tasks_count ? (int) round($r->done_count / $r->tasks_count * 100).'%' : '—')
                    ->description(fn (Project $r) => $r->tasks_count ? $r->done_count.' / '.$r->tasks_count.' tasks' : null),
                TextColumn::make('minutes')->label('Time')->formatStateUsing(fn ($state) => TimeEntry::format((int) $state))->placeholder('0:00')->alignEnd(),
                TextColumn::make('due_date')->label('Deadline')->date('j M Y')->sortable()->placeholder('—')->color(fn (Project $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('billing_type')->label('Billing')->formatStateUsing(fn ($state, Project $r) => match ($state) { 'fixed' => Crm::money($r->fixed_price), 'hourly' => Crm::money($r->rate()).'/h', default => 'Not billed' })->toggleable(),
                TextColumn::make('owner.name')->label('Lead')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('state')->label('Show')->options(['open' => 'Open', 'completed' => 'Completed', 'cancelled' => 'Cancelled'])->default('open')
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) { 'open' => $query->open(), 'completed' => $query->where('status', 'completed'), 'cancelled' => $query->where('status', 'cancelled'), default => $query }),
                Filter::make('mine')->label('My projects')->query(fn (Builder $query) => $query->where(fn ($q) => $q->where('owner_id', Auth::id())->orWhereHas('members', fn ($m) => $m->whereKey(Auth::id())))),
                Filter::make('overdue')->label('Past deadline')->query(fn (Builder $query) => $query->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())),
                Filter::make('unbilled')->label('Time to invoice')->query(fn (Builder $query) => $query->where('billing_type', 'hourly')
                    ->whereHas('timeEntries', fn ($q) => $q->where('is_billable', true)->whereNull('invoice_id')->whereNull('started_at')->where('minutes', '>', 0))),
                SelectFilter::make('owner_id')->label('Lead')->options(fn () => Crm::staffOptions()),
            ])
            ->recordActions([EditAction::make()->label('Open')->icon('heroicon-o-arrow-right')]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\TasksRelationManager::class, RelationManagers\MilestonesRelationManager::class, RelationManagers\TimeRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListProjects::route('/'), 'create' => CreateProject::route('/create'), 'edit' => EditProject::route('/{record}')];
    }
}
