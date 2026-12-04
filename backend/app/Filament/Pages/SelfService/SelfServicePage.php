<?php

namespace App\Filament\Pages\SelfService;

use App\Models\Accounting\Employee;
use App\Services\Hr\EssAccess;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/** Base for My workspace pages: only for a signed-in user whose login is linked to an employee record. */
abstract class SelfServicePage extends Page
{
    public const GROUP = 'My workspace';

    protected static string|UnitEnum|null $navigationGroup = self::GROUP;

    protected string $view = 'filament.pages.self-service.table';

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return $u && $u->status === 'active' && EssAccess::employee($u) !== null;
    }

    public function me(): Employee
    {
        $e = EssAccess::employee();
        abort_unless($e, 403);

        return $e;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** Optional HTML above the table. */
    public function intro(): ?Htmlable
    {
        return null;
    }
}
