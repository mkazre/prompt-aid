<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;

/** Department / project / service line a transaction belongs to (P&L by cost centre). */
class CostCentre extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_cost_centres';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function options(bool $activeOnly = true): array
    {
        return static::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('code')->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name])->all();
    }
}
