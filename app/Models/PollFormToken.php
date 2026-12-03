<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PollFormToken extends Model
{
    protected $fillable = [
        'short_link_id',
        'token',
        'visitor_key',
        'options_order',
        'issued_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'options_order' => 'array',
            'issued_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function shortLink(): BelongsTo
    {
        return $this->belongsTo(ShortLink::class)->withTrashed();
    }
}
