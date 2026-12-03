<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PollResponse extends Model
{
    protected $fillable = [
        'poll_id',
        'short_link_id',
        'ip_address',
        'user_agent',
        'duration_seconds',
        'is_suspicious',
        'is_excluded',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'is_suspicious' => 'boolean',
            'is_excluded' => 'boolean',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function shortLink(): BelongsTo
    {
        return $this->belongsTo(ShortLink::class)->withTrashed();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ResponseAnswer::class);
    }
}
