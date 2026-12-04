<?php

namespace App\Filament\Support;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\TaxRate;
use App\Models\Crm\Activity;
use App\Models\Crm\Item;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** Pieces shared by the CRM screens: activity log, reminders, timeline, proposal lines. */
class CrmUi
{
    public static function activityForm(): array
    {
        return [Grid::make(2)->schema([
            Select::make('kind')->label('Type')->options(collect(Activity::KINDS)->except('system')->all())->default('call')->required()->live(),
            DateTimePicker::make('occurred_at')->label('When')->native(false)->seconds(false)->default(now())->maxDate(now()->addMinutes(5))->required(),
            TextInput::make('summary')->label('What happened')->required()->maxLength(255)->columnSpanFull(),
            Select::make('outcome')->options(Activity::OUTCOMES)->visible(fn (Get $get) => in_array($get('kind'), ['call', 'meeting', 'visit'], true)),
            Textarea::make('body')->label('Notes')->rows(3)->maxLength(5000)->columnSpanFull(),
            DateTimePicker::make('follow_up_at')->label('Remind me to follow up')->native(false)->seconds(false)->minDate(now())->live(),
            TextInput::make('follow_up_note')->label('Follow-up note')->maxLength(255)->visible(fn (Get $get) => (bool) $get('follow_up_at')),
        ])];
    }

    /** @param  callable(?Model): array{0:string,1:int}  $subject  given the row (or null on a page), returns [type, id] */
    public static function activityAction(callable $subject, string $name = 'log'): Action
    {
        return Action::make($name)->label('Log activity')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')->modalWidth('2xl')
            ->visible(fn () => Crm::can('manage'))
            ->schema(self::activityForm())
            ->action(function (array $data, ?\Illuminate\Database\Eloquent\Model $record = null) use ($subject) {
                [$type, $id] = $subject($record);
                Acc::orHalt(fn () => app(ActivityService::class)->record($type, $id, $data, Auth::user()), 'Activity saved');
            });
    }

    public static function reminderForm(): array
    {
        return [Grid::make(2)->schema([
            DateTimePicker::make('remind_at')->label('Remind on')->native(false)->seconds(false)->required()->minDate(now())->default(now()->addDay()->setTime(9, 0)),
            Select::make('user_id')->label('Remind')->options(fn () => Crm::staff()->pluck('name', 'id')->all() + [Auth::id() => Auth::user()?->name])->default(fn () => Auth::id())->required(),
            TextInput::make('note')->label('About')->required()->maxLength(255)->columnSpanFull(),
        ])];
    }

    public static function reminderAction(callable $subject, string $name = 'remind'): Action
    {
        return Action::make($name)->label('Set reminder')->icon('heroicon-o-bell')->color('gray')->modalWidth('lg')
            ->visible(fn () => Crm::can('view'))
            ->schema(self::reminderForm())
            ->action(function (array $data, ?\Illuminate\Database\Eloquent\Model $record = null) use ($subject) {
                [$type, $id] = $subject($record);
                Acc::orHalt(fn () => app(ActivityService::class)->remind($type, $id, $data, Auth::user()), 'Reminder set');
            });
    }

    /** The activity timeline (newest first) as HTML. */
    public static function timeline(string $type, int $id, int $limit = 50): HtmlString
    {
        $rows = Activity::query()->where('subject_type', $type)->where('subject_id', $id)->with('user')->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit)->get();
        if ($rows->isEmpty()) {
            return new HtmlString('<div style="color:#6b7280;font-size:14px">Nothing logged yet.</div>');
        }
        $html = '<div style="display:flex;flex-direction:column;gap:0">';
        foreach ($rows as $a) {
            $sys = $a->kind === 'system';
            $html .= '<div style="display:grid;grid-template-columns:110px 1fr;gap:12px;padding:8px 0;border-bottom:1px solid rgba(127,127,127,.12)">'
                .'<div style="font-size:12px;color:#6b7280;font-variant-numeric:tabular-nums">'.$a->occurred_at->format('j M Y').'<br>'.$a->occurred_at->format('H:i').'</div>'
                .'<div><div style="font-size:14px'.($sys ? ';color:#6b7280' : ';font-weight:600').'">'
                .($sys ? '' : '<span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#257de0;margin-right:6px">'.e(Activity::KINDS[$a->kind] ?? $a->kind).'</span>')
                .e($a->summary).'</div>'
                .($a->outcome ? '<div style="font-size:12px;color:#6b7280">'.e(Activity::OUTCOMES[$a->outcome] ?? $a->outcome).'</div>' : '')
                .($a->body ? '<div style="font-size:13px;white-space:pre-line;margin-top:2px">'.e($a->body).'</div>' : '')
                .($a->user ? '<div style="font-size:12px;color:#9ca3af">'.e($a->user->name).'</div>' : '')
                .'</div></div>';
        }

