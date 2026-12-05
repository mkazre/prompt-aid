<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Credentials\CredentialResource;
use App\Models\Crm\Credential;
use App\Services\Crm\CredentialService;
use App\Services\Crm\Crm;
use App\Services\Crm\PortalService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** The customer's registrations, licences and cover (credentialing). */
class CredentialsRelationManager extends RelationManager
{
    protected static string $relationship = 'credentials';

    protected static ?string $title = 'Credentials';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PortalService::ready() && Crm::can('view');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $c = $this->getOwnerRecord();
        $comp = app(CredentialService::class)->compliance($c);
        $desc = $comp['required'] ? 'Required for this kind of customer: '.collect($comp['items'])->map(fn ($i) => $i['short'].' ('.match ($i['state']) {
            'missing' => 'missing', 'expired' => 'expired', 'pending' => 'to check', 'expiring' => 'expiring', default => 'ok' }.')')->implode(', ').'.'
            : 'Set the customer\'s kind (segment) to see which documents it needs.';

        return $table->modifyQueryUsing(fn ($query) => $query->with(['uploader', 'reviewer']))
            ->description($desc)
            ->defaultSort('expires_on')
            ->columns(CredentialResource::columns(false))
            ->filters([TernaryFilter::make('history')->label('Replaced ones')->placeholder('Hide')->trueLabel('Only replaced')->falseLabel('Hide')->default(false)
                ->queries(true: fn ($q) => $q->whereNotNull('superseded_at'), false: fn ($q) => $q->whereNull('superseded_at'), blank: fn ($q) => $q)])
            ->headerActions([Action::make('add')->label('Add credential')->icon('heroicon-o-plus')->modalWidth('2xl')->visible(fn () => Crm::can('manage'))
                ->schema(CredentialResource::credentialSchema(false))
                ->action(fn (array $data) => Acc::orHalt(fn () => app(CredentialService::class)->save(new Credential, $data + ['contact_id' => $this->getOwnerRecord()->id], Auth::user()), 'Credential added'))])
            ->recordActions(CredentialResource::rowActions());
    }
}
