<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Crm\Person;
use App\Services\Crm\Crm;
use App\Services\Crm\PortalService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** The people at the customer we deal with. */
class PeopleRelationManager extends RelationManager
{
    protected static string $relationship = 'people';

    protected static ?string $title = 'People';

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('first_name')->required()->maxLength(80),
            TextInput::make('last_name')->maxLength(80),
            TextInput::make('job_title')->label('Role')->maxLength(80)->placeholder('Owner, practice manager, finance…'),
            TextInput::make('email')->email()->maxLength(255),
            TextInput::make('phone')->tel()->maxLength(40),
            Grid::make(3)->schema([
                Toggle::make('is_primary')->label('Main contact'),
                Toggle::make('gets_invoices')->label('Gets invoices'),
                Toggle::make('gets_contracts')->label('Signs contracts'),
            ])->columnSpanFull(),
            Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
            Toggle::make('is_active')->label('Still there')->default(true),
        ])]);
    }

    public function table(Table $table): Table
    {
        $manage = Crm::can('manage');
        $onePrimary = function (Model $record) {
            if ($record->is_primary) {
                Person::query()->where('contact_id', $record->contact_id)->whereKeyNot($record->id)->update(['is_primary' => false]);
            }
        };

        return $table->recordTitleAttribute('first_name')
            ->columns([
                TextColumn::make('first_name')->label('Name')->weight('bold')->formatStateUsing(fn ($state, Person $r) => $r->name)
                    ->description(fn (Person $r) => $r->job_title)->searchable(['first_name', 'last_name']),
                TextColumn::make('email')->url(fn (Person $r) => $r->email ? 'mailto:'.$r->email : null)->placeholder('—'),
                TextColumn::make('phone')->url(fn (Person $r) => $r->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $r->phone) : null)->placeholder('—'),
                IconColumn::make('is_primary')->label('Main')->boolean(),
                IconColumn::make('gets_invoices')->label('Invoices')->boolean()->toggleable(),
                IconColumn::make('gets_contracts')->label('Contracts')->boolean()->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean()->toggleable(),
                TextColumn::make('portal')->label('Portal')->badge()->visible(PortalService::ready())
                    ->state(fn (Person $r) => match ($r->portalState()) { 'active' => 'Has access', 'invited' => 'Invited', default => '—' })
                    ->color(fn (Person $r) => match ($r->portalState()) { 'active' => 'success', 'invited' => 'info', default => 'gray' })
                    ->description(fn (Person $r) => $r->portal_last_seen_at ? 'last seen '.$r->portal_last_seen_at->diffForHumans()
                        : ($r->portalState() === 'invited' && $r->portal_token_expires_at?->isPast() ? 'invite expired' : null)),
            ])
            ->headerActions([CreateAction::make()->label('Add person')->visible($manage)->after($onePrimary)])
            ->recordActions([
                EditAction::make()->visible($manage)->after($onePrimary),
                ActionGroup::make([
                    Action::make('portalInvite')->icon('heroicon-o-envelope')->visible(fn (Person $record) => $manage && PortalService::enabled() && $record->is_active)
                        ->label(fn (Person $record) => match ($record->portalState()) { 'active' => 'Email portal link again', 'invited' => 'Send invite again', default => 'Give portal access' })
                        ->modalHeading(fn (Person $record) => 'Business portal for '.$record->name)
                        ->modalDescription(fn (Person $record) => new HtmlString(e($record->name).' will see this customer\'s proposals, contracts, projects, registrations and support tickets'
                            .($record->seesFinance() ? ', and its <b>invoices and statement</b> (main contact / gets invoices)' : ' (not invoices: tick "Gets invoices" for that)').'. '
                            .'If '.e($record->email ?: 'their email').' already has a Prompt Aid login it is linked; otherwise they get a link to choose a password.'))
                        ->schema([Textarea::make('message')->label('Personal message (optional)')->rows(3)->maxLength(2000)])
                        ->action(function (Person $record, array $data) {
                            $r = Acc::orHalt(fn () => app(PortalService::class)->invite($record, Auth::user(), $data['message'] ?? null));
                            if (! $r) {
                                return;
                            }
                            $n = Notification::make()->success()->title($r['emailed'] ? 'Portal access given: email sent to '.$record->email : 'Portal access given')
                                ->body(($r['emailed'] ? '' : 'Email is not set up, so share this link with them yourself: ').$r['url']);
                            ($r['emailed'] ? $n : $n->persistent())->send();
                        }),
                    Action::make('portalRevoke')->label('Remove portal access')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (Person $record) => $manage && $record->portal_enabled)
                        ->requiresConfirmation()->modalDescription('They can no longer open this customer in the business portal. Their website login itself is not deleted.')
                        ->action(fn (Person $record) => Acc::orHalt(fn () => app(PortalService::class)->revoke($record, Auth::user()), 'Portal access removed')),
                    DeleteAction::make()->visible($manage),
                ]),
            ]);
    }
}
