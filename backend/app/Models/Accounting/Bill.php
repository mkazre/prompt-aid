<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    use \App\Concerns\Auditable;
    use AccountingDocument;

    protected $table = 'acc_bills';

    protected $guarded = ['id'];

    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class)->orderBy('position');
    }
}
