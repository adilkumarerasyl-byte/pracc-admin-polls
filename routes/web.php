<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PollController;
use App\Http\Controllers\Admin\PollResponseController;
use App\Http\Controllers\Admin\PollStatsController;
use App\Http\Controllers\Admin\ShortLinkController;
use App\Http\Controllers\PublicPoll\PublicPollController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.polls.index'));

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit');

    Route::middleware('auth')->group(function (): void {
        Route::get('/', fn () => redirect()->route('admin.polls.index'));
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        // Categories
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        // Polls
        Route::get('/polls', [PollController::class, 'index'])->name('polls.index');
        Route::get('/polls/deleted', [PollController::class, 'deleted'])->name('polls.deleted');
        Route::get('/polls/create', [PollController::class, 'create'])->name('polls.create');
        Route::post('/polls', [PollController::class, 'store'])->name('polls.store');
        Route::get('/polls/{poll}/edit', [PollController::class, 'edit'])->name('polls.edit');
        Route::put('/polls/{poll}', [PollController::class, 'update'])->name('polls.update');
        Route::post('/polls/{poll}/status', [PollController::class, 'changeStatus'])->name('polls.status');
        Route::post('/polls/{poll}/copy', [PollController::class, 'copy'])->name('polls.copy');
        Route::delete('/polls/{poll}', [PollController::class, 'destroy'])->name('polls.destroy');

        // Short links
        Route::get('/polls/{poll}/links', [ShortLinkController::class, 'index'])->name('polls.links.index');
        Route::post('/polls/{poll}/links', [ShortLinkController::class, 'store'])->name('polls.links.store');
        Route::post('/polls/{poll}/links/{shortLink}/toggle', [ShortLinkController::class, 'toggle'])->name('polls.links.toggle');
        Route::delete('/polls/{poll}/links/{shortLink}', [ShortLinkController::class, 'destroy'])->name('polls.links.destroy');

        // Responses & CSV export (accessible for soft-deleted polls too)
        Route::get('/polls/{poll}/responses', [PollResponseController::class, 'index'])
            ->withTrashed()
            ->name('polls.responses.index');
        Route::get('/polls/{poll}/responses/export', [PollResponseController::class, 'export'])
            ->withTrashed()
            ->name('polls.responses.export');
        Route::post('/polls/{poll}/responses/{response}/exclude', [PollResponseController::class, 'toggleExclude'])
            ->name('polls.responses.exclude');

        // Statistics (accessible for soft-deleted polls too)
        Route::get('/polls/{poll}/stats', [PollStatsController::class, 'show'])
            ->withTrashed()
            ->name('polls.stats.show');

        // Audit log
        Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');

        // API tokens
        Route::get('/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('/api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::delete('/api-tokens/{apiToken}', [ApiTokenController::class, 'revoke'])->name('api-tokens.revoke');
    });
});

// Public poll routes (must be last)
Route::get('/{code}/thanks', [PublicPollController::class, 'thanks'])
    ->where('code', '[A-Za-z0-9_-]+')
    ->name('public.poll.thanks');
Route::get('/{code}', [PublicPollController::class, 'show'])
    ->where('code', '[A-Za-z0-9_-]+')
    ->name('public.poll.show');
Route::post('/{code}', [PublicPollController::class, 'submit'])
    ->where('code', '[A-Za-z0-9_-]+')
    ->middleware('throttle:poll-submit')
    ->name('public.poll.submit');