        return new HtmlString($html.'</div>');
    }

    /** Proposal lines: pick a product (fills price, VAT and account) or type a line. */
    public static function linesRepeater(): Repeater
    {
        $vat = AccountingSetting::current()->vat_registered;

        return Repeater::make('lines')->label('Items')->required()->minItems(1)->reorderable()->live()->defaultItems(1)->addActionLabel('Add item')
            ->schema([Grid::make(12)->schema([
                Select::make('item_id')->label('Product / service')->options(fn () => Item::options())->searchable()->placeholder('Type your own')->live()->columnSpan(4)
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($i = Item::query()->find($state)) {
                            $set('description', $i->name.($i->unit ? ' (per '.$i->unit.')' : ''));
                            $set('unit_price', $i->unit_price);
                            $set('tax_rate_id', $i->tax_rate_id ?? TaxRate::defaultId());
                            $set('account_id', $i->account_id);
                        }
                    }),
                TextInput::make('description')->required()->maxLength(255)->columnSpan($vat ? 8 : 8),
                TextInput::make('quantity')->label('Qty')->numeric()->required()->default(1)->minValue(0.01)->live(onBlur: true)->columnSpan(2),
                TextInput::make('unit_price')->label('Price')->numeric()->required()->step(0.01)->live(onBlur: true)->prefix('R')->columnSpan(3),
                TextInput::make('discount_percent')->label('Disc. %')->numeric()->default(0)->minValue(0)->maxValue(100)->live(onBlur: true)->columnSpan(2),
                Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId())->visible($vat)->live()->columnSpan(2),
                Select::make('account_id')->label('Income account')->options(fn () => Account::options(['income']))->searchable()->placeholder('Needed to invoice')->columnSpan($vat ? 3 : 5),
            ])]);
    }

    public static function totals(Get $get): HtmlString
    {
        return Acc::totals(array_values((array) ($get('lines') ?? [])));
    }

    /** Website contact message → CRM lead (staff choose the company, type and owner). */
    public static function leadFromMessageAction(): Action
    {
        $done = fn (\App\Models\ContactMessage $m) => \App\Models\Crm\Lead::query()->where('origin_type', \App\Models\ContactMessage::class)->where('origin_id', $m->id)->first();

        return Action::make('toLead')->label('Convert to lead')->icon('heroicon-o-funnel')->color('gray')
            ->visible(fn (?\App\Models\ContactMessage $record = null) => $record && Crm::can('manage') && ! $done($record))
            ->modalDescription('Creates a CRM lead with this person\'s details and message. Use it for business enquiries, not patient questions.')
            ->schema([Grid::make(2)->schema([
                TextInput::make('company')->label('Business name')->maxLength(255),
                Select::make('segment')->label('Type of business')->options(Crm::SEGMENTS),
                Select::make('assigned_to')->label('Owner')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable(),
                TextInput::make('value')->label('Estimated value (R)')->numeric()->minValue(0),
            ])])
            ->action(function (\App\Models\ContactMessage $record, array $data) {
                $lead = Acc::orHalt(fn () => app(\App\Services\Crm\LeadService::class)->fromContactMessage($record, array_filter($data, fn ($v) => $v !== null && $v !== ''), Auth::user()));
                if ($lead) {
                    \Filament\Notifications\Notification::make()->success()->title('Lead '.$lead->reference.' created')
                        ->actions([Action::make('open')->label('Open leads')->url(\App\Filament\Resources\Crm\Leads\LeadResource::getUrl('index', ['search' => $lead->reference]))])->send();
                }
            });
    }

    public static function badge(string $label, string $color): string
    {
        return '<span style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:2px 10px;border-radius:999px;background:'.e($color).'1f;color:'.e($color).'">'
            .'<span style="width:8px;height:8px;border-radius:50%;background:'.e($color).'"></span>'.e($label).'</span>';
    }
}
