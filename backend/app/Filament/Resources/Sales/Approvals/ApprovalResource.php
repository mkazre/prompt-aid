<?php

namespace App\Filament\Resources\Sales\Approvals;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Approvals\Pages\ManageApprovals;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Approval;
use App\Services\Crm\Crm;
use App\Services\Sales\OpportunityService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Discount approvals: requests from reps for a discount above their limit. */
class ApprovalResource extends Resource
{
    protected static ?string $model = Approval::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Discount approvals';

    protected static ?string $modelLabel = 'discount approval';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'sales/approvals';

    public const COLORS = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'withdrawn' => 'gray'];

    public static function canViewAny(): bool
    {
        return Sales::can('manage');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Requests the signed-in user can decide now. */
    public static function forMe(Builder $q): Builder
    {
        $q->where('status', 'pending');
        if (Sales::can('setup')) {
            return $q;
        }

        return $q->where('level', 'manager')->where(fn ($w) => $w->whereNull('requested_by')->orWhere('requested_by', '!=', Auth::id()));
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Sales::can('manage')) {
            return null;
        }
        $n = self::forMe(Approval::query())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        $decide = fn (bool $approve) => Action::make($approve ? 'approve' : 'reject')->label($approve ? 'Approve' : 'Reject')
            ->icon($approve ? 'heroicon-o-check' : 'heroicon-o-x-mark')->color($approve ? 'success' : 'danger')
            ->visible(fn (Approval $record) => OpportunityService::mayDecide($record, Auth::user()))
            ->modalHeading(fn (Approval $record) => ($approve ? 'Approve ' : 'Reject ').OpportunityResource::pct($record->discount).' on '.$record->opportunity?->label())
            ->modalDescription(fn (Approval $record) => ($record->requester?->name ?? 'The rep').': “'.$record->reason.'”')
            ->schema([Textarea::make('note')->label($approve ? 'Note (optional)' : 'Why? (the rep sees this)')->required(! $approve)->rows(2)->maxLength(500)])
            ->action(fn (Approval $record, array $data) => Acc::orHalt(fn () => app(OpportunityService::class)->decide($record, $approve, $data['note'] ?? null, Auth::user()),
                $approve ? 'Discount approved' : 'Discount rejected'));

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['opportunity.customer', 'opportunity.owner', 'requester', 'decider']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Asked')->dateTime('j M Y H:i')->sortable()->description(fn (Approval $r) => $r->created_at->diffForHumans()),
                TextColumn::make('opportunity.name')->label('Opportunity')->wrap()
                    ->description(fn (Approval $r) => trim(($r->opportunity?->number ?? '').' · '.($r->opportunity?->customer?->name ?? ''), ' ·'))
                    ->url(fn (Approval $r) => $r->opportunity_id ? OpportunityResource::getUrl('edit', ['record' => $r->opportunity_id]) : null),
                TextColumn::make('requester.name')->label('Rep'),
                TextColumn::make('discount')->label('Discount')->formatStateUsing(fn ($state) => OpportunityResource::pct((float) $state))->alignEnd()->weight('bold')
                    ->description(fn (Approval $r) => 'on '.Crm::money($r->amount)),
                TextColumn::make('reason')->wrap()->limit(160),
                TextColumn::make('level')->label('Decided by')->badge()->formatStateUsing(fn ($state) => Approval::LEVELS[$state] ?? $state)->color('gray'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Approval::STATUSES[$state] ?? $state)->color(fn ($state) => self::COLORS[$state] ?? 'gray')
                    ->description(fn (Approval $r) => $r->status === 'pending' ? null : (trim(($r->decider?->name ?? '').($r->decision_note ? ': '.$r->decision_note : '')) ?: null)),
            ])
            ->filters([
                SelectFilter::make('status')->options(Approval::STATUSES),
                SelectFilter::make('level')->label('Decided by')->options(Approval::LEVELS),
            ])
            ->recordActions([$decide(true), $decide(false)]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageApprovals::route('/')];
    }
}
