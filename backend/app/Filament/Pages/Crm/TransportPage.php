<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Crm\Crm;
use App\Services\Field\Field;
use App\Services\Field\TransportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Staff → CRM → Transport: the month's field transport claims against the shared budget, each checked against the
 * GPS-verified visits and the day's check-ins. Restricted and logged like attendance.
 */
class TransportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Transport';

    protected static ?string $title = 'Field transport';

    protected static ?string $slug = 'crm/transport';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.pages.crm.transport';

    #[Url]
    public ?string $month = null;

    public static function canAccess(): bool
    {
        return TransportService::ready() && Field::canTrack();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
        Field::logView('transport reconciliation', null, ['month' => $this->month]);
    }

    private function clean(): void
    {
        $this->month = $this->month && preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->format('Y-m');
    }

    public function updatedMonth(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
        Field::logView('transport reconciliation', null, ['month' => $this->month]);
    }

    public function getSubheading(): ?string
    {
        return 'Taxi, fuel and own-car claims for the month (submitted, approved or paid), against the shared transport budget and the GPS-verified visits.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')->label('Budget & retention')->icon('heroicon-o-cog-6-tooth')->color('gray')->modalWidth('lg')
                ->fillForm(fn () => ['budget' => Field::budget(), 'retention_days' => Field::retentionDays()])
                ->schema([
                    TextInput::make('budget')->label('Monthly transport budget (shared)')->numeric()->minValue(0)->prefix('R')->required()
                        ->helperText('0 = no budget set. Approvers see how much is left when they approve a claim.'),
                    TextInput::make('retention_days')->label('Keep exact GPS coordinates for (days)')->numeric()->integer()->minValue(90)->maxValue(1825)->required()
                        ->helperText('After this, coordinates are deleted; times and on-site flags are kept for reconciliation.'),
                ])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(Field::class)->saveSettings($data, Auth::user()), 'Saved')),
        ];
    }

    protected function getViewData(): array
    {
        $m = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfMonth();

        return ['m' => $m, 'r' => app(TransportService::class)->month($m)];
    }
}
