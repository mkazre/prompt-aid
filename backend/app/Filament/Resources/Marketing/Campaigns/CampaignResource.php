<?php

namespace App\Filament\Resources\Marketing\Campaigns;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Campaigns\Pages\ManageCampaigns;
use App\Models\Accounting\Bill;
use App\Models\Marketing\Campaign;
use App\Models\Marketing\Segment;
use App\Services\Crm\Crm;
use App\Services\Marketing\CampaignService;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\MarketingMailer;
use App\Services\Marketing\SegmentService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Marketing → Campaigns: email campaigns (send, track) and other campaigns (events, ads) with cost and ROI. */
class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Campaigns';

    protected static ?string $modelLabel = 'campaign';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'marketing/campaigns';

    public static function canViewAny(): bool
    {
        return Marketing::can('view');
    }

    public static function canCreate(): bool
    {
        return Marketing::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Marketing::can('manage');
    }

    public static function canDelete(Model $record): bool
    {
        /** @var Campaign $record */
        return Marketing::can('manage') && ($record->isEmail() ? $record->status === 'draft' : ! $record->leads()->exists() && ! $record->opportunities()->exists());
    }

    public static function editor(string $name): RichEditor
    {
        return RichEditor::make($name)->toolbarButtons(['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'undo', 'redo']);
    }

    public static function mergeHelp(): string
    {
        return 'Personalise with '.implode(', ', array_keys(MarketingMailer::MERGE_FIELDS)).'. Links to our website are tracked and tagged with the campaign. The unsubscribe link and our details are added at the bottom automatically.';
    }

    public static function billOptions(): array
    {
        return Bill::query()->with('contact')->whereNotIn('status', ['draft', 'void'])->orderByDesc('date')->limit(300)->get()
            ->mapWithKeys(fn (Bill $b) => [$b->id => trim(($b->number ?: 'Bill #'.$b->id).' · '.($b->contact?->name ?? '').' · '.Crm::money($b->subtotal).' excl. VAT · '.$b->date?->format('j M Y'))])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Campaign $record) => $record && ! $record->editable();

        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. Pharmacy launch, March 2027')->disabled($locked),
                Select::make('kind')->label('Type')->options(Campaign::KINDS)->default('email')->required()->live()->disabled(fn (?Campaign $record) => (bool) $record),
            ]),
            Section::make('Email')->visible(fn (Get $get) => ($get('kind') ?: 'email') === 'email')->schema([
                Select::make('segment_id')->label('Send to (segment)')->options(fn () => Segment::options())->searchable()->live()->disabled($locked)
                    ->helperText('Make segments under Marketing → Segments. Leads only get it if they agreed to be contacted; unsubscribes are always left out.'),
                Placeholder::make('reach')->label('Who it reaches now')->visible(fn (Get $get) => (bool) $get('segment_id'))
                    ->content(function (Get $get) {
                        $s = Segment::query()->find($get('segment_id'));

                        return $s ? number_format(app(SegmentService::class)->count($s->rules ?? [])).' people · '.SegmentService::describe($s->rules ?? []) : '—';
                    }),
                TextInput::make('subject')->maxLength(190)->disabled($locked)->placeholder('e.g. {first_name}, let patients book you online'),
                TextInput::make('preheader')->label('Preview text')->maxLength(190)->disabled($locked)->helperText('The grey line inboxes show after the subject.'),
                self::editor('body')->label('Email')->disabled($locked)->helperText(self::mergeHelp()),
            ]),
            DatePicker::make('started_at')->label('Ran from')->native(false)->default(now())->visible(fn (Get $get) => ($get('kind') ?: 'email') !== 'email')
                ->disabled(fn (?Campaign $record) => (bool) $record),
            Section::make('Cost (for ROI)')->columns(2)->schema([
                TextInput::make('cost')->label('Cost excl. VAT')->numeric()->minValue(0)->prefix('R')->default(0)
                    ->helperText('Used when no bill is linked.'),
                Select::make('bill_id')->label('Or link the supplier bill')->options(fn () => self::billOptions())->searchable()->placeholder('None')
                    ->visible(fn () => Acc::can('view')),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['segment', 'bill'])->withCount([
                'messages as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'messages as queued_count' => fn ($q) => $q->where('status', 'queued'),
                'messages as opened_count' => fn ($q) => $q->whereNotNull('opened_at'),
                'messages as clicked_count' => fn ($q) => $q->whereNotNull('clicked_at'),
                'leads',
                'opportunities as won_count' => fn ($q) => $q->where('status', 'won'),
            ])->withSum(['opportunities as won_amount' => fn ($q) => $q->where('status', 'won')], 'amount'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()->wrap()
                    ->description(fn (Campaign $r) => Campaign::KINDS[$r->kind].($r->segment ? ' · '.$r->segment->name : '').' · code '.$r->code),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Campaign::STATUSES[$state] ?? $state)->color(fn ($state) => Campaign::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Campaign $r) => match ($r->status) {
                        'scheduled' => $r->scheduled_at?->format('j M, H:i'),
                        'sending' => $r->queued_count.' still to go',
                        'sent' => $r->sent_at?->format('j M Y'),
                        default => null,
                    }),
                TextColumn::make('sent_count')->label('Sent')->alignEnd()->formatStateUsing(fn ($state, Campaign $r) => $r->isEmail() && ! in_array($r->status, ['draft', 'scheduled'], true) ? number_format($state) : '—'),
                TextColumn::make('opened_count')->label('Opened')->alignEnd()
                    ->formatStateUsing(fn ($state, Campaign $r) => $r->isEmail() && $r->sent_count ? round($state / $r->sent_count * 100).'%' : '—'),
                TextColumn::make('clicked_count')->label('Clicked')->alignEnd()
                    ->formatStateUsing(fn ($state, Campaign $r) => $r->isEmail() && $r->sent_count ? round($state / $r->sent_count * 100).'%' : '—'),
                TextColumn::make('leads_count')->label('Leads')->alignEnd(),
                TextColumn::make('won_amount')->label('Won')->alignEnd()->formatStateUsing(fn ($state, Campaign $r) => $r->won_count ? Crm::money($state).' ('.$r->won_count.')' : '—')->placeholder('—'),
                TextColumn::make('cost')->label('Cost')->alignEnd()->state(fn (Campaign $r) => CampaignService::costOf($r))->formatStateUsing(fn ($state) => $state > 0 ? Crm::money($state) : '—'),
                TextColumn::make('roi')->label('ROI')->alignEnd()->state(function (Campaign $r) {
                    $cost = CampaignService::costOf($r);

                    return $cost > 0 ? round(((float) $r->won_amount - $cost) / $cost * 100) : null;
                })->formatStateUsing(fn ($state) => $state === null ? '—' : $state.'%')->color(fn ($state) => $state === null ? 'gray' : ($state >= 0 ? 'success' : 'danger'))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Campaign::STATUSES),
                SelectFilter::make('kind')->label('Type')->options(Campaign::KINDS),
            ])
            ->recordActions([
                Action::make('report')->label('Results')->icon('heroicon-o-chart-bar')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (Campaign $record) => $record->name)
                    ->modalContent(fn (Campaign $record) => self::report($record)),
                ActionGroup::make([
                    \Filament\Actions\EditAction::make()->label(fn (Campaign $record) => $record->editable() ? 'Edit' : 'Cost & notes')->modalWidth('4xl')
                        ->using(fn (Campaign $record, array $data) => Acc::orHalt(fn () => app(CampaignService::class)->save($record, $data, Auth::user()))),
                    Action::make('test')->label('Send a test')->icon('heroicon-o-beaker')->visible(fn (Campaign $record) => Marketing::can('manage') && $record->isEmail() && $record->editable())
                        ->schema([TextInput::make('email')->label('Send the test to')->email()->required()->default(fn () => Auth::user()?->email)])
                        ->action(fn (Campaign $record, array $data) => Acc::orHalt(fn () => app(CampaignService::class)->sendTest($record, $data['email'], Auth::user()), 'Test sent to '.$data['email'])),
                    Action::make('send')->label('Send / schedule')->icon('heroicon-o-paper-airplane')->color('success')
                        ->visible(fn (Campaign $record) => Marketing::can('manage') && $record->isEmail() && $record->editable())
                        ->modalDescription(fn (Campaign $record) => 'Goes to '.number_format($record->segment ? app(SegmentService::class)->count($record->segment->rules ?? []) : 0).' people in "'.($record->segment?->name ?? 'no segment').'". Emails go out in batches of up to '.Marketing::hourlyLimit().' an hour.')
                        ->schema([
                            Radio::make('when')->options(['now' => 'Send now', 'later' => 'Schedule'])->default('now')->required()->live(),
                            DateTimePicker::make('at')->label('Send at')->native(false)->seconds(false)->minDate(now())->visible(fn (Get $get) => $get('when') === 'later')->required(fn (Get $get) => $get('when') === 'later'),
                        ])
                        ->action(function (Campaign $record, array $data) {
                            $c = Acc::orHalt(fn () => app(CampaignService::class)->schedule($record, $data['when'] === 'later' ? Carbon::parse($data['at']) : null, Auth::user()));
                            Notification::make()->success()->title($c->status === 'scheduled' ? 'Scheduled for '.$c->scheduled_at->format('j M, H:i') : 'Sending started')->send();
                        }),
                    Action::make('unschedule')->label('Back to draft')->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()
                        ->visible(fn (Campaign $record) => Marketing::can('manage') && $record->status === 'scheduled')
                        ->action(fn (Campaign $record) => Acc::orHalt(fn () => app(CampaignService::class)->unschedule($record), 'Back to draft')),
                    Action::make('stop')->label('Stop sending')->icon('heroicon-o-stop-circle')->color('danger')->requiresConfirmation()
                        ->modalDescription('Emails already sent stay sent; the rest are not sent.')
                        ->visible(fn (Campaign $record) => Marketing::can('manage') && $record->status === 'sending')
                        ->action(fn (Campaign $record) => Acc::orHalt(fn () => app(CampaignService::class)->cancel($record, Auth::user()), 'Stopped')),
                    Action::make('duplicate')->label('Duplicate')->icon('heroicon-o-document-duplicate')->visible(fn () => Marketing::can('manage'))
                        ->action(fn (Campaign $record) => Acc::orHalt(fn () => app(CampaignService::class)->duplicate($record, Auth::user()), 'Copy created as a draft')),
                    Action::make('link')->label('Tracking link')->icon('heroicon-o-link')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (Campaign $record) => new HtmlString('<p style="font-size:14px">Add this to the end of any link to our website (ads, social posts, QR codes). A lead made on that visit counts for this campaign.</p>'
                            .'<p style="margin-top:10px;font-family:monospace;font-size:13px;padding:10px;background:#f4f5f7;border-radius:8px;user-select:all">?utm_campaign='.e($record->code).'</p>'
                            .'<p style="margin-top:10px;font-size:13px;color:#6b7280">Example: <span style="user-select:all">'.e(url('/for-providers').'?utm_campaign='.$record->code).'</span></p>')),
                    DeleteAction::make()->visible(fn (Campaign $record) => self::canDelete($record)),
                ])->label('More')->button()->color('gray'),
            ]);
    }

    public static function report(Campaign $c): HtmlString
    {
        $s = CampaignService::stats($c);
        $tile = fn (string $label, string $value, ?string $sub = null) => '<div style="border:1px solid #e6e8ee;border-radius:10px;padding:12px 14px"><div style="font-size:12px;color:#6b7280">'.e($label).'</div>'
            .'<div style="font-size:20px;font-weight:700;font-variant-numeric:tabular-nums">'.e($value).'</div>'.($sub ? '<div style="font-size:12px;color:#6b7280">'.e($sub).'</div>' : '').'</div>';
        $html = '<div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px">';
        if ($c->isEmail()) {
            $html .= $tile('Sent', number_format($s['sent']), $s['queued'] ? $s['queued'].' still to go' : ($s['failed'] ? $s['failed'].' failed' : null))
                .$tile('Opened', $s['open_rate'] === null ? '—' : $s['open_rate'].'%', number_format($s['opened']).' people')
                .$tile('Clicked', $s['click_rate'] === null ? '—' : $s['click_rate'].'%', number_format($s['clicked']).' people')
                .$tile('Unsubscribed', number_format($s['unsubscribed']), $s['skipped'] ? $s['skipped'].' left out' : null);
        }
        $html .= $tile('Leads', number_format($s['leads']), $s['deals'].' deal(s) opened')
            .$tile('Won', Crm::money($s['won_amount']), $s['won'].' deal(s)')
            .$tile('Cost', $s['cost'] > 0 ? Crm::money($s['cost']) : '—', $c->bill ? 'Bill '.$c->bill->number : null)
            .$tile('ROI', $s['roi'] === null ? '—' : $s['roi'].'%', $s['cost'] > 0 ? null : 'Add the cost to see ROI')
            .'</div>';
        if ($s['influenced']) {
            $html .= '<p style="margin-top:12px;font-size:13px;color:#374151">Also <strong>'.$s['influenced'].' deal(s) worth '.e(Crm::money($s['influenced_amount'])).'</strong> were won after the campaign from people who clicked a link in it (not counted in ROI).</p>';
        }
        if ($c->isEmail() && ($links = CampaignService::topLinks($c))) {
            $html .= '<h3 style="margin:18px 0 6px;font-weight:700;font-size:14px">Links clicked</h3><table style="width:100%;font-size:13px;border-collapse:collapse">';
            foreach ($links as $l) {
                $html .= '<tr style="border-bottom:1px solid #eef1f6"><td style="padding:6px 4px;word-break:break-all">'.e($l['url']).'</td><td style="padding:6px 4px;text-align:right;white-space:nowrap">'.$l['people'].' people · '.$l['clicks'].' clicks</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '<p style="margin-top:14px;font-size:12px;color:#6b7280">Opens are counted when the email\'s images load, so some inboxes under-count them. Leads and won deals count for a campaign when it brought the lead in: its sign-up form, its tracking link, or a link in the email.</p>';

        return new HtmlString($html);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCampaigns::route('/')];
    }
}
