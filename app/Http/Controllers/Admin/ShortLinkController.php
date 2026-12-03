<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShortLinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class ShortLinkController extends Controller
{
    public function __construct(
        private readonly ShortLinkService $shortLinkService
    ) {}

    public function index(Poll $poll): View
    {
        $this->authorize('viewAny', ShortLink::class);

        $links = $poll->shortLinks()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.links.index', compact('poll', 'links'));
    }

    public function store(StoreShortLinkRequest $request, Poll $poll): RedirectResponse
    {
        $this->authorize('create', ShortLink::class);

        try {
            $link = $this->shortLinkService->createLink($poll, $request->validated());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('admin.polls.links.index', $poll)
                ->with('error', $e->getMessage())
                ->withInput();
        }

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('created_short_link_url', $link->full_url);
    }

    public function toggle(Poll $poll, ShortLink $shortLink): RedirectResponse
    {
        $this->authorize('toggle', $shortLink);
        abort_unless((int) $shortLink->poll_id === (int) $poll->id, 404);

        $this->shortLinkService->toggleActive($shortLink);

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('success', 'Статус короткой ссылки обновлён.');
    }

    public function destroy(Poll $poll, ShortLink $shortLink): RedirectResponse
    {
        $this->authorize('delete', $shortLink);
        abort_unless((int) $shortLink->poll_id === (int) $poll->id, 404);

        $this->shortLinkService->deleteLink($shortLink);

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('success', 'Короткая ссылка удалена. Собранные ответы сохранены.');
    }
}
