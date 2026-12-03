<?php

namespace App\Http\Requests\PublicPoll;

use App\Models\Question;
use App\Models\ShortLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SubmitPollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'form_token' => ['nullable', 'string', 'size:64'],
            'answers' => ['nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $code = (string) $this->route('code');
            /** @var ShortLink|null $link */
            $link = ShortLink::query()
                ->with(['poll.questions.options'])
                ->where('code', $code)
                ->first();

            if ($link === null || $link->poll === null) {
                return;
            }

            $poll = $link->poll;
            $answers = $this->input('answers', []);
            if (!is_array($answers)) {
                $validator->errors()->add('answers', 'Некорректный формат ответов.');
                return;
            }

            $validQuestionIds = $poll->questions->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (array_keys($answers) as $submittedQuestionKey) {
                if (!is_numeric($submittedQuestionKey) || !in_array((int) $submittedQuestionKey, $validQuestionIds, true)) {
                    $validator->errors()->add("answers.{$submittedQuestionKey}", 'Передан несуществующий вопрос для этого опроса.');
                }
            }

            foreach ($poll->questions as $question) {
                $key = "answers.{$question->id}";
                $raw = $answers[$question->id] ?? $answers[(string) $question->id] ?? null;

                match ($question->type) {
                    Question::TYPE_SINGLE => $this->validateSingle($validator, $question, $key, $raw),
                    Question::TYPE_MULTIPLE => $this->validateMultiple($validator, $question, $key, $raw),
                    Question::TYPE_SCALE => $this->validateScale($validator, $question, $key, $raw),
                    Question::TYPE_TEXT => $this->validateText($validator, $question, $key, $raw),
                    default => null,
                };
            }
        });
    }

    private function validateSingle(Validator $validator, Question $question, string $key, mixed $raw): void
    {
        if ($raw === null || $raw === '') {
            if ($question->is_required) {
                $validator->errors()->add($key, 'Выберите один вариант ответа.');
            }
            return;
        }

        if (is_array($raw) || !ctype_digit((string) $raw)) {
            $validator->errors()->add($key, 'Некорректный вариант ответа.');
            return;
        }

        $optionIds = $question->options->pluck('id')->all();
        if (!in_array((int) $raw, $optionIds, true)) {
            $validator->errors()->add($key, 'Выбранный вариант не принадлежит этому вопросу.');
        }
    }

    private function validateMultiple(Validator $validator, Question $question, string $key, mixed $raw): void
    {
        if ($raw === null || $raw === [] || $raw === '') {
            if ($question->is_required) {
                $validator->errors()->add($key, "Выберите от {$question->min_choices} до {$question->max_choices} вариантов.");
            }
            return;
        }

        if (!is_array($raw)) {
            $validator->errors()->add($key, 'Некорректный формат множественного выбора.');
            return;
        }

        $optionIds = $question->options->pluck('id')->all();
        $selected = [];

        foreach ($raw as $item) {
            if (is_array($item) || !ctype_digit((string) $item)) {
                $validator->errors()->add($key, 'Некорректный идентификатор варианта.');
                return;
            }
            $id = (int) $item;
            if (!in_array($id, $optionIds, true)) {
                $validator->errors()->add($key, 'Выбранный вариант не принадлежит этому вопросу.');
                return;
            }
            if (in_array($id, $selected, true)) {
                $validator->errors()->add($key, 'Повторяющиеся варианты ответа не допускаются.');
                return;
            }
            $selected[] = $id;
        }

        $count = count($selected);
        if ($count < (int) $question->min_choices || $count > (int) $question->max_choices) {
            $validator->errors()->add($key, "Необходимо выбрать от {$question->min_choices} до {$question->max_choices} вариантов.");
        }
    }

    private function validateScale(Validator $validator, Question $question, string $key, mixed $raw): void
    {
        if ($raw === null || $raw === '') {
            if ($question->is_required) {
                $validator->errors()->add($key, "Укажите значение от 1 до {$question->scale_max}.");
            }
            return;
        }

        if (is_array($raw) || filter_var($raw, FILTER_VALIDATE_INT) === false) {
            $validator->errors()->add($key, "Значение шкалы должно быть целым числом от 1 до {$question->scale_max}.");
            return;
        }

        $val = (int) $raw;
        if ($val < 1 || $val > (int) $question->scale_max) {
            $validator->errors()->add($key, "Значение шкалы должно быть от 1 до {$question->scale_max}.");
        }
    }

    private function validateText(Validator $validator, Question $question, string $key, mixed $raw): void
    {
        if ($raw === null) {
            if ($question->is_required) {
                $validator->errors()->add($key, 'Заполните текстовый ответ.');
            }
            return;
        }

        if (is_array($raw)) {
            $validator->errors()->add($key, 'Некорректный формат текстового ответа.');
            return;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            if ($question->is_required) {
                $validator->errors()->add($key, 'Поле ответа не может быть пустым.');
            }
            return;
        }

        if (mb_strlen($trimmed, 'UTF-8') > 500) {
            $validator->errors()->add($key, 'Длина ответа не должна превышать 500 символов.');
        }
    }
}
