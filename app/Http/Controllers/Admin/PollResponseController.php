<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Services\AuditService;
use App\Services\PollExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PollResponseController extends Controller
{
    public function __construct(
        private readonly PollExportService $exportService,
        private readonly AuditService $auditService
    ) {}

    public function index(Request $request, Poll $poll): View
    {
        $this->authorize('viewAny', PollResponse::class);

        $poll->load(['questions' => fn ($q) => $q->orderBy('position')]);

        $filters = $request->only(['short_link_id', 'date_from', 'date_to', 'suspicious']);

        $query = PollResponse::query()
            ->where('poll_id', $poll->id)
            ->with([
                'shortLink' => fn ($q) => $q->withTrashed(),
                'answers.selectedOptions',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $this->exportService->applyResponseFilters($query, $filters);

        $responses = $query->paginate(20)->withQueryString();
        $links = $poll->shortLinks()->withTrashed()->orderBy('name')->get();

        return view('admin.responses.index', compact('poll', 'responses', 'links', 'filters'));
    }

    public function toggleExclude(Poll $poll, PollResponse $response): RedirectResponse
    {
        $this->authorize('toggleExclude', $response);
        abort_unless((int) $response->poll_id === (int) $poll->id, 404);

        $newExcluded = !$response->is_excluded;
        $action = $newExcluded ? 'excluded' : 'unexcluded';

        $this->auditService->withAction($action, function () use ($response, $newExcluded): void {
            $response->update(['is_excluded' => $newExcluded]);
        });

        return redirect()
            ->back()
            ->with('success', $newExcluded ? 'Прохождение исключено из статистики.' : 'Прохождение возвращено в статистику.');
    }

    public function export(Request $request, Poll $poll): StreamedResponse
    {
        $this->authorize('export', PollResponse::class);

        $filters = $request->only(['short_link_id', 'date_from', 'date_to', 'suspicious']);

        return $this->exportService->streamCsv($poll, $filters);
    }
}
