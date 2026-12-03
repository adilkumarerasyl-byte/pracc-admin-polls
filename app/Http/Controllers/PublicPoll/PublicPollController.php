<?php

namespace App\Http\Controllers\PublicPoll;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicPoll\SubmitPollRequest;
use App\Models\ShortLink;
use App\Services\PollSubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicPollController extends Controller
{
    public function __construct(
        private readonly PollSubmissionService $submissionService
    ) {}

    public function show(string $code, Request $request): Response
    {
        $access = $this->submissionService->resolveLinkAccess($code, $request);

        if ($access['status'] === PollSubmissionService::STATUS_NOT_FOUND) {
            abort(404);
        }

        if ($access['status'] !== PollSubmissionService::STATUS_OK) {
            $view = $access['status'] === PollSubmissionService::STATUS_ALREADY_COMPLETED
                ? 'public.already_completed'
                : 'public.error';

            return response()->view($view, [
                'title' => $access['message'],
                'message' => $access['message'],
            ], $access['http_code']);
        }

        /** @var ShortLink $link */
        $link = $access['link'];
        $poll = $link->poll;

        $shouldSetVisitCookie = $this->submissionService->recordVisitIfEligible($link, $request);
        $tokenBundle = $this->submissionService->prepareFormToken($link, $request);

        $response = response()->view('public.poll', [
            'link' => $link,
            'poll' => $poll,
            'formToken' => $tokenBundle['form_token'],
            'orderedOptions' => $tokenBundle['ordered_options'],
        ]);

        $response->withCookie(cookie('poll_visitor_key', $tokenBundle['visitor_key'], 60 * 24 * 30));

        if ($shouldSetVisitCookie) {
            $visitMinutes = (int) config('polls.visit_dedup_minutes', 30);
            $response->withCookie(cookie($this->submissionService->visitedCookieName($link), '1', $visitMinutes));
        }

        return $response;
    }

    public function submit(string $code, Request $request): Response|RedirectResponse
    {
        $access = $this->submissionService->resolveLinkAccess($code, $request);

        if ($access['status'] === PollSubmissionService::STATUS_NOT_FOUND) {
            abort(404);
        }

        if ($access['status'] !== PollSubmissionService::STATUS_OK) {
            $view = $access['status'] === PollSubmissionService::STATUS_ALREADY_COMPLETED
                ? 'public.already_completed'
                : 'public.error';

            return response()->view($view, [
                'title' => $access['message'],
                'message' => $access['message'],
            ], $access['http_code']);
        }

        /** @var SubmitPollRequest $validatedRequest */
        $validatedRequest = app(SubmitPollRequest::class);

        /** @var ShortLink $link */
        $link = $access['link'];
        $answers = $validatedRequest->input('answers', []);
        $tokenValue = $validatedRequest->input('form_token');

        $result = $this->submissionService->submit($link, is_array($answers) ? $answers : [], $tokenValue, $request);

        if ($result['outcome'] === PollSubmissionService::STATUS_GONE) {
            return response()->view('public.error', [
                'title' => $result['message'],
                'message' => $result['message'],
            ], 410);
        }

        if (in_array($result['outcome'], [
            PollSubmissionService::STATUS_LINK_INVALID,
            PollSubmissionService::STATUS_POLL_NOT_ACTIVE,
            PollSubmissionService::STATUS_LIMIT_REACHED,
        ], true)) {
            return response()->view('public.error', [
                'title' => $result['message'],
                'message' => $result['message'],
            ], 403);
        }

        return redirect()
            ->route('public.poll.thanks', ['code' => $code])
            ->with('poll_just_submitted', true)
            ->withCookie(cookie($this->submissionService->completedCookieName($link), '1', 60 * 24 * 365));
    }

    public function thanks(string $code, Request $request): Response|RedirectResponse
    {
        $link = ShortLink::query()->where('code', $code)->first();
        if ($link === null) {
            abort(404);
        }

        if (session('poll_just_submitted') || $this->submissionService->hasCompletedCookie($request, $link)) {
            return response()->view('public.thanks');
        }

        return redirect()->route('public.poll.show', ['code' => $code]);
    }
}
