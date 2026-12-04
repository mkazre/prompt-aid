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

    /** Tab buttons (Livewire $set on the page's "tab" property), with optional count bubbles. */
    public static function tabsHtml(array $tabs, string $active, array $counts = [], string $extra = ''): string
    {
        $btn = 'display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:999px;font-weight:700;font-size:13px;cursor:pointer;border:1px solid rgba(127,127,127,.25)';
        $html = '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">';
        foreach ($tabs as $t => $label) {
            $on = $active === $t;
            $html .= '<button type="button" wire:click="$set(\'tab\', \''.e($t).'\')" style="'.$btn.';'.($on ? 'background:#D0211C;color:#fff;border-color:#D0211C' : '').'">'.e($label)
                .(($counts[$t] ?? 0) > 0 ? ' <span style="background:'.($on ? '#fff;color:#D0211C' : '#F2C200;color:#101012').';border-radius:999px;padding:0 7px;font-size:12px">'.$counts[$t].'</span>' : '').'</button>';
        }

        return $html.$extra.'</div>';
    }

    /** Optional HTML above the table. */
    public function intro(): ?Htmlable
    {
        return null;
    }
}
