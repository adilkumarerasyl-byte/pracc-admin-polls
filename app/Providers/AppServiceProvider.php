<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\ShortLink;
use App\Observers\AuditableObserver;
use App\Policies\ApiTokenPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\PollPolicy;
use App\Policies\PollResponsePolicy;
use App\Policies\ShortLinkPolicy;
use App\Services\AuditService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditService::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.default');
        Paginator::defaultSimpleView('vendor.pagination.default');

        Category::observe(AuditableObserver::class);
        Poll::observe(AuditableObserver::class);
        Question::observe(AuditableObserver::class);
        QuestionOption::observe(AuditableObserver::class);
        ShortLink::observe(AuditableObserver::class);
        PollResponse::observe(AuditableObserver::class);
        ApiToken::observe(AuditableObserver::class);

        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Poll::class, PollPolicy::class);
        Gate::policy(ShortLink::class, ShortLinkPolicy::class);
        Gate::policy(PollResponse::class, PollResponsePolicy::class);
        Gate::policy(ApiToken::class, ApiTokenPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        RateLimiter::for('poll-submit', function (Request $request) {
            return Limit::perMinute((int) config('polls.submit_rate_limit_per_minute', 10))
                ->by('poll-submit:' . $request->ip())
                ->response(function () {
                    return response()->view('public.error', [
                        'title' => 'Слишком много запросов',
                        'message' => 'Превышен лимит отправки ответов. Попробуйте повторить через минуту.',
                    ], 429);
                });
        });
    }
}
