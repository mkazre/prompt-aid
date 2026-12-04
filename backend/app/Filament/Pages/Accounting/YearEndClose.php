<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\Bookkeeping;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Close a financial year: income & expenses roll into retained earnings and the year is locked. */
class YearEndClose extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static string|UnitEnum|null $navigationGroup = Acc::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Year-end close';

    protected static ?string $title = 'Year-end close';

    protected static ?string $slug = 'accounting/year-end';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.accounting.year-end';

    public static function canAccess(): bool
    {
        return Acc::can('manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function close(int $year): void
    {
        $this->run(fn () => app(Bookkeeping::class)->closeYear($year, Auth::user()), 'Year closed and locked');
    }

    public function reopen(int $year): void
    {
        $this->run(fn () => app(Bookkeeping::class)->reopenYear($year), 'Year reopened');
    }

    private function run(callable $fn, string $ok): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title('Not done')->body(collect($e->errors())->flatten()->first())->danger()->persistent()->send();
        }
    }

    protected function getViewData(): array
    {
        return ['years' => app(Bookkeeping::class)->years(), 'lock' => AccountingSetting::current()->lock_date];
    }
}
