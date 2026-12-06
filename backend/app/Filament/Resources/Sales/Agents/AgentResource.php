<?php

namespace App\Filament\Resources\Sales\Agents;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Agents\Pages\ManageAgents;
use App\Models\Sales\Agent;
use App\Models\Sales\CommissionPlan;
use App\Services\Crm\Crm;
use App\Services\Sales\AgentService;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Agents: external agents who refer businesses through the website and earn commission. */
class AgentResource extends Resource
{
    protected static ?string $model = Agent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Agents';

    protected static ?string $modelLabel = 'agent';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'sales/agents';

    public static function canViewAny(): bool
    {
        return Sales::can('manage') && AgentService::ready();
    }

    public static function canCreate(): bool
    {
        return Sales::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->label('Full name')->required()->maxLength(120),
            TextInput::make('company')->label('Company (if any)')->maxLength(160),
            TextInput::make('email')->email()->required()->maxLength(190)->helperText('Their website login and where invites go.'),
            TextInput::make('phone')->tel()->maxLength(30),
            TextInput::make('id_or_reg_number')->label('ID or company registration no.')->maxLength(40),
            Select::make('plan_id')->label('Commission plan')->options(fn () => CommissionPlan::options('agents'))->placeholder('No plan yet (earns nothing)'),
            Toggle::make('vat_registered')->label('VAT registered')->live()->inline(false)->helperText('Their bills then include VAT.'),
            TextInput::make('vat_number')->label('VAT number')->maxLength(30)->visible(fn (Get $get) => (bool) $get('vat_registered')),
            Select::make('manager_id')->label('Their contact at Prompt Aid')->options(fn () => Sales::repOptions())->searchable()
                ->helperText('Gets the agent\'s referrals as new leads.'),
            DatePicker::make('starts_on')->label('Earns on invoices from')->native(false)->default(fn () => now()->toDateString())->required(),
            Select::make('status')->options(Agent::STATUSES)->default('active')->required()->helperText('Inactive agents lose portal access; commission already earned is still paid.'),
            Textarea::make('notes')->rows(2)->maxLength(3000)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['plan', 'manager'])->withCount(['leads', 'opportunities as won_count' => fn ($o) => $o->where('status', 'won')])
            ->withSum(['commissions as unpaid' => fn ($c) => $c->where('status', 'pending')], 'amount')
            ->withSum(['commissions as earned' => fn ($c) => $c->where('status', '!=', 'void')], 'amount'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(['name', 'company', 'email'])->description(fn (Agent $r) => $r->company),
                TextColumn::make('email')->description(fn (Agent $r) => $r->phone)->toggleable(),
                TextColumn::make('plan.name')->label('Plan')->placeholder('No plan'),
                TextColumn::make('leads_count')->label('Referrals')->alignEnd()->description(fn (Agent $r) => $r->won_count.' won'),
                TextColumn::make('earned')->label('Earned')->formatStateUsing(fn ($state) => Crm::money((float) $state))->alignEnd()
                    ->description(fn (Agent $r) => (float) $r->unpaid ? Crm::money((float) $r->unpaid).' unpaid' : null),
                TextColumn::make('portal')->label('Portal')->badge()->state(fn (Agent $r) => $r->portalState())
                    ->color(fn ($state) => match ($state) { 'Has a login' => 'success', 'Invited' => 'info', 'Invite expired' => 'warning', default => 'gray' }),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Agent::STATUSES[$state] ?? $state)->color(fn ($state) => $state === 'active' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Agent::STATUSES)->default('active'),
                SelectFilter::make('plan_id')->label('Plan')->options(fn () => CommissionPlan::query()->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('invite')->label(fn (Agent $record) => $record->user_id ? 'Resend access' : 'Invite to portal')->icon('heroicon-o-paper-airplane')->color('gray')
                    ->visible(fn (Agent $record) => $record->status === 'active')
                    ->schema([Textarea::make('message')->label('Personal note (optional)')->rows(3)->maxLength(1000)])
                    ->action(function (Agent $record, array $data) {
                        $r = Acc::orHalt(fn () => app(AgentService::class)->invite($record, Auth::user(), $data['message'] ?? null));
                        Notification::make()->success()->persistent()
                            ->title($r['linked'] ? 'Agent portal added to their existing login' : 'Invite created')
                            ->body(($r['emailed'] ? 'Emailed to '.$record->email.'. ' : 'Email is not set up, so send them this link yourself: ').$r['url'])->send();
                    }),
                EditAction::make()->modalWidth('3xl')->using(fn (Agent $record, array $data) => Acc::orHalt(fn () => app(AgentService::class)->save($record, $data, Auth::user()))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAgents::route('/')];
    }
}
