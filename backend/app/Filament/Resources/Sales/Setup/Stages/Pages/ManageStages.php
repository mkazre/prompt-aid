<?php

namespace App\Filament\Resources\Sales\Setup\Stages\Pages;

use App\Filament\Resources\Sales\Setup\Stages\StageResource;
use App\Models\Sales\Stage;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStages extends ManageRecords
{
    protected static string $resource = StageResource::class;

    public function getSubheading(): ?string
    {
        return 'The columns of the pipeline, left to right. "Closed won" and "Closed lost" always come last and can\'t be removed. Changing a probability affects deals moved here from now on.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New stage')->modalWidth('3xl')
            ->mutateDataUsing(fn (array $data) => $data + ['is_won' => false, 'is_lost' => false])
            ->after(fn () => self::keepClosedLast())];
    }

    /** Won and lost stay after every open stage. */
    public static function keepClosedLast(): void
    {
        $max = (int) Stage::query()->where('is_won', false)->where('is_lost', false)->max('sort');
        Stage::query()->where('is_won', true)->where('sort', '<=', $max)->update(['sort' => $max + 10]);
        Stage::query()->where('is_lost', true)->where('sort', '<=', $max + 10)->update(['sort' => $max + 20]);
    }
}
