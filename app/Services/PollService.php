<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Support\FormatHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PollService
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function createPoll(array $data): Poll
    {
        return DB::transaction(function () use ($data): Poll {
            $poll = Poll::query()->create([
                'category_id' => (int) $data['category_id'],
                'title' => trim((string) $data['title']),
                'description' => trim((string) $data['description']),
                'status' => Poll::STATUS_DRAFT,
                'starts_at' => FormatHelper::parseLocalToUtc($data['starts_at'] ?? null),
                'ends_at' => FormatHelper::parseLocalToUtc($data['ends_at'] ?? null),
                'shuffle_options' => (bool) ($data['shuffle_options'] ?? false),
            ]);

            $this->syncQuestionsInDraft($poll, $data['questions'] ?? []);

            return $poll;
        });
    }

    public function updatePoll(Poll $poll, array $data): Poll
    {
        return DB::transaction(function () use ($poll, $data): Poll {
            $poll->load(['questions.options']);
            $hasResponses = $poll->hasResponses();

            if ($poll->isDraft() && !$hasResponses) {
                $poll->update([
                    'category_id' => (int) $data['category_id'],
                    'title' => trim((string) $data['title']),
                    'description' => trim((string) $data['description']),
                    'starts_at' => FormatHelper::parseLocalToUtc($data['starts_at'] ?? null),
                    'ends_at' => FormatHelper::parseLocalToUtc($data['ends_at'] ?? null),
                    'shuffle_options' => (bool) ($data['shuffle_options'] ?? false),
                ]);

                $this->syncQuestionsInDraft($poll, $data['questions'] ?? []);

                return $poll;
            }

            if (!$hasResponses) {
                // Published or closed without responses: allow metadata, texts, and order
                $poll->update([
                    'category_id' => (int) ($data['category_id'] ?? $poll->category_id),
                    'title' => trim((string) $data['title']),
                    'description' => trim((string) $data['description']),
                    'starts_at' => FormatHelper::parseLocalToUtc($data['starts_at'] ?? null),
                    'ends_at' => FormatHelper::parseLocalToUtc($data['ends_at'] ?? null),
                ]);

                $existingQuestions = $poll->questions->keyBy('id');
                foreach ($data['questions'] ?? [] as $qIndex => $qData) {
                    $questionId = (int) ($qData['id'] ?? 0);
                    /** @var Question|null $question */
                    $question = $existingQuestions->get($questionId);
                    if ($question === null) {
                        throw new InvalidArgumentException('Cannot add or remove questions after publication.');
                    }

                    $question->update([
                        'text' => trim((string) $qData['text']),
                        'position' => $qIndex + 1,
                    ]);

                    if ($question->hasOptions()) {
                        $existingOptions = $question->options->keyBy('id');
                        foreach ($qData['options'] ?? [] as $oIndex => $oData) {
                            $optionId = (int) ($oData['id'] ?? 0);
                            /** @var QuestionOption|null $option */
                            $option = $existingOptions->get($optionId);
                            if ($option === null) {
                                throw new InvalidArgumentException('Cannot add or remove options after publication.');
                            }
                            $option->update([
                                'text' => trim((string) $oData['text']),
                                'position' => $oIndex + 1,
                            ]);
                        }
                    }
                }

                return $poll;
            }

            // Has responses: allow only title, description, period, and texts of existing questions/options
            $poll->update([
                'title' => trim((string) $data['title']),
                'description' => trim((string) $data['description']),
                'starts_at' => FormatHelper::parseLocalToUtc($data['starts_at'] ?? null),
                'ends_at' => FormatHelper::parseLocalToUtc($data['ends_at'] ?? null),
            ]);

            $existingQuestions = $poll->questions->keyBy('id');
            foreach ($data['questions'] ?? [] as $qData) {
                $questionId = (int) ($qData['id'] ?? 0);
                /** @var Question|null $question */
                $question = $existingQuestions->get($questionId);
                if ($question === null) {
                    throw new InvalidArgumentException('Cannot modify questions after responses have been collected.');
                }

                $question->update([
                    'text' => trim((string) $qData['text']),
                ]);

                if ($question->hasOptions()) {
                    $existingOptions = $question->options->keyBy('id');
                    foreach ($qData['options'] ?? [] as $oData) {
                        $optionId = (int) ($oData['id'] ?? 0);
                        /** @var QuestionOption|null $option */
                        $option = $existingOptions->get($optionId);
                        if ($option === null) {
                            throw new InvalidArgumentException('Cannot modify options after responses have been collected.');
                        }
                        $option->update([
                            'text' => trim((string) $oData['text']),
                        ]);
                    }
                }
            }

            return $poll;
        });
    }

    public function changeStatus(Poll $poll, string $targetStatus): void
    {
        if (!in_array($targetStatus, [Poll::STATUS_PUBLISHED, Poll::STATUS_CLOSED], true)) {
            throw new InvalidArgumentException('Недопустимый целевой статус.');
        }

        if ($poll->status === $targetStatus) {
            return;
        }

        if ($targetStatus === Poll::STATUS_CLOSED) {
            if ($poll->status !== Poll::STATUS_PUBLISHED) {
                throw new InvalidArgumentException('Закрыть можно только опубликованный опрос.');
            }
        }

        if ($targetStatus === Poll::STATUS_PUBLISHED) {
            if ($poll->status === Poll::STATUS_CLOSED && $poll->ends_at !== null && $poll->ends_at->isPast()) {
                throw new InvalidArgumentException('Нельзя повторно опубликовать опрос с истёкшей датой окончания.');
            }

            $poll->load('questions.options');
            if ($poll->questions->isEmpty()) {
                throw new InvalidArgumentException('Нельзя опубликовать опрос без вопросов.');
            }

            foreach ($poll->questions as $question) {
                if (!$this->questionSatisfiesTypeRules($question)) {
                    throw new InvalidArgumentException("Вопрос «{$question->text}» не удовлетворяет правилам своего типа.");
                }
            }
        }

        $this->auditService->withAction('status_changed', function () use ($poll, $targetStatus): void {
            $poll->update(['status' => $targetStatus]);
        });
    }

    public function copyPoll(Poll $poll): Poll
    {
        return DB::transaction(function () use ($poll): Poll {
            return $this->auditService->withAction('copied', function () use ($poll): Poll {
                $poll->load('questions.options');

                $copyTitle = $this->generateCopyTitle($poll->title);

                $copy = Poll::query()->create([
                    'category_id' => $poll->category_id,
                    'title' => $copyTitle,
                    'description' => $poll->description,
                    'status' => Poll::STATUS_DRAFT,
                    'starts_at' => $poll->starts_at,
                    'ends_at' => $poll->ends_at,
                    'shuffle_options' => $poll->shuffle_options,
                ]);

                foreach ($poll->questions as $qIndex => $question) {
                    $newQuestion = Question::query()->create([
                        'poll_id' => $copy->id,
                        'type' => $question->type,
                        'text' => $question->text,
                        'is_required' => $question->is_required,
                        'position' => $qIndex + 1,
                        'min_choices' => $question->min_choices,
                        'max_choices' => $question->max_choices,
                        'scale_max' => $question->scale_max,
                    ]);

                    foreach ($question->options as $oIndex => $option) {
                        QuestionOption::query()->create([
                            'question_id' => $newQuestion->id,
                            'text' => $option->text,
                            'position' => $oIndex + 1,
                        ]);
                    }
                }

                return $copy;
            });
        });
    }

    public function deletePoll(Poll $poll): void
    {
        DB::transaction(function () use ($poll): void {
            $poll->delete();
        });
    }

    private function syncQuestionsInDraft(Poll $poll, array $questionsData): void
    {
        $existingQuestions = $poll->questions()->with('options')->get()->keyBy('id');
        $keptQuestionIds = [];

        foreach ($questionsData as $qIndex => $qData) {
            $type = $qData['type'];
            $questionId = !empty($qData['id']) ? (int) $qData['id'] : null;

            $attributes = [
                'poll_id' => $poll->id,
                'type' => $type,
                'text' => trim((string) $qData['text']),
                'is_required' => (bool) ($qData['is_required'] ?? false),
                'position' => $qIndex + 1,
                'min_choices' => $type === Question::TYPE_MULTIPLE ? (int) $qData['min_choices'] : null,
                'max_choices' => $type === Question::TYPE_MULTIPLE ? (int) $qData['max_choices'] : null,
                'scale_max' => $type === Question::TYPE_SCALE ? (int) $qData['scale_max'] : null,
            ];

            if ($questionId !== null && $existingQuestions->has($questionId)) {
                /** @var Question $question */
                $question = $existingQuestions->get($questionId);
                $question->update($attributes);
            } else {
                $question = Question::query()->create($attributes);
            }

            $keptQuestionIds[] = $question->id;

            if (in_array($type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $existingOptions = $question->options->keyBy('id');
                $keptOptionIds = [];

                // Delete removed options first to avoid normalized_text unique collision if re-added
                $submittedOptionIds = collect($qData['options'] ?? [])
                    ->pluck('id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $existingOptions->each(function (QuestionOption $opt) use ($submittedOptionIds): void {
                    if (!in_array($opt->id, $submittedOptionIds, true)) {
                        $opt->delete();
                    }
                });

                foreach ($qData['options'] ?? [] as $oIndex => $oData) {
                    $optionId = !empty($oData['id']) ? (int) $oData['id'] : null;
                    $optText = trim((string) $oData['text']);

                    if ($optionId !== null && $existingOptions->has($optionId) && in_array($optionId, $submittedOptionIds, true)) {
                        /** @var QuestionOption $opt */
                        $opt = $existingOptions->get($optionId);
                        $opt->update([
                            'text' => $optText,
                            'position' => $oIndex + 1,
                        ]);
                    } else {
                        $opt = QuestionOption::query()->create([
                            'question_id' => $question->id,
                            'text' => $optText,
                            'position' => $oIndex + 1,
                        ]);
                    }
                    $keptOptionIds[] = $opt->id;
                }
            } else {
                $question->options()->delete();
            }
        }

        $existingQuestions->each(function (Question $question) use ($keptQuestionIds): void {
            if (!in_array($question->id, $keptQuestionIds, true)) {
                $question->delete();
            }
        });
    }

    private function questionSatisfiesTypeRules(Question $question): bool
    {
        $optionsCount = $question->options->count();

        return match ($question->type) {
            Question::TYPE_SINGLE => $optionsCount >= 2 && $optionsCount <= 6,
            Question::TYPE_MULTIPLE => $optionsCount >= 2
                && $optionsCount <= 6
                && $question->min_choices !== null
                && $question->max_choices !== null
                && $question->min_choices >= 1
                && $question->min_choices <= $question->max_choices
                && $question->max_choices <= $optionsCount,
            Question::TYPE_SCALE => in_array($question->scale_max, [5, 10], true) && $optionsCount === 0,
            Question::TYPE_TEXT => $optionsCount === 0,
            default => false,
        };
    }

    private function generateCopyTitle(string $baseTitle): string
    {
        $cleanBase = preg_replace('/\s+\(копия(?:\s+\d+)?\)$/u', '', trim($baseTitle)) ?? trim($baseTitle);
        $candidate = mb_substr($cleanBase, 0, 240, 'UTF-8') . ' (копия)';

        if (!Poll::query()->where('title', $candidate)->exists()) {
            return $candidate;
        }

        $index = 2;
        while (true) {
            $suffix = " (копия {$index})";
            $candidate = mb_substr($cleanBase, 0, 255 - mb_strlen($suffix, 'UTF-8'), 'UTF-8') . $suffix;
            if (!Poll::query()->where('title', $candidate)->exists()) {
                return $candidate;
            }
            $index++;
        }
    }
}
