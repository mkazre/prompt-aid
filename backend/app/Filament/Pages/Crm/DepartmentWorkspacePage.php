<?php

namespace App\Filament\Pages\Crm;

use App\Models\Crm\Department;
use App\Services\Crm\Crm;
use App\Services\Crm\DepartmentService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → CRM → Departments: one workspace per department (its pipeline, tasks, escalations, officers and onboarding queue). */
class DepartmentWorkspacePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Departments';

    protected static ?string $title = 'Departments';

    protected static ?string $slug = 'crm/departments';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.crm.departments';

    #[Url]
    public ?int $dept = null;

    public static function canAccess(): bool
    {
        if (! DepartmentService::ready() || ! Crm::can('view')) {
            return false;
        }
        $u = Auth::user();

        return DepartmentService::seesAll($u) || DepartmentService::idsFor($u) !== [];
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $ids = DepartmentService::visibleTo(Auth::user())->pluck('id')->all();
        if (! $this->dept || ! in_array($this->dept, $ids, true)) {
            // Your own department first, otherwise the first one.
            $mine = array_values(array_intersect(DepartmentService::idsFor(Auth::user()), $ids));
            $this->dept = $mine[0] ?? ($ids[0] ?? null);
        }
    }

    public function getTitle(): string
    {
        return $this->current()?->name ?? 'Departments';
    }

    public function getSubheading(): ?string
    {
        return $this->current()?->description;
    }

    public function current(): ?Department
    {
        static $cache = [];
        if (! $this->dept) {
            return null;
        }
        $d = $cache[$this->dept] ??= Department::query()->with(['head', 'members'])->find($this->dept);

        return $d && DepartmentService::canSee($d, Auth::user()) ? $d : null;
    }

    protected function getViewData(): array
    {
        $d = $this->current();

        return [
            'all' => DepartmentService::visibleTo(Auth::user()),
            'd' => $d,
            'w' => $d ? app(DepartmentService::class)->workspace($d) : null,
        ];
    }
}
