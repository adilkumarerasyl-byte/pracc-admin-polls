<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Services\PollStatisticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PollStatsController extends Controller
{
    public function __construct(
        private readonly PollStatisticsService $statisticsService
    ) {}

    public function show(Request $request, Poll $poll): View
    {
        $this->authorize('view', $poll);

        $filters = $request->only(['short_link_id', 'date_from', 'date_to']);
        $stats = $this->statisticsService->getStatistics($poll, $filters);
        $links = $poll->shortLinks()->withTrashed()->orderBy('name')->get();

        return view('admin.stats.show', compact('poll', 'stats', 'links', 'filters'));
    }
}
