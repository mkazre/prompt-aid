<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;

class TaxRate extends Model
{
    protected $table = 'acc_tax_rates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate' => 'float', 'is_default' => 'boolean'];
    }

    public static function options(): array
    {
        return static::query()->orderByDesc('rate')->orderBy('id')->pluck('name', 'id')->all();
    }

    /** The rate new lines start with: standard rate when VAT registered, otherwise "No VAT". */
    public static function defaultId(): ?int
    {
        $code = AccountingSetting::current()->vat_registered ? 'STD' : 'NONE';
        $id = static::query()->where('code', $code)->value('id');

        return $id ? (int) $id : null;
    }
}
