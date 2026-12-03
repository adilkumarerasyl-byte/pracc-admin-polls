<?php

namespace App\Http\Requests\Admin;

use App\Models\ShortLink;
use App\Support\FormatHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreShortLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ShortLink::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:64'],
            'max_responses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $raw = $this->input('expires_at');
            if (!empty($raw) && !$validator->errors()->has('expires_at')) {
                $utc = FormatHelper::parseLocalToUtc((string) $raw);
                if ($utc !== null && !$utc->isFuture()) {
                    $validator->errors()->add('expires_at', 'Срок действия должен быть датой и временем в будущем.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'name' => 'название',
            'max_responses' => 'лимит прохождений',
            'expires_at' => 'срок действия',
        ];
    }
}
