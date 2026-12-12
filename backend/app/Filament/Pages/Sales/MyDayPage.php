<?php

namespace App\Filament\Pages\Sales;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Visits\VisitResource;
use App\Models\Hr\ExpenseClaim;
use App\Models\Sales\Territory;
use App\Models\Sales\Visit;
use App\Services\Field\AttendanceService;
use App\Services\Field\Field;
use App\Services\Field\TransportService;
use App\Services\Sales\Sales;
use App\Services\Sales\VisitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Staff → Sales → My day: the field officer's phone screen. Start and end the working day, today's visits with GPS
 * check-in and check-out, and transport claims from finished visits. Location is read only when they tap.
 */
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
        return Field::ready() ? Field::can() : Sales::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return now()->format('l j F').' · Start your day, check in when you arrive and out when you leave. Your location is only read when you tap.';
    }

    private function mine(int $id): Visit
    {
        $v = Visit::query()->with(['customer', 'lead', 'application'])->find($id);
        abort_unless($v && $v->user_id === Auth::id(), 404);

        return $v;
    }

    private function error(string $title, ValidationException $e): void
    {
        Notification::make()->title($title)->body(collect($e->errors())->flatten()->first())->danger()->persistent()->send();
    }

    /** Asks for the location notice first when it has not been accepted. Returns false when it did. */
    private function consented(): bool
    {
        if (Field::ready() && ! Field::hasConsent(Auth::user())) {
            $this->mountAction('consent');

            return false;
        }

        return true;
    }

    public function startDay(mixed $lat, mixed $lng, mixed $accuracy): void
    {
        if (! $this->consented()) {
            return;
        }
        try {
            $s = app(AttendanceService::class)->start(Auth::user(), $lat, $lng, $accuracy);
        } catch (ValidationException $e) {
            $this->error('Day not started', $e);

            return;
        }
        Notification::make()->title('On duty since '.$s->started_at->format('H:i'))->body('Have a good day. Tap "End my day" when you finish.')->success()->send();
    }

    public function checkIn(int $id, mixed $lat, mixed $lng, mixed $accuracy, bool $saveLocation = false): void
    {
        $v = $this->mine($id);
        if (! $this->consented()) {
            return;
        }
        $wasOnDuty = ! Field::ready() || AttendanceService::onDuty(Auth::user());
        try {
            $v = app(VisitService::class)->checkIn($v, $lat, $lng, $accuracy, Auth::user(), $saveLocation);
        } catch (ValidationException $e) {
            $this->error('Not checked in', $e);

            return;
        }
        $n = Notification::make()->title('Checked in at '.$v->placeName());
        $started = $wasOnDuty ? '' : ' Your day started now too.';
        if ($v->off_site) {
            $n->body('You are about '.number_format((int) $v->check_in_distance).' m from the saved address, so this visit is marked off site. If the address is wrong, ask a manager to update it.'.$started)->warning()->persistent();
        } elseif ($v->check_in_distance !== null) {
            $n->body('On site ('.number_format((int) $v->check_in_distance).' m from the address).'.$started)->success();
        } else {
            $n->body(($v->target() ? 'Location saved for next time.' : 'No saved location yet.').$started)->success();
        }
        $n->send();
    }

    public function consentAction(): Action
    {
        return Action::make('consent')->label('Location notice')->icon('heroicon-o-shield-check')->color('gray')->modalWidth('2xl')
            ->modalHeading('How we use your location')
            ->modalSubmitActionLabel('I agree')
            ->visible(fn () => Field::ready())
            ->schema(fn () => [
                Placeholder::make('notice')->hiddenLabel()->content(new HtmlString('<ul style="list-style:disc;margin-left:18px;display:flex;flex-direction:column;gap:8px;font-size:14px;line-height:1.5">'
                    .collect(Field::notice())->map(fn ($p) => '<li>'.e($p).'</li>')->implode('').'</ul>'
                    .(($c = Field::consentOf(Auth::user())) && $c->notice_version === Field::NOTICE_VERSION
                        ? '<p style="margin-top:12px;font-size:13px;color:#047857;font-weight:600">You accepted this on '.e($c->consented_at->format('j M Y H:i')).'.</p>' : ''))),
                Checkbox::make('agree')->label('I have read this notice and agree to my location being recorded as described.')->accepted()
                    ->visible(fn () => ! Field::hasConsent(Auth::user())),
            ])
            ->modalSubmitAction(fn (Action $action) => Field::hasConsent(Auth::user()) ? false : $action->getModalSubmitAction())
            ->action(fn (array $data) => Acc::orHalt(fn () => app(Field::class)->consent(Auth::user(), (bool) ($data['agree'] ?? false)), 'Thank you. You can start your day now.'));
    }

    public function endDayAction(): Action
    {
        return Action::make('endDay')->label('End my day')->modalHeading('End your day?')->modalSubmitActionLabel('End my day')->modalWidth('lg')
            ->schema([Textarea::make('note')->label('Anything to note? (optional)')->rows(2)->maxLength(1000)])
            ->action(function (array $data, array $arguments) {
                $s = Acc::orHalt(fn () => app(AttendanceService::class)->end(Auth::user(), $arguments['lat'] ?? null, $arguments['lng'] ?? null, $arguments['acc'] ?? null, $data['note'] ?? null));
                Notification::make()->title('Day ended at '.$s->ended_at->format('H:i'))->body(\App\Models\Field\Shift::hours($s->minutes()).' on duty. Thank you.')->success()->send();
            });
    }

    public function checkOutAction(): Action
    {
        return Action::make('checkOut')->label('Check out')->modalHeading(fn (array $arguments) => 'How did the visit go?')
            ->modalSubmitActionLabel('Check out')->modalWidth('xl')
            ->schema(fn (array $arguments) => [
                Radio::make('outcome')->label('Outcome')->options(Visit::OUTCOMES)->required()->columns(2),
                Textarea::make('notes')->label('Meeting summary')->rows(3)->maxLength(5000)->placeholder('Who you met, what was discussed'),
                TextInput::make('next_step')->label('Next step')->maxLength(255)->placeholder('e.g. Send the proposal by Friday'),
                DateTimePicker::make('follow_up_at')->label('Remind me')->native(false)->seconds(false)->minDate(now())
                    ->visible(fn () => ($v = Visit::query()->find($arguments['visit'] ?? 0)) && ($v->contact_id || $v->lead_id)),
            ])
            ->action(function (array $data, array $arguments) {
                $v = $this->mine((int) ($arguments['visit'] ?? 0));
                Acc::orHalt(fn () => app(VisitService::class)->checkOut($v, $data + ['lat' => $arguments['lat'] ?? null, 'lng' => $arguments['lng'] ?? null], Auth::user()),
                    'Visit done'.($v->contact_id || $v->lead_id ? ' and added to the timeline' : ''));
            });
    }

    public function claimTransportAction(): Action
    {
        $rate = (float) (\App\Models\Accounting\AccountingSetting::current()->mileage_rate ?: 4.84);

        return Action::make('claimTransport')->label('Claim transport')->modalWidth('xl')
            ->modalHeading(fn (array $arguments) => 'Transport for '.(($v = Visit::query()->find($arguments['visit'] ?? 0)) ? $v->placeName() : 'this visit'))
            ->modalDescription('Added to your draft "Field transport" claim for the month. Submit it from Self-service → Expense claims when you are ready.')
            ->modalSubmitActionLabel('Add to my claim')
            ->schema([Grid::make(2)->schema([
                Select::make('category')->label('How did you travel?')->required()->live()->default('travel')
                    ->options(collect(Field::TRANSPORT)->mapWithKeys(fn ($c) => [$c => ExpenseClaim::CATEGORIES[$c][0]])->all())->columnSpanFull(),
                TextInput::make('distance_km')->label('Business km (there and back)')->numeric()->minValue(0.1)
                    ->visible(fn (Get $get) => $get('category') === 'mileage')->required(fn (Get $get) => $get('category') === 'mileage')
                    ->helperText('R'.number_format($rate, 2).' per km'),
                TextInput::make('amount')->label('Amount paid')->numeric()->minValue(0.01)->prefix('R')
                    ->visible(fn (Get $get) => $get('category') !== 'mileage')->required(fn (Get $get) => $get('category') !== 'mileage'),
                TextInput::make('description')->label('Details (optional)')->maxLength(255)->placeholder('e.g. Taxi from the office and back')->columnSpanFull(),
                FileUpload::make('receipt_path')->label('Slip (if you have one)')->disk('local')->directory('hr-receipts')->visibility('private')
                    ->storeFileNamesIn('receipt_name')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(8192)
                    ->visible(fn (Get $get) => $get('category') !== 'mileage')->columnSpanFull(),
            ])])
            ->action(function (array $data, array $arguments) {
                $v = $this->mine((int) ($arguments['visit'] ?? 0));
                Acc::orHalt(fn () => app(TransportService::class)->claimForVisit($v, Auth::user(), $data), 'Added to your transport claim');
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
        return [$this->planAction(), Action::make('all')->label('All visits')->color('gray')->url(VisitResource::getUrl()), $this->consentAction()];
    }

    protected function getViewData(): array
    {
        $u = Auth::user();
        $q = fn () => Visit::query()->with(['customer', 'opportunity'] + (Field::ready() ? [2 => 'lead', 3 => 'application', 4 => 'campaign'] : []))->where('user_id', $u->id);
        $claimed = TransportService::ready()
            ? \App\Models\Hr\ExpenseClaimLine::query()->whereNotNull('visit_id')->whereIn('visit_id', $q()->where('checked_out_at', '>=', now()->startOfDay())->select('id'))
                ->whereHas('claim', fn ($c) => $c->where('status', '!=', 'declined'))->pluck('visit_id')->all()
            : [];

        return [
            'field' => Field::ready(),
            'shift' => Field::ready() ? AttendanceService::today($u) : null,
            'consented' => Field::hasConsent($u),
            'territories' => Territory::query()->where('is_active', true)->whereHas('members', fn ($m) => $m->whereKey($u->id))->pluck('name')->all(),
            'transport' => TransportService::ready(),
            'claimed' => $claimed,
            'onSite' => $q()->where('status', 'in_progress')->first(),
            'today' => $q()->where('status', 'planned')->whereBetween('planned_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('planned_at')->get(),
            'missed' => $q()->missed()->where('planned_at', '>=', now()->subDays(14)->startOfDay())->orderByDesc('planned_at')->get(),
            'done' => $q()->where('status', 'completed')->where('checked_out_at', '>=', now()->startOfDay())->orderByDesc('checked_out_at')->get(),
            'upcoming' => $q()->where('status', 'planned')->where('planned_at', '>', now()->endOfDay())->where('planned_at', '<=', now()->addDays(7)->endOfDay())->orderBy('planned_at')->limit(8)->get(),
            'radius' => VisitService::radius(),
        ];
    }
}
