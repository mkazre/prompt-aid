<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Support\TalentActions;
use App\Models\Hr\Goal;
use App\Models\Hr\Review;
use BackedEnum;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/** My workspace → Goals & reviews: my goals (update progress), my reviews (self-assessment, acknowledge). */
class MyPerformance extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationLabel = 'Goals & reviews';

    protected static ?string $title = 'My goals & reviews';

    protected static ?string $slug = 'me/performance';

    protected static ?int $navigationSort = -60;

    #[Url]
    public string $tab = 'reviews';

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }
        $n = self::todo();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Reviews waiting for me: self-assessments to do and completed reviews to acknowledge. */
    public static function todo(): int
    {
        $e = \App\Services\Hr\EssAccess::employee();

        return $e ? Review::query()->where('employee_id', $e->id)->whereHas('cycle', fn ($query) => $query->where('status', '!=', 'closed'))
            ->where(fn ($query) => $query->where('status', 'self')->orWhere(fn ($q2) => $q2->where('status', 'completed')->whereNull('acknowledged_at')))->count() : 0;
    }

    public function mount(): void
    {
        parent::mount();
        if (! in_array($this->tab, ['reviews', 'goals'], true)) {
            $this->tab = 'reviews';
        }
    }

    public function updatedTab(): void
    {
        $this->resetTable();
    }

    public function intro(): ?Htmlable
    {
        return new HtmlString(self::tabsHtml(['reviews' => 'My reviews', 'goals' => 'My goals'], $this->tab, ['reviews' => self::todo()]));
    }

    public function table(Table $table): Table
    {
        $me = $this->me()->id;
        if ($this->tab === 'goals') {
            return $table->query(fn () => Goal::query()->where('employee_id', $me)->with('cycle'))
                ->defaultSort('created_at', 'desc')
                ->columns(TalentActions::goalColumns(false))
                ->recordActions(TalentActions::goalActions())
                ->emptyStateHeading('No goals yet')->emptyStateDescription('Your manager sets your goals with you.');
        }

        return $table->query(fn () => Review::query()->where('employee_id', $me)->with(['cycle', 'reviewer']))
            ->defaultSort('created_at', 'desc')
            ->columns(TalentActions::reviewColumns(false))
            ->recordActions(TalentActions::reviewActions('self'))
            ->emptyStateHeading('No reviews yet');
    }
}
