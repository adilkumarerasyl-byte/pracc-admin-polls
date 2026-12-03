<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('admin.polls.index');
        }

        return view('admin.auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $login = trim((string) $request->validated('login'));
        $throttleKey = $this->throttleKey($login, (string) $request->ip());

        $maxAttempts = (int) config('polls.login_max_attempts', 5);
        $decaySeconds = (int) config('polls.login_decay_seconds', 60);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));
            throw ValidationException::withMessages([
                'login' => "Слишком много неудачных попыток входа. Повторите попытку через {$seconds} сек.",
            ]);
        }

        $credentials = [
            'login' => $login,
            'password' => (string) $request->validated('password'),
        ];

        if (!Auth::attempt($credentials)) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
                $seconds = max(1, RateLimiter::availableIn($throttleKey));
                throw ValidationException::withMessages([
                    'login' => "Слишком много неудачных попыток входа. Повторите попытку через {$seconds} сек.",
                ]);
            }

            throw ValidationException::withMessages([
                'login' => 'Неверный логин или пароль.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.polls.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function throttleKey(string $login, string $ip): string
    {
        return 'admin-login:' . mb_strtolower($login, 'UTF-8') . '|' . $ip;
    }
}
