<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Models\Question;
use App\Services\PollStatisticsService;
use Illuminate\Http\JsonResponse;

class PollStatsApiController extends Controller
{
    public function __construct(
        private readonly PollStatisticsService $statisticsService
    ) {}

    public function show(int $poll): JsonResponse
    {
        /** @var Poll|null $pollModel */
        $pollModel = Poll::query()->find($poll);
        if ($pollModel === null) {
            return response()->json(['message' => 'Poll not found.'], 404);
        }

        $stats = $this->statisticsService->getStatistics($pollModel);

        $questionsPayload = array_map(function (array $q): array {
            $base = [
                'id' => (int) $q['id'],
                'type' => (string) $q['type'],
                'text' => (string) $q['text'],
                'answered' => (int) $q['answered'],
            ];

            if (in_array($q['type'], [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $base['options'] = array_map(fn (array $opt): array => [
                    'id' => (int) $opt['id'],
                    'text' => (string) $opt['text'],
                    'count' => (int) $opt['count'],
                    'percent' => (int) $opt['percent'],
                ], $q['options']);
            } elseif ($q['type'] === Question::TYPE_SCALE) {
                $base['average'] = $q['average'] !== null ? (float) $q['average'] : null;
                $base['median'] = $q['median'];
                $base['distribution'] = (object) $q['distribution'];
            } elseif ($q['type'] === Question::TYPE_TEXT) {
                $base['latest_answers'] = array_values($q['latest_answers']);
            }

            return $base;
        }, $stats['questions']);

        return response()->json([
            'poll' => [
                'id' => (int) $stats['poll']['id'],
                'title' => (string) $stats['poll']['title'],
                'status' => (string) $stats['poll']['status'],
                'responses_count' => (int) $stats['poll']['responses_count'],
            ],
            'questions' => $questionsPayload,
        ]);
    }
}
