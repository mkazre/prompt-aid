<?php

namespace App\Filament\Resources\Marketing\Segments;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Segments\Pages\ManageSegments;
use App\Models\Crm\LeadSource;
use App\Models\Crm\LeadStatus;
use App\Models\Marketing\Campaign;
use App\Models\Marketing\Segment;
use App\Services\Crm\Crm;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\SegmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Marketing → Segments: saved audiences for campaigns. */
class SegmentResource extends Resource
{
    protected static ?string $model = Segment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Segments';

    protected static ?string $modelLabel = 'segment';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'marketing/segments';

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
        return Marketing::can('manage') && ! $record->campaigns()->whereIn('status', ['scheduled', 'sending'])->exists();
    }

    /** The rules from the form fields. */
    public static function rulesFrom(Get $get): array
    {
        return SegmentService::clean(collect(SegmentService::RULE_KEYS)->mapWithKeys(fn ($k) => [$k => $get($k)])->all());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->placeholder('e.g. Gauteng pharmacies'),
                TextInput::make('description')->maxLength(255),
            ]),
            CheckboxList::make('audiences')->label('Lists')->options(Segment::AUDIENCES)->required()->live()->columns(3)
                ->helperText('Leads are only included if they agreed to be contacted (POPIA). Anyone on the do-not-email list is always left out.'),
            Section::make('Filters')->columns(2)->schema([
                Select::make('segments')->label('Type of business')->multiple()->options(Crm::SEGMENTS)->live()
                    ->helperText('Business type and province don\'t apply to newsletter subscribers: choosing either leaves the newsletter out.'),
                Select::make('provinces')->label('Province')->multiple()->options(Crm::PROVINCES)->live(),
                Select::make('customer_statuses')->label('Customer status')->multiple()->options(Crm::CUSTOMER_STATUSES)->live()
                    ->visible(fn (Get $get) => in_array('customers', (array) $get('audiences'), true)),
                Select::make('lead_status_ids')->label('Lead stage')->multiple()->options(fn () => LeadStatus::options())->live()
                    ->visible(fn (Get $get) => in_array('leads', (array) $get('audiences'), true)),
                Select::make('lead_source_ids')->label('Lead source')->multiple()->options(fn () => LeadSource::options())->live()
                    ->visible(fn (Get $get) => in_array('leads', (array) $get('audiences'), true)),
                Select::make('lead_campaign_id')->label('Leads from campaign')->options(fn () => Campaign::options())->searchable()->live()
                    ->visible(fn (Get $get) => in_array('leads', (array) $get('audiences'), true)),
                Toggle::make('include_lost')->label('Include lost leads')->live()->visible(fn (Get $get) => in_array('leads', (array) $get('audiences'), true)),
            ]),
            Placeholder::make('count')->label('Who it reaches now')->content(function (Get $get) {
                $rules = self::rulesFrom($get);
                if (! $rules['audiences']) {
                    return 'Choose at least one list.';
                }
                $rows = app(SegmentService::class)->recipients($rules);
                $by = $rows->countBy('type');

                return new HtmlString('<strong>'.number_format($rows->count()).' people</strong> <span style="color:#6b7280">('
                    .e(collect(['lead' => 'leads', 'person' => 'customer contacts', 'contact' => 'customer accounts', 'subscriber' => 'subscribers'])
                        ->filter(fn ($l, $k) => $by->get($k))->map(fn ($l, $k) => $by->get($k).' '.$l)->implode(', ') ?: 'nobody').')</span>');
            }),
        ]);
    }

    public static function fill(Segment $s): array
    {
        return ['name' => $s->name, 'description' => $s->description] + SegmentService::clean($s->rules ?? []);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (Segment $r) => $r->description),
                TextColumn::make('rules')->label('Who')->state(fn (Segment $r) => SegmentService::describe($r->rules ?? []))->wrap(),
                TextColumn::make('people')->label('People now')->alignEnd()
                    ->state(fn (Segment $r) => Cache::remember('mkt.segment.count.'.$r->id.'.'.$r->updated_at?->timestamp, 300, fn () => app(SegmentService::class)->count($r->rules ?? [])))
                    ->formatStateUsing(fn ($state) => number_format($state)),
                TextColumn::make('campaigns_count')->counts('campaigns')->label('Campaigns')->alignEnd(),
            ])
            ->recordActions([
                Action::make('people')->label('People')->icon('heroicon-o-list-bullet')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (Segment $record) => $record->name)
                    ->modalContent(function (Segment $record) {
                        $rows = app(SegmentService::class)->recipients($record->rules ?? []);
                        $types = ['lead' => 'Lead', 'person' => 'Customer contact', 'contact' => 'Customer', 'subscriber' => 'Newsletter'];
                        $html = '<p style="font-size:13px;color:#6b7280;margin-bottom:8px">'.number_format($rows->count()).' people'.($rows->count() > 200 ? ' (first 200 shown)' : '').'</p><table style="width:100%;font-size:13px;border-collapse:collapse">';
                        foreach ($rows->take(200) as $r) {
                            $html .= '<tr style="border-bottom:1px solid #eef1f6"><td style="padding:5px 4px">'.e($r['name'] ?: '—').'</td><td style="padding:5px 4px">'.e($r['email']).'</td><td style="padding:5px 4px">'.e($r['company'] ?? '').'</td><td style="padding:5px 4px;color:#6b7280">'.e($types[$r['type']] ?? $r['type']).'</td></tr>';
                        }

                        return new HtmlString($html.'</table>');
                    }),
                EditAction::make()->modalWidth('3xl')->fillForm(fn (Segment $record) => self::fill($record))
                    ->using(fn (Segment $record, array $data) => Acc::orHalt(fn () => app(SegmentService::class)->save($record, $data, Auth::user()))),
                DeleteAction::make()->visible(fn (Segment $record) => self::canDelete($record))
                    ->modalDescription('Campaigns already sent keep their results; drafts using it will need a new segment.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSegments::route('/')];
    }
}
