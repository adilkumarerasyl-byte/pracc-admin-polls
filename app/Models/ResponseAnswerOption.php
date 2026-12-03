<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResponseAnswerOption extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'response_answer_id',
        'question_option_id',
        'option_text_snapshot',
    ];

    public function responseAnswer(): BelongsTo
    {
        return $this->belongsTo(ResponseAnswer::class);
    }

    public function questionOption(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class);
    }
}
