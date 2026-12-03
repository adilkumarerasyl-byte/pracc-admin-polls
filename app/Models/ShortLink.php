<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShortLink extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'poll_id',
        'code',
        'name',
        'is_active',
        'max_responses',
        'expires_at',
        'clicks_count',
        'responses_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'max_responses' => 'integer',
            'expires_at' => 'datetime',
            'clicks_count' => 'integer',
            'responses_count' => 'integer',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(PollResponse::class);
    }

    public function formTokens(): HasMany
    {
        return $this->hasMany(PollFormToken::class);
    }

    public function getFullUrlAttribute(): string
    {
        return url('/' . $this->code);
    }

    public function getConversionDisplayAttribute(): string
    {
        if ($this->clicks_count <= 0) {
            return '—';
        }

        $pct = ($this->responses_count / $this->clicks_count) * 100;

        return number_format($pct, 1, '.', '') . ' %';
    }

    public function getRemainingLimitAttribute(): ?int
    {
        if ($this->max_responses === null) {
            return null;
        }

        return max(0, $this->max_responses - $this->responses_count);
    }

    public function getComputedStatusAttribute(): string
    {
        if (!$this->is_active) {
            return 'неактивна';
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'истёк срок';
        }

        if ($this->max_responses !== null && $this->responses_count >= $this->max_responses) {
            return 'лимит исчерпан';
        }

        return 'активна';
    }
}
