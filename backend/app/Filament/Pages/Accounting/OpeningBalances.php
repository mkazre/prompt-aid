<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\Bookkeeping;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Take-on balances from a previous accounting system (bank, assets, loans, VAT, equity…). */
class OpeningBalances extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static string|UnitEnum|null $navigationGroup = Acc::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Opening balances';

    protected static ?string $title = 'Opening balances';

    protected static ?string $slug = 'accounting/opening-balances';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.accounting.opening-balances';

    public string $date = '';

    /** @var array<int, array{debit:?string, credit:?string}> */
    public array $rows = [];

    public static function canAccess(): bool
    {
        return Acc::can('manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $entry = app(Bookkeeping::class)->openingEntry();
        $this->date = $entry?->date->toDateString() ?? AccountingSetting::current()->yearStart(now())->subDay()->toDateString();
        foreach ($this->accounts() as $a) {
            $this->rows[$a->id] = ['debit' => null, 'credit' => null];
        }
        foreach ($entry?->lines ?? [] as $l) {
            if (isset($this->rows[$l->account_id])) {
                $this->rows[$l->account_id] = ['debit' => $l->debit > 0 ? (string) $l->debit : null, 'credit' => $l->credit > 0 ? (string) $l->credit : null];
            }
        }
    }

    protected function accounts()
    {
        return Account::query()->whereIn('type', ['asset', 'liability', 'equity'])->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['ar', 'ap', 'opening_balance']))
            ->orderBy('code')->get();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            $rows = collect($this->rows)->map(fn ($r, $id) => ['account_id' => (int) $id, 'debit' => (float) ($r['debit'] ?? 0), 'credit' => (float) ($r['credit'] ?? 0)])->values()->all();
            $entry = app(Bookkeeping::class)->saveOpeningBalances($this->date, $rows, Auth::user());
            Notification::make()->title($entry ? 'Opening balances posted ('.$entry->number.')' : 'Opening balances cleared')->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first())->danger()->persistent()->send();
        }
    }

    protected function getViewData(): array
    {
        $dr = collect($this->rows)->sum(fn ($r) => (float) ($r['debit'] ?? 0));
        $cr = collect($this->rows)->sum(fn ($r) => (float) ($r['credit'] ?? 0));

        return [
            'accounts' => $this->accounts()->groupBy('type'),
            'totalDebit' => round($dr, 2), 'totalCredit' => round($cr, 2), 'difference' => round($dr - $cr, 2),
            'entry' => app(Bookkeeping::class)->openingEntry(),
        ];
    }
}
