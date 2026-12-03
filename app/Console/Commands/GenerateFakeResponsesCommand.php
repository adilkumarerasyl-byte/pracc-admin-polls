<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Models\Question;
use App\Services\ShortLinkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateFakeResponsesCommand extends Command
{
    protected $signature = 'polls:fake-responses {poll : ID опроса} {count : Количество прохождений}';

    protected $description = 'Генерирует корректные случайные ответы для указанного опроса';

    public function handle(ShortLinkService $shortLinkService): int
    {
        $pollId = (int) $this->argument('poll');
        $count = (int) $this->argument('count');

        if ($count < 1) {
            $this->error('Количество прохождений должно быть >= 1.');
            return self::FAILURE;
        }

        /** @var Poll|null $poll */
        $poll = Poll::query()->with(['questions.options'])->find($pollId);
        if ($poll === null) {
            $this->error("Опрос с ID {$pollId} не найден.");
            return self::FAILURE;
        }

        if ($poll->questions->isEmpty()) {
            $this->error('У опроса нет вопросов.');
            return self::FAILURE;
        }

        $shortLink = $poll->shortLinks()->first();
        if ($shortLink === null) {
            $shortLink = $shortLinkService->createLink($poll, [
                'name' => 'Тестовая рассылка',
            ]);
        }

        $questions = $poll->questions;
        $questionsCount = $questions->count();
        $threshold = (int) config('polls.suspicious_seconds_per_question', 4) * $questionsCount;
        $batchSize = 500;
        $insertedTotal = 0;

        $sampleTexts = [
            'Всё понравилось, спасибо!',
            'Хотелось бы больше практических примеров.',
            'Отличная организация.',
            'Есть небольшие замечания по расписанию.',
            'Затрудняюсь ответить.',
        ];

        $this->info("Генерация {$count} ответов для опроса #{$poll->id}...");

        while ($insertedTotal < $count) {
            $currentBatch = min($batchSize, $count - $insertedTotal);
            $now = now()->utc();
            $nowStr = $now->format('Y-m-d H:i:s');

            DB::transaction(function () use (
                $poll,
                $shortLink,
                $questions,
                $threshold,
                $currentBatch,
                $now,
                $nowStr,
                $sampleTexts
            ): void {
                $responseRows = [];
                $batchMeta = [];

                for ($i = 0; $i < $currentBatch; $i++) {
                    $duration = random_int(1, max(10, $threshold * 4));
                    $createdAt = $now->copy()->subMinutes(random_int(0, 10080))->format('Y-m-d H:i:s');
                    $isSuspicious = $duration < $threshold ? 1 : 0;

                    $responseRows[] = [
                        'poll_id' => $poll->id,
                        'short_link_id' => $shortLink->id,
                        'ip_address' => '192.168.' . random_int(0, 254) . '.' . random_int(1, 254),
                        'user_agent' => 'FakeResponder/1.0',
                        'duration_seconds' => $duration,
                        'is_suspicious' => $isSuspicious,
                        'is_excluded' => 0,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                    $batchMeta[] = $createdAt;
                }

                DB::table('poll_responses')->insert($responseRows);
                $firstResponseId = (int) DB::getPdo()->lastInsertId();

                $answerRows = [];
                $answerSelectedOptions = [];

                for ($i = 0; $i < $currentBatch; $i++) {
                    $responseId = $firstResponseId + $i;
                    $createdAt = $batchMeta[$i];

                    foreach ($questions as $question) {
                        if (!$question->is_required && random_int(1, 100) <= 15) {
                            continue;
                        }

                        $scaleVal = null;
                        $textVal = null;
                        $pickedOpts = [];
                        $displayedSnapshot = null;

                        if ($question->type === Question::TYPE_SINGLE) {
                            $opts = $question->options;
                            if ($opts->isEmpty()) {
                                continue;
                            }
                            $picked = $opts[random_int(0, $opts->count() - 1)];
                            $pickedOpts[] = $picked;
                            $displayedSnapshot = json_encode(
                                $opts->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->values()->all(),
                                JSON_UNESCAPED_UNICODE
                            );
                        } elseif ($question->type === Question::TYPE_MULTIPLE) {
                            $opts = $question->options;
                            $optCount = $opts->count();
                            if ($optCount === 0) {
                                continue;
                            }
                            $min = max(1, (int) $question->min_choices);
                            $max = min($optCount, (int) $question->max_choices);
                            $pickCount = random_int($min, max($min, $max));
                            $indices = range(0, $optCount - 1);
                            shuffle($indices);
                            foreach (array_slice($indices, 0, $pickCount) as $idx) {
                                $pickedOpts[] = $opts[$idx];
                            }
                            $displayedSnapshot = json_encode(
                                $opts->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->values()->all(),
                                JSON_UNESCAPED_UNICODE
                            );
                        } elseif ($question->type === Question::TYPE_SCALE) {
                            $scaleVal = random_int(1, max(1, (int) $question->scale_max));
                        } elseif ($question->type === Question::TYPE_TEXT) {
                            $textVal = $sampleTexts[random_int(0, count($sampleTexts) - 1)];
                        }

                        $answerRows[] = [
                            'poll_response_id' => $responseId,
                            'question_id' => $question->id,
                            'question_text_snapshot' => $question->text,
                            'question_type_snapshot' => $question->type,
                            'displayed_options_snapshot' => $displayedSnapshot,
                            'scale_value' => $scaleVal,
                            'text_value' => $textVal,
                            'created_at' => $createdAt,
                            'updated_at' => $createdAt,
                        ];

                        $answerSelectedOptions[] = $pickedOpts;
                    }
                }

                if ($answerRows !== []) {
                    // Insert answers in sub-chunks of 2000 to stay well under placeholder limits
                    $offset = 0;
                    $subSize = 1000;
                    $totalAnswers = count($answerRows);

                    while ($offset < $totalAnswers) {
                        $sliceRows = array_slice($answerRows, $offset, $subSize);
                        $sliceOpts = array_slice($answerSelectedOptions, $offset, $subSize);

                        DB::table('response_answers')->insert($sliceRows);
                        $firstAnswerId = (int) DB::getPdo()->lastInsertId();

                        $optionPivotRows = [];
                        foreach ($sliceOpts as $idx => $opts) {
                            $answerId = $firstAnswerId + $idx;
                            foreach ($opts as $opt) {
                                $optionPivotRows[] = [
                                    'response_answer_id' => $answerId,
                                    'question_option_id' => $opt->id,
                                    'option_text_snapshot' => $opt->text,
                                ];
                            }
                        }

                        if ($optionPivotRows !== []) {
                            foreach (array_chunk($optionPivotRows, 2000) as $pivotChunk) {
                                DB::table('response_answer_options')->insert($pivotChunk);
                            }
                        }

                        $offset += $subSize;
                    }
                }
            });

            $insertedTotal += $currentBatch;
        }

        $shortLink->increment('clicks_count', $count);
        $shortLink->increment('responses_count', $count);

        $this->info("Готово: создано {$insertedTotal} прохождений (ссылка /{$shortLink->code}).");

        return self::SUCCESS;
    }
}
