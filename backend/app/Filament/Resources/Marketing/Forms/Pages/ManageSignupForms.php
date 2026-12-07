<?php

namespace App\Filament\Resources\Marketing\Forms\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Forms\SignupFormResource;
use App\Models\Marketing\SignupForm;
use App\Services\Marketing\FormService;
use App\Services\Marketing\Marketing;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageSignupForms extends ManageRecords
{
    protected static string $resource = SignupFormResource::class;

    public function getSubheading(): ?string
    {
        return 'Share the link in ads, emails and QR codes. Each new business becomes a lead (with POPIA consent); a business we already know gets a note instead of a second record.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New form')->modalWidth('3xl')->visible(fn () => Marketing::can('manage'))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(FormService::class)->save(new SignupForm, $data, Auth::user()))),
        ];
    }
}
