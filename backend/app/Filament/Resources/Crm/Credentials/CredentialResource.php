<?php

namespace App\Filament\Resources\Crm\Credentials;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Credentials\Pages\ManageCredentials;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Models\Accounting\Contact;
use App\Models\Crm\Credential;
use App\Services\Crm\CredentialService;
use App\Services\Crm\Crm;
use App\Services\Crm\PortalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Credentials: customers' registrations, licences and cover, with expiry tracking and portal uploads to check. */
class CredentialResource extends Resource
{
    protected static ?string $model = Credential::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Credentials';

    protected static ?string $modelLabel = 'credential';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'crm/credentials';

    public static function canViewAny(): bool
    {
        return PortalService::ready() && Crm::can('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! PortalService::ready()) {
            return null;
        }
        $n = Credential::query()->current()->where(fn ($q) => $q->where('status', 'pending')
            ->orWhere(fn ($q) => $q->where('status', 'verified')->whereNotNull('expires_on')->where('expires_on', '<', now()->toDateString())))
            ->whereHas('customer', fn ($q) => $q->where('is_active', true))->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'To check, or expired';
    }

    /** The add / edit form (also used on the customer's Credentials tab, where the customer is fixed). */
    public static function credentialSchema(bool $pickCustomer = true): array
    {
        return [Grid::make(2)->schema([
            Select::make('contact_id')->label('Customer')->visible($pickCustomer)->required($pickCustomer)->searchable()
                ->options(fn () => Contact::query()->whereIn('type', ['customer', 'both'])->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->columnSpanFull(),
            Select::make('type')->label('Document')->options(Credential::TYPES)->required()->native(false),
            TextInput::make('holder')->label('Whose (blank = the business)')->maxLength(120)->placeholder('e.g. Dr N. Dlamini'),
            TextInput::make('number')->label('Registration / policy number')->maxLength(80),
            TextInput::make('issuer')->label('Issued by')->maxLength(120)->placeholder('e.g. the indemnity insurer'),
            DatePicker::make('issued_on')->label('Issue date')->native(false)->maxDate(now()),
            DatePicker::make('expires_on')->label('Expiry date')->native(false)->helperText('Blank = does not expire. HPCSA / SAPC usually run to 31 March.'),
            FileUpload::make('file_path')->label('Certificate / letter')->disk(Credential::FILE_DISK)->directory('crm-credentials/staff')->visibility('private')
                ->storeFileNamesIn('original_name')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(CredentialService::FILE_MAX_KB)->columnSpanFull(),
            Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
        ])];
    }

    public static function fillFrom(Credential $c): array
    {
        return $c->only(['contact_id', 'type', 'holder', 'number', 'issuer', 'notes', 'file_path', 'original_name'])
            + ['issued_on' => $c->issued_on?->toDateString(), 'expires_on' => $c->expires_on?->toDateString()];
    }

    /** Row actions shared by this list and the customer's Credentials tab. */
    public static function rowActions(): array
    {
        $manage = fn () => Crm::can('manage');
        $svc = fn () => app(CredentialService::class);

        return [
            Action::make('verify')->label('Accept')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Credential $record) => $manage() && $record->status === 'pending')
                ->disabled(fn (Credential $record) => ! CredentialService::canVerify($record, Auth::user()))
                ->tooltip(fn (Credential $record) => $record->uploaded_by === Auth::id() ? 'You added or changed it: someone else must check it.' : null)
                ->modalHeading(fn (Credential $record) => 'Accept '.$record->shortLabel().'?')
                ->modalDescription('Check the document matches the details (number, name, dates) before you accept it. It then replaces the older one on file.')
                ->fillForm(fn (Credential $record) => self::fillFrom($record))
                ->schema([Grid::make(2)->schema([
                    TextInput::make('number')->label('Registration / policy number')->maxLength(80),
                    DatePicker::make('expires_on')->label('Expiry date')->native(false),
                    Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(255)->columnSpanFull(),
                ])])
                ->action(function (Credential $record, array $data) use ($svc) {
                    Acc::orHalt(function () use ($record, $data, $svc) {
                        $record->forceFill(['number' => $data['number'] ?: $record->number, 'expires_on' => $data['expires_on'] ?: null])->save();
                        $svc()->verify($record, Auth::user(), $data['note'] ?? null);
                    }, 'Accepted');
                }),
            Action::make('reject')->label('Reject')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Credential $record) => $manage() && $record->status === 'pending')
                ->schema([Textarea::make('reason')->label('Why? (the customer sees this)')->required()->rows(2)->maxLength(255)])
                ->action(fn (Credential $record, array $data) => Acc::orHalt(fn () => $svc()->reject($record, Auth::user(), $data['reason']), 'Rejected: the customer was told')),
            Action::make('file')->label('Open file')->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn (Credential $record) => (bool) $record->file_path)
                ->url(fn (Credential $record) => route('crm.credential.file', $record->id), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('2xl')->visible($manage)
                    ->fillForm(fn (Credential $record) => self::fillFrom($record))
                    ->schema(self::credentialSchema(false))
                    ->action(fn (Credential $record, array $data) => Acc::orHalt(fn () => $svc()->save($record, $data, Auth::user()), 'Saved')),
                Action::make('customer')->label('Open customer')->icon('heroicon-o-building-office-2')
                    ->url(fn (Credential $record) => CustomerResource::getUrl('edit', ['record' => $record->contact_id])),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->visible($manage)->requiresConfirmation()
                    ->modalDescription('Removes the record and its file. To record a renewal, add the new document instead: the old one is kept as history.')
                    ->action(fn (Credential $record) => Acc::orHalt(fn () => $svc()->delete($record, Auth::user()), 'Deleted')),
            ]),
        ];
    }

    /** Columns shared by this list and the customer's Credentials tab. */
    public static function columns(bool $withCustomer = true): array
    {
        return array_values(array_filter([
            $withCustomer ? TextColumn::make('customer.name')->label('Customer')->searchable()->sortable()->wrap()
                ->description(fn (Credential $r) => \App\Services\Crm\Crm::SEGMENTS[$r->customer?->segment] ?? null) : null,
            TextColumn::make('type')->label('Document')->formatStateUsing(fn ($state) => Credential::SHORT[$state] ?? $state)->weight('bold')
                ->description(fn (Credential $r) => $r->holder),
            TextColumn::make('number')->label('Number')->searchable()->placeholder('—')->copyable(),
            TextColumn::make('expires_on')->label('Expires')->date('j M Y')->sortable()->placeholder('No expiry'),
            TextColumn::make('state')->label('Status')->badge()
                ->state(fn (Credential $r) => $r->superseded_at ? 'Replaced' : $r->stateLabel())
                ->color(fn (Credential $r) => $r->superseded_at ? 'gray' : (Credential::STATE_COLORS[$r->state()] ?? 'gray'))
                ->description(fn (Credential $r) => $r->status === 'rejected' ? $r->review_note : ($r->status === 'pending' ? ($r->source === 'portal' ? 'uploaded in the portal by ' : 'added by ').$r->uploader?->name.($r->source === 'portal' ? '' : ' · needs a second check') : null)),
            TextColumn::make('reviewed_at')->label('Checked')->since()->placeholder('—')->toggleable(isToggledHiddenByDefault: true)
                ->description(fn (Credential $r) => $r->reviewer?->name),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'uploader', 'reviewer']))
            ->defaultSort('expires_on')
            ->columns(self::columns())
            ->filters([
                SelectFilter::make('status')->label('Show')->default('attention')->options([
                    'attention' => 'Needs attention (to check, expired, expiring)', 'pending' => 'Waiting for review', 'expired' => 'Expired',
                    'expiring' => 'Expiring soon', 'current' => 'All current', 'history' => 'Replaced (history)',
                ])->query(function (Builder $query, array $data) {
                    $warn = now()->addDays(Credential::warnDays())->toDateString();
                    $today = now()->toDateString();

                    return match ($data['value'] ?? null) {
                        'attention' => $query->whereNull('superseded_at')->where(fn ($q) => $q->where('status', 'pending')
                            ->orWhere(fn ($q) => $q->where('status', 'verified')->whereNotNull('expires_on')->where('expires_on', '<=', $warn))),
                        'pending' => $query->whereNull('superseded_at')->where('status', 'pending'),
                        'expired' => $query->whereNull('superseded_at')->where('status', 'verified')->where('expires_on', '<', $today),
                        'expiring' => $query->whereNull('superseded_at')->where('status', 'verified')->whereBetween('expires_on', [$today, $warn]),
                        'current' => $query->whereNull('superseded_at'),
                        'history' => $query->whereNotNull('superseded_at'),
                        default => $query,
                    };
                }),
                SelectFilter::make('type')->label('Document')->options(Credential::SHORT),
                SelectFilter::make('segment')->label('Kind of customer')->options(Crm::SEGMENTS)
                    ->query(fn (Builder $query, array $data) => ($data['value'] ?? null) ? $query->whereHas('customer', fn ($q) => $q->where('segment', $data['value'])) : $query),
            ])
            ->recordActions(self::rowActions())
            ->emptyStateHeading('Nothing needs attention')
            ->emptyStateDescription('Change "Show" above to see every credential on file.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCredentials::route('/')];
    }
}
