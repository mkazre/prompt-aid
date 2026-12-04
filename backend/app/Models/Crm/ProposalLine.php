<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Model;

class ProposalLine extends Model
{
    protected $table = 'crm_proposal_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_price' => 'float', 'discount_percent' => 'float', 'line_total' => 'float', 'vat_amount' => 'float'];
    }
}
