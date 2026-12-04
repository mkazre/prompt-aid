<?php

namespace App\Filament\Resources\Accounting\Payments\Pages;

use App\Filament\Resources\Accounting\Payments\PaymentResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    public function getSubheading(): ?string
    {
        return 'Money in and out of the bank, petty cash and the payment gateway: paying bills, receiving invoice payments, or coding straight to an account (bank charges, rent, PAYE to SARS, salaries, transfers between accounts).';
    }

    protected function getHeaderActions(): array
    {
        return [PaymentResource::createAction()];
    }
}
