<?php

namespace App\Filament\Resources\Marketing\Forms;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Forms\Pages\ManageSignupForms;
use App\Models\Crm\Lead;
use App\Models\Marketing\Campaign;
use App\Models\Marketing\Sequence;
use App\Models\Marketing\SignupForm;
use App\Services\Crm\Crm;
use App\Services\Marketing\FormService;
use App\Services\Marketing\Marketing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Marketing → Sign-up forms: website forms at /join/{slug} that create leads for a campaign. */
class SignupFormResource extends Resource
{
    protected static ?string $model = SignupForm::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Sign-up forms';

    protected static ?string $modelLabel = 'sign-up form';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'marketing/forms';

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
        return Marketing::can('manage') && (int) $record->submissions === 0;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('title')->label('Heading')->required()->maxLength(120)->placeholder('e.g. Get your practice on Prompt Aid'),
                TextInput::make('slug')->label('Web address')->prefix(url('/join').'/')->maxLength(60)->alphaDash()
                    ->helperText('Leave empty to make one from the heading.'),
                Textarea::make('intro')->label('Introduction')->rows(3)->columnSpanFull(),
                CheckboxList::make('fields')->label('Also ask for')->options(SignupForm::FIELDS)->columns(3)->columnSpanFull()
                    ->default(['phone', 'segment'])->helperText('Name, business name and email are always asked, with the POPIA consent box.'),
                Select::make('default_segment')->label('Type of business (if not asked)')->options(Crm::SEGMENTS),
                TextInput::make('button_label')->label('Button')->maxLength(40)->default('Send'),
                Textarea::make('thank_you')->label('Thank-you message')->rows(2)->columnSpanFull()->placeholder('We have your details and someone from our team will be in touch soon.'),
            ]),
            Section::make('What happens next')->columns(2)->schema([
                Select::make('campaign_id')->label('Count leads under campaign')->options(fn () => Campaign::options())->searchable()->placeholder('None'),
                Select::make('sequence_id')->label('Start email sequence')->options(fn () => Sequence::options())->placeholder('None'),
                Select::make('assigned_to')->label('Give new leads to')->options(fn () => Crm::staffOptions())->searchable()->placeholder('Nobody: tell the CRM team'),
                Toggle::make('is_active')->label('Open')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->weight('bold')->searchable()->description(fn (SignupForm $r) => '/join/'.$r->slug),
                TextColumn::make('campaign.name')->label('Campaign')->placeholder('—'),
                TextColumn::make('views')->label('Visitors')->alignEnd(),
                TextColumn::make('submissions')->label('Sent in')->alignEnd()
                    ->description(fn (SignupForm $r) => $r->views ? round($r->submissions / $r->views * 100).'%' : null),
                TextColumn::make('leads')->label('New leads')->alignEnd()
                    ->state(fn (SignupForm $r) => Lead::query()->where('origin_type', 'form')->where('origin_id', $r->id)->count()),
                IconColumn::make('is_active')->boolean()->label('Open'),
            ])
            ->recordActions([
                Action::make('open')->label('Open page')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->url(fn (SignupForm $r) => $r->url(), shouldOpenInNewTab: true),
                ActionGroup::make([
                    EditAction::make()->modalWidth('3xl')->using(fn (SignupForm $record, array $data) => Acc::orHalt(fn () => app(FormService::class)->save($record, $data, Auth::user()))),
                    DeleteAction::make()->visible(fn (SignupForm $record) => self::canDelete($record))->modalDescription('Forms that have been sent in can only be closed, not deleted.'),
                ])->label('More')->button()->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSignupForms::route('/')];
    }
}
