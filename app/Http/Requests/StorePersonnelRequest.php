<?php

namespace App\Http\Requests;

use App\Support\OfficeDirectory;
use App\Support\PersonnelRequestOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePersonnelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Office users always request for their own office (the field is locked for them). */
    protected function prepareForValidation(): void
    {
        if (! $this->user()->isStaff()) {
            $this->merge(['office_code' => $this->user()->office_code]);
        }
    }

    public function rules(): array
    {
        return [
            'office_code' => ['required', 'string', Rule::in(app(OfficeDirectory::class)->codes())],
            'title' => ['required', 'string', 'max:150'],
            'event_type' => ['required', 'string', function (string $attr, mixed $value, \Closure $fail) {
                if (PersonnelRequestOptions::eventCategoryId((string) $value) === null) {
                    $fail('Choose the type of event.');
                }
            }],
            'venue' => ['required', 'string', 'max:200'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'personnel_count' => ['required', 'integer', 'min:1', 'max:20'],
            'roles_needed' => ['nullable', 'array'],
            'roles_needed.*' => [Rule::in(array_keys(PersonnelRequestOptions::ROLES))],
            'equipment' => ['nullable', 'array'],
            'equipment.*' => [Rule::in(array_keys(PersonnelRequestOptions::EQUIPMENT))],
            'equipment_other' => ['nullable', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:3000'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'memo' => ['nullable', 'file', 'image', 'max:5120'], // 5 MB
        ];
    }

    public function messages(): array
    {
        return [
            'office_code.required' => $this->user()?->isStaff()
                ? 'Please choose an office.'
                : 'Your account has no office yet. Please ask the IT office to set it.',
            'event_type.in' => 'Choose the type of event.',
            'event_type.required' => 'Choose the type of event.',
            'office_code.in' => $this->user()?->isStaff()
                ? 'Please choose an office from the list.'
                : 'Your account office is not valid. Please ask the IT office to fix it.',
            'starts_at.after' => 'The event must start in the future.',
            'ends_at.after' => 'The end time must be after the start time.',
            'roles_needed.*.in' => 'Choose roles from the list.',
            'equipment.*.in' => 'Choose equipment from the list.',
            'memo.image' => 'The memo must be a photo (JPG, PNG, etc.).',
            'memo.max' => 'The memo photo must be 5 MB or smaller.',
        ];
    }
}
