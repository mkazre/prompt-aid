<?php

namespace App\Filament\Resources\Accounting\Journals\Pages;

use App\Filament\Resources\Accounting\Journals\JournalResource;
use Filament\Resources\Pages\ManageRecords;

class ManageJournals extends ManageRecords
{
    protected static string $resource = JournalResource::class;

    public function getSubheading(): ?string
    {
        return 'Every posting in the books. Use a manual journal for opening balances, accruals, depreciation and corrections; documents, payments, payroll and marketplace postings are made automatically and are changed at their source.';
    }

    protected function getHeaderActions(): array
    {
        return [JournalResource::createAction()];
    }
}
