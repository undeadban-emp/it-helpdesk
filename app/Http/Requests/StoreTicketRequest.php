<?php

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Support\OfficeDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Office users always file for their own office (the field is locked for them). */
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
            'category_id' => ['required', Rule::exists('categories', 'id')->where('is_active', true)->where('kind', 'ticket')],
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'asset_tag' => ['nullable', 'string', 'max:50'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'image', 'max:5120'], // 5 MB each
        ];
    }

    public function messages(): array
    {
        return [
            'office_code.required' => $this->user()?->isStaff()
                ? 'Please choose an office.'
                : 'Your account has no office yet. Please ask the IT office to set it.',
            'office_code.in' => $this->user()?->isStaff()
                ? 'Please choose an office from the list.'
                : 'Your account office is not valid. Please ask the IT office to fix it.',
            'attachments.*.image' => 'Attachments must be photos (JPG, PNG, etc.).',
            'attachments.*.max' => 'Each photo must be 5 MB or smaller.',
        ];
    }
}
