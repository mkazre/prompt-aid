<?php

namespace App\Filament\Resources\Sales\Payouts\Pages;

use App\Filament\Resources\Sales\Payouts\PayoutResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayouts extends ManageRecords
{
    protected static string $resource = PayoutResource::class;

    public function getSubheading(): ?string
    {
        return 'Staff commission goes into the next draft payroll as "Commission"; agents get an approved supplier bill to pay from Accounting. Create payouts from Commissions → Pay commission.';
    }
}
