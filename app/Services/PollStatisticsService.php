<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Support\FormatHelper;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PollStatisticsService
{
    public function getStatistics(Poll $poll, array $filters = []): array
    {
        $poll->load(['questions.options']);

        $baseResponses = DB::table('poll_responses as pr')
            ->where('pr.poll_id', $poll->id)
            ->where('pr.is_excluded', false);
        $this->applyFilters($baseResponses, $filters);
        $totalResponses = (int) $baseResponses->count();

        // 1. Answered count per question
        $answeredQuery = DB::table('response_answers as ra')
            ->join('poll_responses as pr', 'pr.id', '=', 'ra.poll_response_id')
            ->where('pr.poll_id', $poll->id)
            ->where('pr.is_excluded', false);
        $this->applyFilters($answeredQuery, $filters);
        $answeredByQuestion = $answeredQuery
            ->selectRaw('ra.question_id, COUNT(*) as answered_count')
            ->groupBy('ra.question_id')
            ->pluck('answered_count', 'question_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // 2. Option counts across all single/multiple questions in one query
        $optionCountsQuery = DB::table('response_answer_options as rao')
            ->join('response_answers as ra', 'ra.id', '=', 'rao.response_answer_id')
            ->join('poll_responses as pr', 'pr.id', '=', 'ra.poll_response_id')
            ->where('pr.poll_id', $poll->id)
            ->where('pr.is_excluded', false);
        $this->applyFilters($optionCountsQuery, $filters);
        $optionCountsRows = $optionCountsQuery
            ->selectRaw('ra.question_id, rao.question_option_id, COUNT(*) as opt_count')
            ->groupBy('ra.question_id', 'rao.question_option_id')
            ->get();

        $optionCounts = [];
        foreach ($optionCountsRows as $row) {
            $optionCounts[(int) $row->question_id][(int) $row->question_option_id] = (int) $row->opt_count;
        }

        // 3. Scale distributions across all scale questions in one query
        $scaleQuery = DB::table('response_answers as ra')
            ->join('poll_responses as pr', 'pr.id', '=', 'ra.poll_response_id')
            ->where('pr.poll_id', $poll->id)
            ->where('pr.is_excluded', false)
            ->whereNotNull('ra.scale_value');
        $this->applyFilters($scaleQuery, $filters);
        $scaleRows = $scaleQuery
            ->selectRaw('ra.question_id, ra.scale_value, COUNT(*) as val_count')
            ->groupBy('ra.question_id', 'ra.scale_value')
            ->orderBy('ra.question_id')
            ->orderBy('ra.scale_value')
            ->get();

        $scaleDistributions = [];
        foreach ($scaleRows as $row) {
            $scaleDistributions[(int) $row->question_id][(int) $row->scale_value] = (int) $row->val_count;
        }

        // 4. Latest 10 text answers per text question via MySQL 8 window function
        $textAnswers = $this->fetchLatestTextAnswers($poll->id, $filters);

        $questionStats = [];
        foreach ($poll->questions as $question) {
            $answered = $answeredByQuestion[$question->id] ?? 0;
            $skipped = $question->is_required ? null : max(0, $totalResponses - $answered);

            $item = [
                'id' => $question->id,
                'type' => $question->type,
                'text' => $question->text,
                'is_required' => $question->is_required,
                'answered' => $answered,
                'skipped' => $skipped,
            ];

            if ($question->type === Question::TYPE_SINGLE) {
                $counts = [];
                foreach ($question->options as $opt) {
                    $counts[] = [
                        'id' => $opt->id,
                        'text' => $opt->text,
                        'position' => $opt->position,
                        'count' => $optionCounts[$question->id][$opt->id] ?? 0,
                    ];
                }
                $percentages = $this->calculateLargestRemainderPercentages($counts, $answered);
                $item['options'] = array_map(function (array $opt, int $idx) use ($percentages): array {
                    return [
                        'id' => $opt['id'],
                        'text' => $opt['text'],
                        'count' => $opt['count'],
                        'percent' => $percentages[$idx],
                    ];
                }, $counts, array_keys($counts));
            } elseif ($question->type === Question::TYPE_MULTIPLE) {
                $options = [];
                foreach ($question->options as $opt) {
                    $cnt = $optionCounts[$question->id][$opt->id] ?? 0;
                    $pct = $answered > 0 ? (int) round(($cnt / $answered) * 100) : 0;
                    $options[] = [
                        'id' => $opt->id,
                        'text' => $opt->text,
                        'count' => $cnt,
                        'percent' => $pct,
                    ];
                }
                $item['options'] = $options;
            } elseif ($question->type === Question::TYPE_SCALE) {
                $dist = $scaleDistributions[$question->id] ?? [];
                $scaleMax = (int) ($question->scale_max ?? 5);
                $fullDist = [];
                $sum = 0;
                $countTotal = 0;

                for ($val = 1; $val <= $scaleMax; $val++) {
                    $c = $dist[$val] ?? 0;
                    $fullDist[(string) $val] = $c;
                    $sum += $val * $c;
                    $countTotal += $c;
                }

                $item['average'] = $countTotal > 0 ? round($sum / $countTotal, 2) : null;
                $item['median'] = $this->calculateMedianFromFrequency($dist, $countTotal);
                $item['scale_max'] = $scaleMax;
                $item['distribution'] = $fullDist;
            } elseif ($question->type === Question::TYPE_TEXT) {
                $item['latest_answers'] = $textAnswers[$question->id] ?? [];
            }

            $questionStats[] = $item;
        }

        return [
            'poll' => [
                'id' => $poll->id,
                'title' => $poll->title,
                'status' => $poll->status,
                'responses_count' => $totalResponses,
            ],
            'questions' => $questionStats,
        ];
    }

    /**
     * Hamilton / Largest Remainder Method with tie-breaking by smaller option position.
     *
     * @param array<int, array{count: int, position: int}> $orderedOptions
     * @return array<int, int>
     */
    public function calculateLargestRemainderPercentages(array $orderedOptions, int $total): array
    {
        if ($orderedOptions === []) {
            return [];
        }

        if ($total <= 0) {
            return array_fill(0, count($orderedOptions), 0);
        }

        $items = [];
        $floorSum = 0;

        foreach ($orderedOptions as $idx => $opt) {
            $numerator = $opt['count'] * 100;
            $floor = intdiv($numerator, $total);
            $remainder = $numerator % $total;
            $floorSum += $floor;

            $items[] = [
                'index' => $idx,
                'position' => $opt['position'],
                'floor' => $floor,
                'remainder' => $remainder,
            ];
        }

        $remaining = 100 - $floorSum;

        $sorted = $items;
        usort($sorted, function (array $a, array $b): int {
            if ($b['remainder'] !== $a['remainder']) {
                return $b['remainder'] <=> $a['remainder'];
            }

            return $a['position'] <=> $b['position'];
        });

        $result = array_column($items, 'floor', 'index');
        for ($i = 0; $i < $remaining && $i < count($sorted); $i++) {
            $result[$sorted[$i]['index']]++;
        }

        ksort($result);

        return array_values($result);
    }

    private function calculateMedianFromFrequency(array $dist, int $total): int|float|null
    {
        if ($total <= 0) {
            return null;
        }

        ksort($dist);

        $nthValue = function (int $targetRank) use ($dist): int {
            $cumulative = 0;
            foreach ($dist as $value => $count) {
                $cumulative += $count;
                if ($cumulative >= $targetRank) {
                    return (int) $value;
                }
            }
            return 0;
        };

        if ($total % 2 === 1) {
            return $nthValue(intdiv($total, 2) + 1);
        }

        $left = $nthValue(intdiv($total, 2));
        $right = $nthValue(intdiv($total, 2) + 1);
        $avg = ($left + $right) / 2;

        return fmod($avg, 1.0) === 0.0 ? (int) $avg : round($avg, 2);
    }

    private function fetchLatestTextAnswers(int $pollId, array $filters): array
    {
        $bindings = [$pollId];
        $filterSql = '';

        if (!empty($filters['short_link_id'])) {
            $filterSql .= ' AND pr.short_link_id = ?';
            $bindings[] = (int) $filters['short_link_id'];
        }

        if (!empty($filters['date_from'])) {
            $startUtc = FormatHelper::parseDateBoundaryStartUtc((string) $filters['date_from']);
            if ($startUtc !== null) {
                $filterSql .= ' AND pr.created_at >= ?';
                $bindings[] = $startUtc->format('Y-m-d H:i:s');
            }
        }

        if (!empty($filters['date_to'])) {
            $endUtc = FormatHelper::parseDateBoundaryEndUtc((string) $filters['date_to']);
            if ($endUtc !== null) {
                $filterSql .= ' AND pr.created_at <= ?';
                $bindings[] = $endUtc->format('Y-m-d H:i:s');
            }
        }

        $sql = "
            SELECT question_id, text_value
            FROM (
                SELECT ra.question_id,
                       ra.text_value,
                       ROW_NUMBER() OVER (PARTITION BY ra.question_id ORDER BY pr.created_at DESC, ra.id DESC) AS rn
                FROM response_answers ra
                INNER JOIN poll_responses pr ON pr.id = ra.poll_response_id
                WHERE pr.poll_id = ?
                  AND pr.is_excluded = 0
                  AND ra.question_type_snapshot = 'text'
                  AND ra.text_value IS NOT NULL
                  {$filterSql}
            ) ranked
            WHERE rn <= 10
            ORDER BY question_id ASC, rn ASC
        ";

        $rows = DB::select($sql, $bindings);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->question_id][] = $row->text_value;
        }

        return $grouped;
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (!empty($filters['short_link_id'])) {
            $query->where('pr.short_link_id', (int) $filters['short_link_id']);
        }

        if (!empty($filters['date_from'])) {
            $startUtc = FormatHelper::parseDateBoundaryStartUtc((string) $filters['date_from']);
            if ($startUtc !== null) {
                $query->where('pr.created_at', '>=', $startUtc);
            }
        }

        if (!empty($filters['date_to'])) {
            $endUtc = FormatHelper::parseDateBoundaryEndUtc((string) $filters['date_to']);
            if ($endUtc !== null) {
                $query->where('pr.created_at', '<=', $endUtc);
            }
        }
    }
}
