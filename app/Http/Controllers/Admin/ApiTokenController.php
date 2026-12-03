<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreApiTokenRequest;
use App\Models\ApiToken;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', ApiToken::class);

        $tokens = ApiToken::query()
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.api-tokens.index', compact('tokens'));
    }

    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $this->authorize('create', ApiToken::class);

        $plainToken = 'ap_' . bin2hex(random_bytes(24));

        ApiToken::query()->create([
            'user_id' => Auth::id(),
            'name' => $request->validated('name'),
            'token_hash' => hash('sha256', $plainToken),
        ]);

        return redirect()
            ->route('admin.api-tokens.index')
            ->with('created_api_token', $plainToken);
    }

    public function revoke(ApiToken $apiToken): RedirectResponse
    {
        $this->authorize('revoke', $apiToken);

        if ($apiToken->revoked_at === null) {
            $this->auditService->withAction('revoked', function () use ($apiToken): void {
                $apiToken->update([
                    'revoked_at' => now()->utc(),
                ]);
            });
        }

        return redirect()
            ->route('admin.api-tokens.index')
            ->with('success', 'Токен отозван.');
    }
}
