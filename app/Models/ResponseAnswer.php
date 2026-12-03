<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResponseAnswer extends Model
{
    protected $fillable = [
        'poll_response_id',
        'question_id',
        'question_text_snapshot',
        'question_type_snapshot',
        'displayed_options_snapshot',
        'scale_value',
        'text_value',
    ];

    protected function casts(): array
    {
        return [
            'displayed_options_snapshot' => 'array',
            'scale_value' => 'integer',
        ];
    }

    public function pollResponse(): BelongsTo
    {
        return $this->belongsTo(PollResponse::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function selectedOptions(): HasMany
    {
        return $this->hasMany(ResponseAnswerOption::class);
    }
}
