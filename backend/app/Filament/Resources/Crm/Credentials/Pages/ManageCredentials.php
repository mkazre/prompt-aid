<?php

namespace App\Filament\Resources\Crm\Credentials\Pages;

use App\Filament\Pages\Crm\CrmReportsPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Credentials\CredentialResource;
use App\Models\Crm\Credential;
use App\Services\Crm\CredentialService;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageCredentials extends ManageRecords
{
    protected static string $resource = CredentialResource::class;

    protected static ?string $title = 'Credentials';

    public function getSubheading(): ?string
    {
        return 'HPCSA, SAPC, BHF, indemnity and other documents customers must keep valid. Customers and their account manager are reminded at '
            .implode(', ', Credential::noticeDays()).' days before expiry, and again when it expires.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add credential')->icon('heroicon-o-plus')->modalWidth('2xl')->visible(fn () => Crm::can('manage'))
                ->schema(CredentialResource::credentialSchema())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(CredentialService::class)->save(new Credential, $data, Auth::user()), 'Credential added')),
            Action::make('compliance')->label('Compliance by customer')->icon('heroicon-o-chart-bar')->color('gray')
                ->url(fn () => CrmReportsPage::getUrl(['tab' => 'credentials'])),
        ];
    }
}
