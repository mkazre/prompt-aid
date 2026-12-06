<?php

namespace App\Filament\Pages\Sales;

use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Stage;
use App\Services\Sales\OpportunityService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Sales → Pipeline: open deals in columns by stage; drag a card to move it. */
class PipelineBoardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Pipeline';

    protected static ?string $title = 'Pipeline';

    protected static ?string $slug = 'sales/pipeline';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.sales.pipeline';

    #[Url]
    public string $owner = '';

    #[Url]
    public string $close = '';

    public const CLOSE = ['month' => 'Closing this month', 'quarter' => 'Closing this quarter', 'overdue' => 'Past the close date'];

    public static function canAccess(): bool
    {
        return Sales::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('List')->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => OpportunityResource::getUrl('index')),
            Action::make('new')->label('New opportunity')->icon('heroicon-o-plus')->url(fn () => OpportunityResource::getUrl('create')),
        ];
    }

    /** Called from the board when a card is dropped on a column. */
    public function move(int $id, int $stageId): void
    {
        $o = Sales::visible(Opportunity::query())->find($id);
        if (! $o || ! Sales::mayEdit($o)) {
            Notification::make()->title('Only the owner or a sales manager can move this deal.')->warning()->send();

            return;
        }
        try {
            app(OpportunityService::class)->move($o, $stageId, Auth::user());
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    protected function getViewData(): array
    {
        $manager = Sales::can('manage');
        $deals = Sales::visible(Opportunity::query())->open()->with(['customer', 'owner'])
            ->when($manager && $this->owner === 'me', fn ($q) => $q->where('owner_id', Auth::id()))
            ->when($manager && ctype_digit($this->owner), fn ($q) => $q->where('owner_id', (int) $this->owner))
            ->when($this->close === 'month', fn ($q) => $q->whereBetween('close_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]))
            ->when($this->close === 'quarter', fn ($q) => $q->whereBetween('close_date', [now()->firstOfQuarter()->toDateString(), now()->lastOfQuarter()->toDateString()]))
            ->when($this->close === 'overdue', fn ($q) => $q->whereDate('close_date', '<', now()->toDateString()))
            ->orderBy('close_date')->orderBy('id')->get();
        $by = $deals->groupBy('stage_id');

        return [
            'columns' => Stage::ordered()->reject(fn (Stage $s) => $s->isClosed() || ! $s->is_active)->values()
                ->map(fn (Stage $s) => ['stage' => $s, 'deals' => $by->get($s->id, collect())])->all(),
            'total' => $deals->sum('amount'),
            'weighted' => $deals->sum(fn (Opportunity $o) => $o->weighted()),
            'count' => $deals->count(),
            'manager' => $manager,
            'reps' => $manager ? Sales::repOptions() : [],
            'me' => Auth::id(),
        ];
    }
}
