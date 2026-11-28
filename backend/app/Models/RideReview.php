<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideReview extends Model
{
    use HasFactory;

    protected $fillable = ['ride_id', 'rating', 'comment', 'tags'];

    /** Compliment chips (4–5 stars) and issue chips (1–3 stars) the patient can tap. */
    public const PRAISE_TAGS = ['Kind', 'Helped me in/out', 'Safe driving', 'On time', 'Clean vehicle', 'Great conversation'];

    public const ISSUE_TAGS = ['Late', 'Unsafe driving', 'Rude', 'Vehicle not clean', 'Wrong route', 'No help with mobility'];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
