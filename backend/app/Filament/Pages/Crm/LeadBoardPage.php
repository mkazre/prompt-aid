<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadStatus;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → CRM → Lead board: open leads in columns by stage; drag a card to move it. */
class LeadBoardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Lead board';

    protected static ?string $title = 'Lead board';

    protected static ?string $slug = 'crm/board';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.crm.board';

    #[Url]
    public string $owner = '';

    #[Url]
    public string $segment = '';

    public static function canAccess(): bool
    {
        return Crm::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('List')->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => LeadResource::getUrl('index')),
            Action::make('new')->label('New lead')->icon('heroicon-o-plus')->modalWidth('3xl')->visible(fn () => Crm::can('manage'))
                ->schema(fn () => LeadResource::leadForm())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(LeadService::class)->create($data, Auth::user()), 'Lead added')),
        ];
    }

    /** Called from the board when a card is dropped. */
    public function move(int $leadId, int $statusId, ?int $beforeId = null): void
    {
        if (! Crm::can('manage')) {
            Notification::make()->title('You can look at the board but not move leads.')->warning()->send();

            return;
        }
        try {
            $lead = Lead::query()->findOrFail($leadId);
            app(LeadService::class)->move($lead, $statusId, $beforeId, Auth::user());
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    protected function getViewData(): array
    {
        $leads = Lead::query()->open()->with(['assignee', 'source'])
            ->when($this->owner === 'me', fn ($q) => $q->where('assigned_to', Auth::id()))
            ->when(ctype_digit($this->owner), fn ($q) => $q->where('assigned_to', (int) $this->owner))
            ->when($this->segment !== '' && array_key_exists($this->segment, Crm::SEGMENTS), fn ($q) => $q->where('segment', $this->segment))
            ->orderBy('position')->orderBy('id')->get()->groupBy('status_id');

        return [
            'columns' => LeadStatus::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
                ->map(fn (LeadStatus $s) => ['status' => $s, 'leads' => $leads->get($s->id, collect())])->all(),
            'unstaged' => $leads->get(null, collect())->merge($leads->get('', collect())),
            'canMove' => Crm::can('manage'),
            'staff' => Crm::staffOptions(),
        ];
    }
}
