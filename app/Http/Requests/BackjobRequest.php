<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Request a backjob on a closed ticket (the problem came back). */
class BackjobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('backjob', $this->route('ticket')) ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:3000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'image', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Please describe what is wrong again.',
            'attachments.*.image' => 'Attachments must be photos (JPG, PNG, etc.).',
            'attachments.*.max' => 'Each photo must be 5 MB or smaller.',
        ];
    }
}
