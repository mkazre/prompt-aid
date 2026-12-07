<?php

namespace App\Filament\Resources\Marketing\Suppressions\Pages;

use App\Filament\Resources\Marketing\Suppressions\SuppressionResource;
use App\Models\Marketing\Suppression;
use App\Services\Marketing\Marketing;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageSuppressions extends ManageRecords
{
    protected static string $resource = SuppressionResource::class;

    public function getSubheading(): ?string
    {
        return 'Nobody here gets marketing emails (campaigns or sequences). People who unsubscribed come off the list only if they sign up again themselves.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add addresses')->icon('heroicon-o-plus')->visible(fn () => Marketing::can('manage'))
                ->modalDescription('For example someone who asked by phone not to be emailed, or an address that bounces.')
                ->schema([Textarea::make('emails')->label('Email addresses')->rows(5)->required()->helperText('One per line, or separated by commas.')])
                ->action(function (array $data) {
                    $emails = collect(preg_split('/[\s,;]+/', (string) $data['emails']))->map(fn ($e) => strtolower(trim($e)))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique();
                    $emails->each(fn ($e) => Suppression::add($e, 'manual', 'Added by '.Auth::user()?->name, Auth::id()));
                    Notification::make()->success()->title($emails->count().' address(es) on the list')->send();
                }),
        ];
    }
}
