<?php

namespace App\Http\Requests\Admin;

use App\Models\AccomplishmentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New category in the Accomplishment database (Admin → Categories). */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', AccomplishmentCategory::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'description' => preg_replace('/\s+/', ' ', trim((string) $this->input('description'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:95', $this->uniqueName()],
            'remarks' => ['required', Rule::in(AccomplishmentCategory::REMARKS)],
            'show_in' => ['required', 'integer', Rule::in([AccomplishmentCategory::SHOW_NONE, AccomplishmentCategory::SHOW_TICKET, AccomplishmentCategory::SHOW_EVENT])],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Enter the category name.',
            'description.max' => 'Keep the name under 95 characters.',
            'description.unique' => 'A category with this name already exists.',
            'remarks.in' => 'Choose Discharged or Resolved.',
            'show_in.*' => 'Choose where this category is used.',
        ];
    }

    protected function uniqueName(): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique('accomplishment.categories', 'description');
    }
}
