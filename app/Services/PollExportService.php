<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\PollResponse;
use App\Support\FormatHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PollExportService
{
    public function applyResponseFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['short_link_id'])) {
            $query->where('short_link_id', (int) $filters['short_link_id']);
        }

        if (!empty($filters['date_from'])) {
            $startUtc = FormatHelper::parseDateBoundaryStartUtc((string) $filters['date_from']);
            if ($startUtc !== null) {
                $query->where('created_at', '>=', $startUtc);
            }
        }

        if (!empty($filters['date_to'])) {
            $endUtc = FormatHelper::parseDateBoundaryEndUtc((string) $filters['date_to']);
            if ($endUtc !== null) {
                $query->where('created_at', '<=', $endUtc);
            }
        }

        if (!empty($filters['suspicious'])) {
            $query->where('is_suspicious', true);
        }

        return $query;
    }

    public function streamCsv(Poll $poll, array $filters = []): StreamedResponse
    {
        $poll->load(['questions' => fn ($q) => $q->orderBy('position')]);
        $questions = $poll->questions;
        $filename = 'poll-' . $poll->id . '-responses.csv';

        return response()->streamDownload(function () use ($poll, $questions, $filters): void {
            DB::connection()->disableQueryLog();

            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [
                'ID',
                'Дата и время (' . FormatHelper::timezone() . ')',
                'Ссылка',
                'Код ссылки',
                'IP',
                'User-Agent',
                'Длительность',
                'Подозрительное',
                'Исключено',
            ];

            foreach ($questions as $question) {
                $headers[] = $question->text;
            }

            fputcsv($handle, $headers, ';');

            $query = PollResponse::query()
                ->where('poll_id', $poll->id)
                ->with([
                    'shortLink' => fn ($q) => $q->withTrashed(),
                    'answers.selectedOptions',
                ]);

            $this->applyResponseFilters($query, $filters);

            $query->chunkById(500, function ($responses) use ($handle, $questions): void {
                foreach ($responses as $response) {
                    $answersByQuestion = $response->answers->keyBy('question_id');
                    $link = $response->shortLink;

                    $row = [
                        $response->id,
                        FormatHelper::formatDateTime($response->created_at, 'Y-m-d H:i:s'),
                        $link ? ($link->trashed() ? $link->name . ' (удалена)' : $link->name) : '—',
                        $link?->code ?? '—',
                        $response->ip_address,
                        $response->user_agent,
                        FormatHelper::formatDuration($response->duration_seconds),
                        $response->is_suspicious ? 'Да' : 'Нет',
                        $response->is_excluded ? 'Да' : 'Нет',
                    ];

                    foreach ($questions as $question) {
                        $answer = $answersByQuestion->get($question->id);
                        if ($answer === null) {
                            $row[] = '';
                            continue;
                        }

                        $type = $answer->question_type_snapshot;
                        if ($type === 'single' || $type === 'multiple') {
                            $row[] = $answer->selectedOptions
                                ->pluck('option_text_snapshot')
                                ->implode(' | ');
                        } elseif ($type === 'scale') {
                            $row[] = $answer->scale_value !== null ? (string) $answer->scale_value : '';
                        } else {
                            $row[] = (string) ($answer->text_value ?? '');
                        }
                    }

                    fputcsv($handle, $row, ';');
                }

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
