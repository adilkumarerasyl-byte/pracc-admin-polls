<?php

namespace App\Http\Requests\Admin;

use App\Models\Poll;
use App\Models\Question;
use Illuminate\Validation\Validator;

class UpdatePollRequest extends StorePollRequest
{
    public function authorize(): bool
    {
        /** @var Poll|null $poll */
        $poll = $this->route('poll');

        return $poll !== null && ($this->user()?->can('update', $poll) ?? false);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator): void {
            /** @var Poll $poll */
            $poll = $this->route('poll');
            $poll->loadMissing('questions.options');

            if ($poll->isDraft() && !$poll->hasResponses()) {
                return;
            }

            $hasResponses = $poll->hasResponses();
            $submittedQuestions = $this->input('questions', []);
            if (!is_array($submittedQuestions)) {
                return;
            }

            if ($hasResponses && (int) $this->input('category_id') !== (int) $poll->category_id) {
                $validator->errors()->add('category_id', 'Нельзя менять категорию опроса после получения ответов.');
            }

            if ((bool) $this->input('shuffle_options') !== (bool) $poll->shuffle_options) {
                $validator->errors()->add('shuffle_options', 'Нельзя менять настройку перемешивания вариантов после публикации.');
            }

            $existingQuestions = $poll->questions->values();
            $existingById = $existingQuestions->keyBy('id');

            if (count($submittedQuestions) !== $existingQuestions->count()) {
                $validator->errors()->add('questions', 'Нельзя добавлять или удалять вопросы в опубликованном/закрытом опросе.');
                return;
            }

            $submittedIds = [];
            foreach ($submittedQuestions as $qIndex => $qData) {
                $qId = isset($qData['id']) ? (int) $qData['id'] : 0;
                if (!$existingById->has($qId)) {
                    $validator->errors()->add("questions.{$qIndex}.text", 'Нельзя добавлять новые вопросы после публикации.');
                    continue;
                }
                $submittedIds[] = $qId;

                /** @var Question $existingQ */
                $existingQ = $existingById->get($qId);

                if ($hasResponses && (int) $existingQuestions[$qIndex]->id !== $qId) {
                    $validator->errors()->add("questions.{$qIndex}.text", 'Нельзя менять порядок вопросов после получения ответов.');
                }

                if (($qData['type'] ?? null) !== $existingQ->type) {
                    $validator->errors()->add("questions.{$qIndex}.type", 'Нельзя менять тип вопроса после публикации.');
                }

                if ((bool) ($qData['is_required'] ?? false) !== (bool) $existingQ->is_required) {
                    $validator->errors()->add("questions.{$qIndex}.is_required", 'Нельзя менять обязательность вопроса после публикации.');
                }

                if ($existingQ->type === Question::TYPE_MULTIPLE) {
                    if ((int) ($qData['min_choices'] ?? 0) !== (int) $existingQ->min_choices) {
                        $validator->errors()->add("questions.{$qIndex}.min_choices", 'Нельзя менять минимум вариантов после публикации.');
                    }
                    if ((int) ($qData['max_choices'] ?? 0) !== (int) $existingQ->max_choices) {
                        $validator->errors()->add("questions.{$qIndex}.max_choices", 'Нельзя менять максимум вариантов после публикации.');
                    }
                }

                if ($existingQ->type === Question::TYPE_SCALE) {
                    if ((int) ($qData['scale_max'] ?? 0) !== (int) $existingQ->scale_max) {
                        $validator->errors()->add("questions.{$qIndex}.scale_max", 'Нельзя менять максимум шкалы после публикации.');
                    }
                }

                if ($existingQ->hasOptions()) {
                    $existingOptions = $existingQ->options->values();
                    $existingOptById = $existingOptions->keyBy('id');
                    $submittedOpts = $qData['options'] ?? [];

                    if (!is_array($submittedOpts) || count($submittedOpts) !== $existingOptions->count()) {
                        $validator->errors()->add("questions.{$qIndex}.options", 'Нельзя добавлять или удалять варианты ответа после публикации.');
                        continue;
                    }

                    $submittedOptIds = [];
                    foreach ($submittedOpts as $oIndex => $oData) {
                        $oId = isset($oData['id']) ? (int) $oData['id'] : 0;
                        if (!$existingOptById->has($oId)) {
                            $validator->errors()->add("questions.{$qIndex}.options.{$oIndex}.text", 'Нельзя добавлять новые варианты ответа после публикации.');
                            continue;
                        }
                        $submittedOptIds[] = $oId;

                        if ($hasResponses && (int) $existingOptions[$oIndex]->id !== $oId) {
                            $validator->errors()->add("questions.{$qIndex}.options.{$oIndex}.text", 'Нельзя менять порядок вариантов после получения ответов.');
                        }
                    }

                    if (count(array_unique($submittedOptIds)) !== $existingOptions->count()) {
                        $validator->errors()->add("questions.{$qIndex}.options", 'Набор вариантов ответа не должен изменяться.');
                    }
                }
            }

            if (count(array_unique($submittedIds)) !== $existingQuestions->count()) {
                $validator->errors()->add('questions', 'Набор вопросов опроса не должен изменяться.');
            }
        });
    }
}
