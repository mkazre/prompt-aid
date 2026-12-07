<?php

namespace App\Filament\Resources\Marketing\Sequences;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Campaigns\CampaignResource;
use App\Filament\Resources\Marketing\Enrollments\EnrollmentResource;
use App\Filament\Resources\Marketing\Sequences\Pages\ManageSequences;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Marketing\Campaign;
use App\Models\Marketing\Sequence;
use App\Services\Crm\Crm;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\SequenceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Marketing → Email sequences: automatic follow-up emails for leads. */
class SequenceResource extends Resource
{
    protected static ?string $model = Sequence::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Email sequences';

    protected static ?string $modelLabel = 'email sequence';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'marketing/sequences';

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
        return Marketing::can('manage') && ! $record->enrollments()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. New practice leads'),
                TextInput::make('description')->maxLength(255),
                Select::make('trigger')->label('Who gets it')->options(Sequence::TRIGGERS)->default('manual')->required()->live(),
                Select::make('campaign_id')->label('Count results under campaign')->options(fn () => Campaign::options())->searchable()->placeholder('None')
                    ->helperText('Optional: links in these emails are tagged with that campaign.'),
                Select::make('trigger_segments')->label('Only these types of business')->multiple()->options(Crm::SEGMENTS)
                    ->visible(fn (Get $get) => $get('trigger') === 'new_lead')->helperText('Leave empty for all.'),
                Select::make('trigger_source_ids')->label('Only from these sources')->multiple()->options(fn () => LeadSource::options())
                    ->visible(fn (Get $get) => $get('trigger') === 'new_lead')->helperText('Leave empty for all.'),
                Toggle::make('is_active')->label('On')->default(true)->inline(false)
                    ->helperText('Switched off: nobody new joins and waiting emails pause until it is on again.'),
            ]),
            Section::make('Emails')->description('Each lead gets these in order. It stops as soon as someone on the team logs a call, meeting, email or visit with them, or they become a customer, are marked lost or junk, or unsubscribe. '.CampaignResource::mergeHelp())
                ->schema([
                    Repeater::make('steps')->hiddenLabel()->minItems(1)->maxItems(SequenceService::MAX_STEPS)->reorderable()->collapsible()
                        ->itemLabel(fn (array $state) => ($state['subject'] ?? '') ?: 'Email')
                        ->addActionLabel('Add an email')
                        ->schema([
                            Grid::make(4)->schema([
                                TextInput::make('delay_days')->label('Wait (days)')->numeric()->integer()->minValue(0)->maxValue(365)->default(2)->required()
                                    ->helperText('After the previous email (the first: after joining; 0 = straight away).'),
                                TextInput::make('subject')->required()->maxLength(190)->columnSpan(3),
                            ]),
                            CampaignResource::editor('body')->label('Email')->required(),
                        ]),
                ]),
        ]);
    }

    public static function fill(Sequence $s): array
    {
        return ['name' => $s->name, 'description' => $s->description, 'trigger' => $s->trigger, 'campaign_id' => $s->campaign_id, 'is_active' => $s->is_active,
            'trigger_segments' => $s->trigger_rules['segments'] ?? [], 'trigger_source_ids' => array_map('strval', $s->trigger_rules['source_ids'] ?? []),
            'steps' => $s->steps->map(fn ($x) => ['delay_days' => $x->delay_days, 'subject' => $x->subject, 'body' => $x->body])->all()];
    }

    /** Open leads that could join a sequence now. */
    public static function leadOptions(): array
    {
        return Lead::query()->open()->whereNotNull('email')->where('email', '!=', '')->whereNotNull('consent_at')
            ->orderByDesc('id')->limit(500)->get()->mapWithKeys(fn (Lead $l) => [$l->id => $l->reference.' · '.$l->label()])->all();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->withCount(['steps',
            'enrollments as active_count' => fn ($q) => $q->where('status', 'active')]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()
                    ->description(fn (Sequence $r) => Sequence::TRIGGERS[$r->trigger].' · '.$r->steps_count.' email(s)'),
                TextColumn::make('active_count')->label('Running')->alignEnd(),
                TextColumn::make('results')->label('Results')->state(function (Sequence $r) {
                    $s = SequenceService::stats($r);

                    return $s['sent'].' sent · '.($s['open_rate'] ?? 0).'% opened · '.($s['click_rate'] ?? 0).'% clicked · '.$s['converted'].' became customers';
                })->wrap(),
                IconColumn::make('is_active')->boolean()->label('On'),
            ])
            ->recordActions([
                Action::make('add')->label('Add leads')->icon('heroicon-o-user-plus')->visible(fn (Sequence $record) => Marketing::can('manage') && $record->is_active)
                    ->modalDescription('Only open leads with an email who agreed to be contacted can join, one sequence at a time.')
                    ->schema([Select::make('lead_ids')->label('Leads')->multiple()->searchable()->options(fn () => self::leadOptions())->required()])
                    ->action(function (Sequence $record, array $data) {
                        [$added, $skipped] = app(SequenceService::class)->enrollMany($record, Lead::query()->whereIn('id', $data['lead_ids'])->get(), Auth::user());
                        $n = Notification::make()->title($added.' lead(s) added')->success();
                        if ($skipped) {
                            $n->warning()->body('Not added: '.implode(' ', array_slice($skipped, 0, 5)))->persistent();
                        }
                        $n->send();
                    }),
                ActionGroup::make([
                    EditAction::make()->modalWidth('4xl')->fillForm(fn (Sequence $record) => self::fill($record))
                        ->using(fn (Sequence $record, array $data) => Acc::orHalt(fn () => app(SequenceService::class)->save($record, $data, Auth::user()))),
                    Action::make('enrolments')->label('Who is in it')->icon('heroicon-o-list-bullet')
                        ->url(fn (Sequence $record) => EnrollmentResource::getUrl('index', ['filters' => ['sequence_id' => ['value' => $record->id]]])),
                    Action::make('toggle')->label(fn (Sequence $record) => $record->is_active ? 'Switch off' : 'Switch on')->icon('heroicon-o-power')
                        ->visible(fn () => Marketing::can('manage'))->requiresConfirmation()
                        ->action(fn (Sequence $record) => $record->update(['is_active' => ! $record->is_active])),
                    DeleteAction::make()->visible(fn (Sequence $record) => self::canDelete($record)),
                ])->label('More')->button()->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSequences::route('/')];
    }
}
