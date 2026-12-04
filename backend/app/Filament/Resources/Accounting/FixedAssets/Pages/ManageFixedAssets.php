<?php

namespace App\Filament\Resources\Accounting\FixedAssets\Pages;

use App\Filament\Resources\Accounting\FixedAssets\FixedAssetResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AssetDepreciation;
use App\Models\Accounting\FixedAsset;
use App\Services\Accounting\AssetService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageFixedAssets extends ManageRecords
{
    protected static string $resource = FixedAssetResource::class;

    public function getSubheading(): ?string
    {
        $last = AssetDepreciation::query()->max('period');

        return 'Computers, vehicles, furniture, medical equipment and capitalised software. '
            .($last ? 'Depreciation posted up to '.\Carbon\Carbon::parse($last.'-01')->format('F Y').'.' : 'No depreciation posted yet.');
    }

    protected function getHeaderActions(): array
    {
        $months = collect(range(0, 23))->mapWithKeys(fn ($i) => [now()->startOfMonth()->subMonths($i)->format('Y-m') => now()->startOfMonth()->subMonths($i)->format('F Y')])->all();

        return [
            CreateAction::make()->label('Add asset')->modalWidth('5xl')
                ->using(fn (array $data) => Acc::orHalt(fn () => app(AssetService::class)->save(new FixedAsset, $data + [
                    'depreciation_start' => ($data['depreciation_start'] ?? null) ?: $data['purchase_date']], Auth::user())))
                ->successNotificationTitle('Asset added'),
            Action::make('depreciate')->label('Run depreciation')->icon('heroicon-o-calculator')->color('success')
                ->visible(fn () => Acc::can('post'))
                ->fillForm(['period' => now()->startOfMonth()->subMonth()->format('Y-m')])
                ->schema([Select::make('period')->label('Post depreciation up to and including')->options($months)->required()])
                ->modalDescription('Posts one journal per month for all assets (Dr Depreciation / Cr Accumulated depreciation) for every month not posted yet. Locked months are skipped.')
                ->action(fn (array $data) => Acc::orHalt(function () use ($data) {
                    $r = app(AssetService::class)->run($data['period'], Auth::user());
                    \Filament\Notifications\Notification::make()->title($r['months'] ? 'Depreciation posted' : 'Nothing to post')
                        ->body($r['months'] ? $r['months'].' month(s), total '.Acc::money($r['total']).'.' : 'Everything is already up to date.')->success()->send();
                })),
            Action::make('undo')->label('Undo last month')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => Acc::can('post') && AssetDepreciation::query()->exists())
                ->requiresConfirmation()->modalDescription('Voids the most recent month of depreciation for all assets.')
                ->action(fn () => Acc::attempt(fn () => app(AssetService::class)->undoLast(), 'Last month undone')),
        ];
    }
}
