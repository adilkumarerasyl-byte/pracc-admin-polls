<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\PollFormToken;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\ResponseAnswer;
use App\Models\ResponseAnswerOption;
use App\Models\ShortLink;
use App\Support\FormatHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PollSubmissionService
{
    public const STATUS_OK = 'ok';
    public const STATUS_NOT_FOUND = 'not_found';
    public const STATUS_GONE = 'gone';
    public const STATUS_LINK_INVALID = 'link_invalid';
    public const STATUS_POLL_NOT_ACTIVE = 'poll_not_active';
    public const STATUS_LIMIT_REACHED = 'limit_reached';
    public const STATUS_ALREADY_COMPLETED = 'already_completed';

    public function resolveLinkAccess(string $code, Request $request): array
    {
        /** @var ShortLink|null $link */
        $link = ShortLink::withTrashed()
            ->with([
                'poll' => fn ($q) => $q->withTrashed()->with(['category', 'questions.options']),
            ])
            ->where('code', $code)
            ->first();

        // 1. Код не существует или опрос — черновик -> 404
        if ($link === null || $link->poll === null || $link->poll->status === Poll::STATUS_DRAFT) {
            return [
                'status' => self::STATUS_NOT_FOUND,
                'http_code' => 404,
                'link' => $link,
                'message' => null,
            ];
        }

        // 2. Ссылка удалена или опрос удалён -> 410
        if ($link->trashed() || $link->poll->trashed()) {
            return [
                'status' => self::STATUS_GONE,
                'http_code' => 410,
                'link' => $link,
                'message' => 'Опрос больше не доступен',
            ];
        }

        // 3. Ссылка деактивирована или истёк её срок действия -> 403
        if (!$link->is_active || ($link->expires_at !== null && $link->expires_at->isPast())) {
            return [
                'status' => self::STATUS_LINK_INVALID,
                'http_code' => 403,
                'link' => $link,
                'message' => 'Ссылка недействительна',
            ];
        }

        $poll = $link->poll;

        // 4. Опрос закрыт или текущее время вне периода проведения -> 403
        $notStarted = $poll->starts_at !== null && $poll->starts_at->isFuture();
        $alreadyEnded = $poll->ends_at !== null && $poll->ends_at->isPast();
        if ($poll->status === Poll::STATUS_CLOSED || $notStarted || $alreadyEnded) {
            $message = 'Опрос не проводится';
            if ($poll->status !== Poll::STATUS_CLOSED && $notStarted) {
                $message .= '. Начало проведения: ' . FormatHelper::formatDateTime($poll->starts_at) . ' (' . FormatHelper::timezone() . ')';
            }

            return [
                'status' => self::STATUS_POLL_NOT_ACTIVE,
                'http_code' => 403,
                'link' => $link,
                'message' => $message,
            ];
        }

        // 5. Лимит прохождений по ссылке исчерпан -> 403
        if ($link->max_responses !== null && $link->responses_count >= $link->max_responses) {
            return [
                'status' => self::STATUS_LIMIT_REACHED,
                'http_code' => 403,
                'link' => $link,
                'message' => 'Лимит прохождений исчерпан',
            ];
        }

        // 6. Этот браузер уже прошёл опрос по этой ссылке -> 200
        if ($this->hasCompletedCookie($request, $link)) {
            return [
                'status' => self::STATUS_ALREADY_COMPLETED,
                'http_code' => 200,
                'link' => $link,
                'message' => 'Вы уже прошли этот опрос',
            ];
        }

        // 7. Все проверки пройдены -> 200
        return [
            'status' => self::STATUS_OK,
            'http_code' => 200,
            'link' => $link,
            'message' => null,
        ];
    }

    public function hasCompletedCookie(Request $request, ShortLink $link): bool
    {
        return $request->cookie($this->completedCookieName($link)) !== null;
    }

    public function completedCookieName(ShortLink $link): string
    {
        return 'poll_completed_' . $link->id;
    }

    public function visitedCookieName(ShortLink $link): string
    {
        return 'poll_visited_' . $link->id;
    }

    public function recordVisitIfEligible(ShortLink $link, Request $request): bool
    {
        $cookieName = $this->visitedCookieName($link);
        if ($request->cookie($cookieName) !== null) {
            return false;
        }

        $link->increment('clicks_count');

        return true;
    }

    /**
     * Gets or creates an unused form token for this browser and fixes shuffled option order on the server.
     *
     * @return array{form_token: PollFormToken, visitor_key: string, ordered_options: array<int, \Illuminate\Support\Collection>}
     */
    public function prepareFormToken(ShortLink $link, Request $request): array
    {
        $visitorKey = (string) $request->cookie('poll_visitor_key', '');
        if (!preg_match('/^[a-f0-9]{64}$/', $visitorKey)) {
            $visitorKey = bin2hex(random_bytes(32));
        }

        $poll = $link->poll;

        $formToken = PollFormToken::query()
            ->where('short_link_id', $link->id)
            ->where('visitor_key', $visitorKey)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if ($formToken === null) {
            $optionsOrder = null;
            if ($poll->shuffle_options) {
                $optionsOrder = $this->generateShuffledOptionsOrder($poll);
            }

            $formToken = PollFormToken::query()->create([
                'short_link_id' => $link->id,
                'token' => bin2hex(random_bytes(32)),
                'visitor_key' => $visitorKey,
                'options_order' => $optionsOrder,
                'issued_at' => now()->utc(),
            ]);
        } elseif ($poll->shuffle_options && $formToken->options_order === null) {
            $formToken->update([
                'options_order' => $this->generateShuffledOptionsOrder($poll),
            ]);
        }

        $orderedOptions = $this->resolveOrderedOptions($poll, $formToken->options_order);

        return [
            'form_token' => $formToken,
            'visitor_key' => $visitorKey,
            'ordered_options' => $orderedOptions,
        ];
    }

    /**
     * Atomically checks link limit, prevents duplicate submissions, and stores response + snapshots.
     *
     * @return array{outcome: string, response?: PollResponse, message?: string}
     */
    public function submit(ShortLink $link, array $answersInput, ?string $tokenValue, Request $request): array
    {
        return DB::transaction(function () use ($link, $answersInput, $tokenValue, $request): array {
            /** @var ShortLink|null $lockedLink */
            $lockedLink = ShortLink::withTrashed()
                ->lockForUpdate()
                ->find($link->id);

            if ($lockedLink === null || $lockedLink->trashed()) {
                return ['outcome' => self::STATUS_GONE, 'message' => 'Опрос больше не доступен'];
            }

            /** @var Poll|null $poll */
            $poll = Poll::withTrashed()
                ->with(['questions.options'])
                ->find($lockedLink->poll_id);

            if ($poll === null || $poll->trashed()) {
                return ['outcome' => self::STATUS_GONE, 'message' => 'Опрос больше не доступен'];
            }

            if (!$lockedLink->is_active || ($lockedLink->expires_at !== null && $lockedLink->expires_at->isPast())) {
                return ['outcome' => self::STATUS_LINK_INVALID, 'message' => 'Ссылка недействительна'];
            }

            if (
                $poll->status !== Poll::STATUS_PUBLISHED
                || ($poll->starts_at !== null && $poll->starts_at->isFuture())
                || ($poll->ends_at !== null && $poll->ends_at->isPast())
            ) {
                return ['outcome' => self::STATUS_POLL_NOT_ACTIVE, 'message' => 'Опрос не проводится'];
            }

            // Lock and consume one-time form token if supplied
            $formToken = null;
            $optionsOrder = null;
            $issuedAt = now()->utc();

            if ($tokenValue !== null && $tokenValue !== '') {
                $formToken = PollFormToken::query()
                    ->where('short_link_id', $lockedLink->id)
                    ->where('token', $tokenValue)
                    ->lockForUpdate()
                    ->first();

                if ($formToken !== null) {
                    if ($formToken->used_at !== null) {
                        return ['outcome' => 'duplicate'];
                    }
                    $issuedAt = $formToken->issued_at;
                    $optionsOrder = $formToken->options_order;
                }
            }

            // Atomic limit check under row lock
            if ($lockedLink->max_responses !== null && $lockedLink->responses_count >= $lockedLink->max_responses) {
                return ['outcome' => self::STATUS_LIMIT_REACHED, 'message' => 'Лимит прохождений исчерпан'];
            }

            $now = now()->utc();
            $durationSeconds = max(0, $now->timestamp - $issuedAt->timestamp);
            $questionsCount = $poll->questions->count();
            $thresholdPerQuestion = (int) config('polls.suspicious_seconds_per_question', 4);
            $isSuspicious = $durationSeconds < ($thresholdPerQuestion * $questionsCount);

            $userAgent = mb_substr((string) ($request->userAgent() ?? ''), 0, 512, 'UTF-8');
            $ipAddress = mb_substr((string) ($request->ip() ?? '0.0.0.0'), 0, 45, 'UTF-8');

            $response = PollResponse::query()->create([
                'poll_id' => $poll->id,
                'short_link_id' => $lockedLink->id,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'duration_seconds' => $durationSeconds,
                'is_suspicious' => $isSuspicious,
                'is_excluded' => false,
            ]);

            $orderedOptionsByQuestion = $this->resolveOrderedOptions($poll, $optionsOrder);

            foreach ($poll->questions as $question) {
                $rawAnswer = $answersInput[(string) $question->id] ?? $answersInput[$question->id] ?? null;

                $displayedSnapshot = null;
                if ($question->hasOptions()) {
                    $orderedOpts = $orderedOptionsByQuestion[$question->id] ?? $question->options;
                    $displayedSnapshot = $orderedOpts->map(fn ($opt) => [
                        'id' => $opt->id,
                        'text' => $opt->text,
                    ])->values()->all();
                }

                $scaleValue = null;
                $textValue = null;
                $selectedOptionModels = [];

                if ($question->type === Question::TYPE_SINGLE) {
                    if ($rawAnswer !== null && $rawAnswer !== '') {
                        $opt = $question->options->firstWhere('id', (int) $rawAnswer);
                        if ($opt !== null) {
                            $selectedOptionModels[] = $opt;
                        }
                    }
                } elseif ($question->type === Question::TYPE_MULTIPLE) {
                    if (is_array($rawAnswer)) {
                        $optionsMap = $question->options->keyBy('id');
                        foreach ($rawAnswer as $optId) {
                            $opt = $optionsMap->get((int) $optId);
                            if ($opt !== null) {
                                $selectedOptionModels[] = $opt;
                            }
                        }
                    }
                } elseif ($question->type === Question::TYPE_SCALE) {
                    if ($rawAnswer !== null && $rawAnswer !== '') {
                        $scaleValue = (int) $rawAnswer;
                    }
                } elseif ($question->type === Question::TYPE_TEXT) {
                    if ($rawAnswer !== null) {
                        $trimmed = trim((string) $rawAnswer);
                        $textValue = $trimmed !== '' ? $trimmed : null;
                    }
                }

                // Skip storing empty answer row for unanswered optional questions?
                // Wait: storing ResponseAnswer even for skipped or only answered?
                // Storing ResponseAnswer ONLY when answered (or storing with null values) —
                // wait: if we store ONLY answered (when at least one option selected / scale_value !== null / text_value !== null),
                // OR if we store displayed_options_snapshot even when skipped?
                // For statistics: GROUP BY question_id on response_answers counts answered questions cleanly!
                // Wait: what if we store ResponseAnswer ONLY when answered, so COUNT(response_answers) = answered count,
                // AND if skipped on optional question, skipped = total_responses - answered!
                // Let's check: does responses view need skipped questions?
                // In responses view, we iterate $poll->questions and look up $response->answers->keyBy('question_id') — if missing, show "Пропущено"!
                $hasAnswered = $selectedOptionModels !== [] || $scaleValue !== null || $textValue !== null;
                if ($hasAnswered) {
                    $answer = ResponseAnswer::query()->create([
                        'poll_response_id' => $response->id,
                        'question_id' => $question->id,
                        'question_text_snapshot' => $question->text,
                        'question_type_snapshot' => $question->type,
                        'displayed_options_snapshot' => $displayedSnapshot,
                        'scale_value' => $scaleValue,
                        'text_value' => $textValue,
                    ]);

                    foreach ($selectedOptionModels as $opt) {
                        ResponseAnswerOption::query()->create([
                            'response_answer_id' => $answer->id,
                            'question_option_id' => $opt->id,
                            'option_text_snapshot' => $opt->text,
                        ]);
                    }
                }
            }

            if ($formToken !== null) {
                $formToken->update(['used_at' => $now]);
            }

            $lockedLink->increment('responses_count');

            return [
                'outcome' => self::STATUS_OK,
                'response' => $response,
            ];
        });
    }

    private function generateShuffledOptionsOrder(Poll $poll): array
    {
        $poll->loadMissing('questions.options');
        $order = [];

        foreach ($poll->questions as $question) {
            if (!$question->hasOptions()) {
                continue;
            }
            $ids = $question->options->pluck('id')->values()->all();
            $count = count($ids);
            for ($i = $count - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            }
            $order[(string) $question->id] = $ids;
        }

        return $order;
    }

    private function resolveOrderedOptions(Poll $poll, ?array $optionsOrder): array
    {
        $result = [];

        foreach ($poll->questions as $question) {
            if (!$question->hasOptions()) {
                continue;
            }

            $savedIds = $optionsOrder[(string) $question->id] ?? $optionsOrder[$question->id] ?? null;
            if (is_array($savedIds) && $savedIds !== []) {
                $byId = $question->options->keyBy('id');
                $ordered = collect();
                foreach ($savedIds as $id) {
                    if ($byId->has((int) $id)) {
                        $ordered->push($byId->get((int) $id));
                    }
                }
                foreach ($question->options as $opt) {
                    if (!$ordered->contains('id', $opt->id)) {
                        $ordered->push($opt);
                    }
                }
                $result[$question->id] = $ordered;
            } else {
                $result[$question->id] = $question->options;
            }
        }

        return $result;
    }
}
