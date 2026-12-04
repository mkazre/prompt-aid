<?php

namespace App\Filament\Resources\Accounting\Accounts\Pages;

use App\Filament\Resources\Accounting\Accounts\AccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAccounts extends ManageRecords
{
    protected static string $resource = AccountResource::class;

    public function getSubheading(): ?string
    {
        return 'Prompt Aid\'s chart of accounts. Accounts marked "used by automatic postings" receive marketplace sales, payouts, payroll and VAT; they can be renamed but not archived.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New account')];
    }
}
