<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A job opening: advertised on /careers while open and public; applicants move through the hiring pipeline. */
class Vacancy extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_vacancies';

    protected $guarded = ['id'];

    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'on_hold' => 'On hold', 'closed' => 'Closed', 'filled' => 'Filled'];

    public const COLORS = ['draft' => 'gray', 'open' => 'success', 'on_hold' => 'warning', 'closed' => 'gray', 'filled' => 'info'];

    protected static function booted(): void
    {
        static::creating(function (self $v) {
            $v->reference ??= self::nextReference();
            $v->slug ??= self::uniqueSlug($v->title);
        });
        static::saving(function (self $v) {
            if ($v->status === 'open' && ! $v->published_at) {
                $v->published_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return ['closing_date' => \App\Casts\DateOnly::class, 'published_at' => 'datetime', 'is_public' => 'boolean', 'show_salary' => 'boolean',
            'ee_preference' => 'boolean', 'salary_min' => 'float', 'salary_max' => 'float', 'openings' => 'integer'];
    }

    public static function nextReference(): string
    {
        $n = (int) self::query()->max('id') + 1;
        do {
            $ref = 'VAC-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (self::query()->where('reference', $ref)->exists());

        return $ref;
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'vacancy';
        $slug = $base;
        $i = 2;
        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** Open, public and not past its closing date: what /careers shows. */
    public function scopeAdvertised(Builder $query): Builder
    {
        return $query->where('status', 'open')->where('is_public', true)
            ->where(fn ($q2) => $q2->whereNull('closing_date')->orWhereDate('closing_date', '>=', now()->toDateString()));
    }

    public function isAcceptingApplications(): bool
    {
        return $this->status === 'open' && $this->is_public && (! $this->closing_date || $this->closing_date->gte(now()->startOfDay()));
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function hiringManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hiring_manager_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'vacancy_id');
    }

    public function salaryText(): ?string
    {
        $m = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
        if (! $this->salary_min && ! $this->salary_max) {
            return null;
        }
        if ($this->salary_min && $this->salary_max && $this->salary_min != $this->salary_max) {
            return $m($this->salary_min).' – '.$m($this->salary_max);
        }

        return $m($this->salary_max ?: $this->salary_min);
    }
}
