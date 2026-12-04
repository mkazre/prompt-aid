<?php

namespace App\Filament\Resources\Accounting\Recurring\Pages;

use App\Filament\Resources\Accounting\Recurring\RecurringDocumentResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Accounting\Planning;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageRecurringDocuments extends ManageRecords
{
    protected static string $resource = RecurringDocumentResource::class;

    public function getSubheading(): ?string
    {
        return 'Invoices and bills that repeat (rent, hosting, software, retainers). They are raised automatically on their day by the background job.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New recurring')->modalWidth('6xl'),
            Action::make('runNow')->label('Raise due ones now')->icon('heroicon-o-play')->color('gray')
                ->visible(fn () => Acc::can('post'))
                ->action(function () {
                    $n = app(Planning::class)->runRecurring();
                    Notification::make()->title($n ? "Raised $n document(s)" : 'Nothing was due')->success()->send();
                }),
        ];
    }
}
