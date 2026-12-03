<?php

namespace App\Http\Requests\Admin;

use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Support\FormatHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Poll::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $questions = $this->input('questions');
        if (is_array($questions)) {
            $normalized = [];
            foreach (array_values($questions) as $q) {
                if (!is_array($q)) {
                    continue;
                }
                $q['text'] = isset($q['text']) ? trim((string) $q['text']) : '';
                $q['is_required'] = !empty($q['is_required']);
                if (isset($q['options']) && is_array($q['options'])) {
                    $opts = [];
                    foreach (array_values($q['options']) as $opt) {
                        if (is_array($opt)) {
                            $opts[] = [
                                'id' => $opt['id'] ?? null,
                                'text' => isset($opt['text']) ? trim((string) $opt['text']) : '',
                            ];
                        } else {
                            $opts[] = ['text' => trim((string) $opt)];
                        }
                    }
                    $q['options'] = $opts;
                }
                $normalized[] = $q;
            }
            $this->merge(['questions' => $normalized]);
        }

        $this->merge([
            'title' => trim((string) $this->input('title', '')),
            'description' => trim((string) $this->input('description', '')),
            'shuffle_options' => !empty($this->input('shuffle_options')),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'shuffle_options' => ['boolean'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.type' => ['required', Rule::in(Question::TYPES)],
            'questions.*.text' => ['required', 'string', 'min:3', 'max:255'],
            'questions.*.is_required' => ['boolean'],
            'questions.*.min_choices' => ['nullable', 'integer', 'min:1', 'max:6'],
            'questions.*.max_choices' => ['nullable', 'integer', 'min:1', 'max:6'],
            'questions.*.scale_max' => ['nullable', 'integer', Rule::in([5, 10])],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.options.*.id' => ['nullable', 'integer'],
            'questions.*.options.*.text' => ['required', 'string', 'min:1', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validatePeriod($validator);
            $this->validateQuestionsRules($validator);
        });
    }

    protected function validatePeriod(Validator $validator): void
    {
        $startsRaw = $this->input('starts_at');
        $endsRaw = $this->input('ends_at');

        if (!empty($startsRaw) && !empty($endsRaw) && !$validator->errors()->has('starts_at') && !$validator->errors()->has('ends_at')) {
            $startsAt = FormatHelper::parseLocalToUtc((string) $startsRaw);
            $endsAt = FormatHelper::parseLocalToUtc((string) $endsRaw);

            if ($startsAt && $endsAt && !$endsAt->gt($startsAt)) {
                $validator->errors()->add('ends_at', 'Дата окончания должна быть строго позже даты начала.');
            }
        }
    }

    protected function validateQuestionsRules(Validator $validator): void
    {
        $questions = $this->input('questions', []);
        if (!is_array($questions)) {
            return;
        }

        foreach ($questions as $qIndex => $q) {
            if (!is_array($q)) {
                continue;
            }
            $type = $q['type'] ?? '';
            $options = $q['options'] ?? [];

            if (in_array($type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                if (!is_array($options) || count($options) < 2 || count($options) > 6) {
                    $validator->errors()->add("questions.{$qIndex}.options", 'Для этого типа вопроса требуется от 2 до 6 вариантов ответа.');
                } else {
                    $seen = [];
                    foreach ($options as $oIndex => $opt) {
                        $optText = trim((string) ($opt['text'] ?? ''));
                        $norm = QuestionOption::normalizeText($optText);
                        if ($norm !== '') {
                            if (isset($seen[$norm])) {
                                $validator->errors()->add("questions.{$qIndex}.options.{$oIndex}.text", 'Варианты ответа в пределах вопроса должны быть уникальны.');
                            }
                            $seen[$norm] = true;
                        }
                    }
                }

                if ($type === Question::TYPE_MULTIPLE) {
                    $min = $q['min_choices'] ?? null;
                    $max = $q['max_choices'] ?? null;
                    $optCount = is_array($options) ? count($options) : 0;

                    if ($min === null || $min === '') {
                        $validator->errors()->add("questions.{$qIndex}.min_choices", 'Укажите минимальное количество вариантов.');
                    }
                    if ($max === null || $max === '') {
                        $validator->errors()->add("questions.{$qIndex}.max_choices", 'Укажите максимальное количество вариантов.');
                    }
                    if (is_numeric($min) && is_numeric($max)) {
                        $minInt = (int) $min;
                        $maxInt = (int) $max;
                        if ($minInt < 1 || $minInt > $maxInt) {
                            $validator->errors()->add("questions.{$qIndex}.min_choices", 'Минимум должен быть от 1 и не больше максимума.');
                        }
                        if ($optCount >= 2 && $maxInt > $optCount) {
                            $validator->errors()->add("questions.{$qIndex}.max_choices", 'Максимум не может превышать количество вариантов ответа.');
                        }
                    }
                }
            } elseif ($type === Question::TYPE_SCALE) {
                $scaleMax = $q['scale_max'] ?? null;
                if (!in_array((int) $scaleMax, [5, 10], true)) {
                    $validator->errors()->add("questions.{$qIndex}.scale_max", 'Для шкалы допустимы значения 5 или 10.');
                }
                if (is_array($options) && count($options) > 0) {
                    $validator->errors()->add("questions.{$qIndex}.options", 'Для вопроса типа «Шкала» варианты ответа не задаются.');
                }
            } elseif ($type === Question::TYPE_TEXT) {
                if (is_array($options) && count($options) > 0) {
                    $validator->errors()->add("questions.{$qIndex}.options", 'Для свободного ответа варианты не задаются.');
                }
            }
        }
    }
}
