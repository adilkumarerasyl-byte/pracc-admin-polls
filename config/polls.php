<?php

return [
    // Variant 4 settings
    'timezone' => env('POLLS_TIMEZONE', 'Asia/Novosibirsk'),
    'code_length' => 9,
    // Lowercase Latin consonants only (20 characters)
    'code_alphabet' => 'bcdfghjklmnpqrstvwxz',
    'max_code_attempts' => 5,
    'suspicious_seconds_per_question' => 4,

    // Rate limiting & deduplication
    'login_max_attempts' => 5,
    'login_decay_seconds' => 60,
    'submit_rate_limit_per_minute' => 10,
    'api_rate_limit_per_minute' => 60,
    'visit_dedup_minutes' => 30,
];
