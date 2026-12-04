<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A quote (to a customer) or purchase order (to a supplier). Never posts to the books; converts to an invoice / bill. */
class Estimate extends Model
{
    use \App\Concerns\Auditable;

    public const KINDS = ['quote' => 'Quote', 'purchase_order' => 'Purchase order'];

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined', 'converted' => 'Converted', 'void' => 'Void'];

    protected $table = 'acc_estimates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => \App\Casts\DateOnly::class, 'expiry_date' => \App\Casts\DateOnly::class, 'emailed_at' => 'datetime',
            'subtotal' => 'float', 'vat_total' => 'float', 'total' => 'float',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EstimateLine::class)->orderBy('position');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function converted(): ?Model
    {
        return $this->converted_type && class_exists($this->converted_type) ? $this->converted_type::query()->find($this->converted_id) : null;
    }

    public function isQuote(): bool
    {
        return $this->kind === 'quote';
    }

    public function isExpired(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true) && $this->expiry_date && $this->expiry_date->lt(now()->startOfDay());
    }
}
