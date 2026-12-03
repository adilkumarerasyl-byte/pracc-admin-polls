<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePollRequest;
use App\Http\Requests\Admin\UpdatePollRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Services\PollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class PollController extends Controller
{
    public function __construct(
        private readonly PollService $pollService
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Poll::class);

        $query = Poll::query()
            ->with('category')
            ->withCount('responses');

        $categoryId = $request->input('category_id');
        if ($categoryId !== null && $categoryId !== '') {
            $query->where('category_id', (int) $categoryId);
        }

        $status = $request->input('status');
        if (in_array($status, [Poll::STATUS_DRAFT, Poll::STATUS_PUBLISHED, Poll::STATUS_CLOSED], true)) {
            $query->where('status', $status);
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where('title', 'like', "%{$escaped}%");
        }

        $sort = $request->input('sort', 'created_desc');
        match ($sort) {
            'created_asc' => $query->orderBy('created_at')->orderBy('id'),
            'responses_desc' => $query->orderByDesc('responses_count')->orderByDesc('id'),
            'responses_asc' => $query->orderBy('responses_count')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $polls = $query->paginate(10)->withQueryString();
        $categories = Category::query()->orderBy('title')->get();

        return view('admin.polls.index', compact('polls', 'categories', 'sort'));
    }

    public function deleted(): View
    {
        $this->authorize('viewAny', Poll::class);

        $polls = Poll::onlyTrashed()
            ->with('category')
            ->withCount('responses')
            ->orderByDesc('deleted_at')
            ->paginate(10);

        return view('admin.polls.deleted', compact('polls'));
    }

    public function create(): View
    {
        $this->authorize('create', Poll::class);

        $categories = Category::query()->orderBy('title')->get();

        return view('admin.polls.create', compact('categories'));
    }

    public function store(StorePollRequest $request): RedirectResponse
    {
        $this->authorize('create', Poll::class);

        $poll = $this->pollService->createPoll($request->validated());

        return redirect()
            ->route('admin.polls.edit', $poll)
            ->with('success', 'Опрос успешно создан в статусе «Черновик».');
    }

    public function edit(Poll $poll): View
    {
        $this->authorize('view', $poll);

        $poll->load(['questions.options']);
        $categories = Category::query()->orderBy('title')->get();
        $hasResponses = $poll->hasResponses();
        $canEditStructure = $poll->isDraft() && !$hasResponses;
        $canReorderAndChangeCategory = !$hasResponses;
        $isReadOnlyUser = !auth()->user()->isAdmin();

        return view('admin.polls.edit', compact(
            'poll',
            'categories',
            'hasResponses',
            'canEditStructure',
            'canReorderAndChangeCategory',
            'isReadOnlyUser'
        ));
    }

    public function update(UpdatePollRequest $request, Poll $poll): RedirectResponse
    {
        $this->authorize('update', $poll);

        $this->pollService->updatePoll($poll, $request->validated());

        return redirect()
            ->route('admin.polls.edit', $poll)
            ->with('success', 'Опрос успешно обновлён.');
    }

    public function changeStatus(Request $request, Poll $poll): RedirectResponse
    {
        $this->authorize('changeStatus', $poll);

        $targetStatus = (string) $request->input('status', '');

        try {
            $this->pollService->changeStatus($poll, $targetStatus);
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->back()
            ->with('success', 'Статус опроса обновлён.');
    }

    public function copy(Poll $poll): RedirectResponse
    {
        $this->authorize('copy', $poll);

        $copy = $this->pollService->copyPoll($poll);

        return redirect()
            ->route('admin.polls.edit', $copy)
            ->with('success', "Опрос скопирован как «{$copy->title}».");
    }

    public function destroy(Poll $poll): RedirectResponse
    {
        $this->authorize('delete', $poll);

        $this->pollService->deletePoll($poll);

        return redirect()
            ->route('admin.polls.index')
            ->with('success', 'Опрос удалён.');
    }
}
