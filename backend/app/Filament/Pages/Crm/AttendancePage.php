<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Field\Consent;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Field\AttendanceService;
use App\Services\Field\Field;
use App\Services\Sales\VisitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Staff → CRM → Attendance: officers' shift check-ins and check-outs with their GPS readings. Restricted to
 * field-tracking.view (Chairperson, ED, HR / admin) and every view is written to the audit log (POPIA).
 */
class AttendancePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Attendance';

    protected static ?string $title = 'Field attendance';

    protected static ?string $slug = 'crm/attendance';

    protected static ?int $navigationSort = 14;

    protected string $view = 'filament.pages.crm.attendance';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url]
    public ?int $officer = null;

    public static function canAccess(): bool
    {
        return Field::ready() && Field::canTrack();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
        $this->log();
    }

    private function clean(): void
    {
        $ok = fn (?string $d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        $this->from = $ok($this->from) ? $this->from : now()->startOfMonth()->toDateString();
        $this->to = $ok($this->to) ? $this->to : now()->toDateString();
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
        if (Carbon::parse($this->from)->diffInDays(Carbon::parse($this->to)) > 366) {
            $this->from = Carbon::parse($this->to)->subYear()->toDateString();
        }
    }

    private function log(): void
    {
        Field::logView('attendance register', $this->officer, ['from' => $this->from, 'to' => $this->to]);
    }

    /** Changing the filters is a new look at the records: logged too. */
    public function updated(string $name): void
    {
        if (in_array($name, ['from', 'to', 'officer'], true)) {
            abort_unless(static::canAccess(), 403);
            $this->clean();
            $this->log();
        }
    }

    public function getSubheading(): ?string
    {
        return 'Shift check-ins and check-outs with the phone\'s location at that moment. Location is never tracked in between. Every time this page is opened it is logged.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('revoke')->label('Withdraw a notice acknowledgement')->icon('heroicon-o-no-symbol')->color('gray')
                ->modalDescription('At the officer\'s request: they cannot check in with GPS again until they accept the notice again.')
                ->schema([Select::make('user_id')->label('Officer')->required()->searchable()
                    ->options(fn () => User::query()->whereIn('id', Consent::query()->whereNull('revoked_at')->select('user_id'))->orderBy('name')->pluck('name', 'id'))])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(Field::class)->revoke(User::query()->findOrFail($data['user_id']), Auth::user()), 'Acknowledgement withdrawn')),
        ];
    }

    protected function getViewData(): array
    {
        $rows = app(AttendanceService::class)->register(Carbon::parse($this->from), Carbon::parse($this->to), $this->officer ?: null);
        $staff = VisitService::staffOptions();
        $consents = Consent::query()->whereNull('revoked_at')->get()->groupBy('user_id')->map(fn ($g) => $g->sortByDesc('consented_at')->first());

        return [
            'rows' => $rows,
            'officers' => $staff,
            'summary' => $rows->groupBy(fn ($r) => $r['shift']->user_id)->map(fn ($g) => [
                'name' => $g->first()['shift']->user?->name ?? '—', 'days' => $g->count(),
                'minutes' => $g->sum(fn ($r) => $r['minutes'] ?? 0), 'visits' => $g->sum('visits'), 'off_site' => $g->sum('off_site'),
                'not_closed' => $g->filter(fn ($r) => $r['shift']->status === 'not_closed')->count(),
            ])->sortBy('name')->values(),
            'consents' => collect($staff)->map(fn ($name, $id) => ['name' => $name, 'consent' => $consents->get($id)])->values(),
            'version' => Field::NOTICE_VERSION,
        ];
    }
}
