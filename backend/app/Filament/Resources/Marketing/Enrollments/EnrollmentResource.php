<?php

namespace App\Filament\Resources\Marketing\Enrollments;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Marketing\Enrollments\Pages\ManageEnrollments;
use App\Models\Marketing\Enrollment;
use App\Models\Marketing\Sequence;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\SequenceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Marketing → Sequence enrolments: which leads are getting which follow-up emails. */
class EnrollmentResource extends Resource
{
    protected static ?string $model = Enrollment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Sequence enrolments';

    protected static ?string $modelLabel = 'enrolment';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'marketing/enrolments';

    public static function canViewAny(): bool
    {
        return Marketing::can('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['lead', 'sequence'])->withCount(['messages as opened_count' => fn ($q) => $q->whereNotNull('opened_at'), 'messages as clicked_count' => fn ($q) => $q->whereNotNull('clicked_at')]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('lead.name')->label('Lead')->weight('bold')->searchable(['name', 'company', 'email'])
                    ->formatStateUsing(fn ($state, Enrollment $r) => $r->lead?->label() ?? 'Deleted lead')->description(fn (Enrollment $r) => $r->lead?->email)
                    ->url(fn (Enrollment $r) => $r->lead ? LeadResource::getUrl('index', ['search' => $r->lead->reference]) : null),
                TextColumn::make('sequence.name')->label('Sequence'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Enrollment::STATUSES[$state] ?? $state)->color(fn ($state) => Enrollment::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Enrollment $r) => $r->stop_reason),
                TextColumn::make('steps_sent')->label('Emails sent')->alignEnd()
                    ->formatStateUsing(fn ($state, Enrollment $r) => $state.' of '.$r->sequence?->steps()->count()),
                TextColumn::make('engagement')->label('Opened / clicked')->state(fn (Enrollment $r) => $r->opened_count.' / '.$r->clicked_count)->alignEnd(),
                TextColumn::make('next_at')->label('Next email')->dateTime('j M, H:i')->placeholder('—'),
                TextColumn::make('created_at')->label('Joined')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('sequence_id')->label('Sequence')->options(fn () => Sequence::options(false)),
                SelectFilter::make('status')->options(Enrollment::STATUSES),
            ])
            ->recordActions([
                Action::make('stop')->label('Stop')->icon('heroicon-o-stop-circle')->color('danger')->visible(fn (Enrollment $record) => Marketing::can('manage') && $record->status === 'active')
                    ->schema([TextInput::make('reason')->label('Why')->default('They replied')->required()->maxLength(190)])
                    ->action(fn (Enrollment $record, array $data) => app(SequenceService::class)->stop($record, $data['reason'], Auth::user())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEnrollments::route('/')];
    }
}
