<?php

use App\Http\Controllers\Api\PollStatsApiController;
use App\Http\Middleware\ApiTokenAuthMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware(ApiTokenAuthMiddleware::class)->group(function (): void {
    Route::get('/polls/{poll}/stats', [PollStatsApiController::class, 'show'])
        ->whereNumber('poll')
        ->name('api.polls.stats');
});
