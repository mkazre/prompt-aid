<?php

namespace App\Filament\Resources\Sales\Targets\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Targets\TargetResource;
use App\Models\Sales\Territory;
use App\Services\Sales\Sales;
use App\Services\Sales\TargetService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;

class ManageTargets extends ManageRecords
{
    protected static string $resource = TargetResource::class;

    public function getSubheading(): ?string
    {
        return Sales::can('manage')
            ? 'Monthly targets: value won (excl. VAT), and optionally deals and field visits. Setting a month again updates it.'
            : 'Your monthly targets and the team\'s, and how far along you are.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('year')->label('Set a whole year')->icon('heroicon-o-calendar')->color('gray')->visible(fn () => Sales::can('manage'))->modalWidth('2xl')
                ->schema([Grid::make(2)->schema([
                    Select::make('year')->options(fn () => collect(range(now()->year, now()->year + 2))->mapWithKeys(fn ($y) => [$y => $y])->all())->default(now()->year)->required(),
                    Select::make('user_id')->label('Who')->options(fn () => Sales::repOptions())->searchable()->placeholder('Whole team'),
                    Select::make('territory_id')->label('Territory')->options(fn () => Territory::options())->placeholder('All territories'),
                    TextInput::make('amount')->label('Each month (excl. VAT)')->numeric()->prefix('R')->minValue(0)->required(),
                    TextInput::make('deals')->label('Deals each month')->numeric()->integer()->minValue(0),
                    TextInput::make('visits')->label('Visits each month')->numeric()->integer()->minValue(0),
                ])])
                ->action(function (array $data) {
                    Acc::orHalt(fn () => app(TargetService::class)->setYear($data, (int) $data['year'], Auth::user()));
                    Notification::make()->title('Targets set for '.$data['year'])->success()->send();
                }),
            CreateAction::make()->label('New target')->modalWidth('2xl')->visible(fn () => Sales::can('manage'))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(TargetService::class)->set($data, Auth::user()))),
        ];
    }
}
