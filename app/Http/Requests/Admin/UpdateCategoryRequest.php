<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Category|null $category */
        $category = $this->route('category');

        return $category !== null && ($this->user()?->can('update', $category) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('title')) {
            $this->merge([
                'title' => trim((string) $this->input('title')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('title')) {
                return;
            }

            /** @var Category $category */
            $category = $this->route('category');
            $normalized = Category::normalizeTitle((string) $this->input('title'));

            $exists = Category::query()
                ->where('normalized_title', $normalized)
                ->where('id', '!=', $category->id)
                ->exists();

            if ($exists) {
                $validator->errors()->add('title', 'Категория с таким названием уже существует.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'title' => 'название категории',
        ];
    }
}
