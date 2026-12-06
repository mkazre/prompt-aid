<?php

namespace App\Filament\Resources\Sales\Opportunities\Pages;

use App\Filament\Pages\Sales\PipelineBoardPage;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Opportunity;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListOpportunities extends ListRecords
{
    protected static string $resource = OpportunityResource::class;

    public function getSubheading(): ?string
    {
        return Sales::can('manage') ? 'Every deal in the team. Weighted = amount × probability.' : 'Your deals. Weighted = amount × probability.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('board')->label('Pipeline board')->icon('heroicon-o-view-columns')->color('gray')->url(fn () => PipelineBoardPage::getUrl()),
            CreateAction::make()->label('New opportunity'),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (callable $q) => $q(Sales::visible(Opportunity::query()))->count() ?: null;
        $open = fn (Builder $query) => $query->where('status', 'open');
        $month = fn (Builder $query) => $query->where('status', 'open')->whereBetween('close_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        $tabs = ['open' => Tab::make('Open')->modifyQueryUsing($open)->badge($count($open))];
        if (Sales::can('manage')) {
            $mine = fn (Builder $query) => $query->where('status', 'open')->where('owner_id', Auth::id());
            $tabs['mine'] = Tab::make('My open')->modifyQueryUsing($mine)->badge($count($mine));
        }

        return $tabs + [
            'month' => Tab::make('Closing this month')->modifyQueryUsing($month)->badge($count($month)),
            'won' => Tab::make('Won')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'won')),
            'lost' => Tab::make('Lost')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'lost')),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'open';
    }
}
