<?php

namespace App\Filament\Pages\Sales;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Visits\VisitResource;
use App\Models\Sales\Visit;
use App\Services\Sales\Sales;
use App\Services\Sales\VisitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Staff → Sales → My day: today's customer visits on the phone, with GPS check-in and check-out. */
class MyDayPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'My day';

    protected static ?string $title = 'My day';

    protected static ?string $slug = 'sales/my-day';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.sales.my-day';

    public static function canAccess(): bool
    {
        return Sales::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return now()->format('l j F').' · Check in when you arrive and out when you leave. Your location is only read when you tap.';
    }

    private function mine(int $id): Visit
    {
        $v = Visit::query()->with('customer')->find($id);
        abort_unless($v && $v->user_id === Auth::id(), 404);

        return $v;
    }

    public function checkIn(int $id, mixed $lat, mixed $lng, mixed $accuracy, bool $saveLocation = false): void
    {
        $v = $this->mine($id);
        try {
            $v = app(VisitService::class)->checkIn($v, $lat, $lng, $accuracy, Auth::user(), $saveLocation);
        } catch (ValidationException $e) {
            Notification::make()->title('Not checked in')->body(collect($e->errors())->flatten()->first())->danger()->persistent()->send();

            return;
        }
        $n = Notification::make()->title('Checked in at '.$v->customer?->name);
        if ($v->off_site) {
            $n->body('You are about '.number_format((int) $v->check_in_distance).' m from the customer\'s saved address, so this visit is marked off site. If the address is wrong, ask a manager to update it.')->warning()->persistent();
        } elseif ($v->check_in_distance !== null) {
            $n->body('On site ('.number_format((int) $v->check_in_distance).' m from the address).')->success();
        } else {
            $n->body($v->customer?->hasLocation() ? 'Location saved for next time.' : 'This customer has no saved location yet.')->success();
        }
        $n->send();
    }

    public function checkOutAction(): Action
    {
        return Action::make('checkOut')->label('Check out')->modalHeading(fn (array $arguments) => 'How did the visit go?')
            ->modalSubmitActionLabel('Check out')->modalWidth('xl')
            ->schema([
                Radio::make('outcome')->label('Outcome')->options(Visit::OUTCOMES)->required()->columns(2),
                Textarea::make('notes')->label('Notes')->rows(3)->maxLength(5000)->placeholder('Who you met, what was discussed'),
                TextInput::make('next_step')->label('Next step')->maxLength(255)->placeholder('e.g. Send the proposal by Friday'),
                DateTimePicker::make('follow_up_at')->label('Remind me')->native(false)->seconds(false)->minDate(now()),
            ])
            ->action(function (array $data, array $arguments) {
                $v = $this->mine((int) ($arguments['visit'] ?? 0));
                Acc::orHalt(fn () => app(VisitService::class)->checkOut($v, $data + ['lat' => $arguments['lat'] ?? null, 'lng' => $arguments['lng'] ?? null], Auth::user()),
                    'Visit done and added to the timeline');
            });
    }

    public function planAction(): Action
    {
        return Action::make('plan')->label('Plan a visit')->icon('heroicon-o-plus')->modalWidth('2xl')
            ->schema(VisitResource::planFields())
            ->action(fn (array $data) => Acc::orHalt(fn () => app(VisitService::class)->save(new Visit, $data, Auth::user()), 'Visit planned'));
    }

    protected function getHeaderActions(): array
    {
        return [$this->planAction(), Action::make('all')->label('All visits')->color('gray')->url(VisitResource::getUrl())];
    }

    protected function getViewData(): array
    {
        $q = fn () => Visit::query()->with(['customer', 'opportunity'])->where('user_id', Auth::id());

        return [
            'onSite' => $q()->where('status', 'in_progress')->first(),
            'today' => $q()->where('status', 'planned')->whereBetween('planned_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('planned_at')->get(),
            'missed' => $q()->missed()->where('planned_at', '>=', now()->subDays(14)->startOfDay())->orderByDesc('planned_at')->get(),
            'done' => $q()->where('status', 'completed')->where('checked_out_at', '>=', now()->startOfDay())->orderByDesc('checked_out_at')->get(),
            'upcoming' => $q()->where('status', 'planned')->where('planned_at', '>', now()->endOfDay())->where('planned_at', '<=', now()->addDays(7)->endOfDay())->orderBy('planned_at')->limit(8)->get(),
            'radius' => VisitService::radius(),
        ];
    }
}
