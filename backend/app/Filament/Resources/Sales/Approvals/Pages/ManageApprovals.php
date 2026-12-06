<?php

namespace App\Filament\Resources\Sales\Approvals\Pages;

use App\Filament\Resources\Sales\Approvals\ApprovalResource;
use App\Models\Sales\Approval;
use App\Services\Sales\Sales;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageApprovals extends ManageRecords
{
    protected static string $resource = ApprovalResource::class;

    public function getSubheading(): ?string
    {
        return 'Reps give up to '.rtrim(rtrim(number_format(Sales::repLimit(), 2), '0'), '.').'% without asking (or the limit on the price book). '
            .'Managers approve up to '.rtrim(rtrim(number_format(Sales::managerLimit(), 2), '0'), '.').'%; anything bigger goes to a sales admin. Change the limits in Sales setup → Settings.';
    }

    public function getTabs(): array
    {
        $n = ApprovalResource::forMe(Approval::query())->count();

        return [
            'mine' => Tab::make('Waiting for me')->modifyQueryUsing(fn (Builder $query) => ApprovalResource::forMe($query))->badge($n ?: null),
            'pending' => Tab::make('All waiting')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),
            'decided' => Tab::make('Decided')->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', 'pending')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'mine';
    }
}
