<?php

namespace App\Http\Requests;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Technician work actions on an acknowledged ticket:
 *  - on_hold      (from Acknowledged) — reason required, e.g. "waiting for a new power supply"
 *  - acknowledged (from On Hold)      — resume work, note optional
 *  - resolved     (from either)       — what the issue was + what was done, both required
 */
class UpdateTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateStatus', $this->ticket()) ?? false;
    }

    public function rules(): array
    {
        $allowed = $this->ticket()->status === TicketStatus::OnHold
            ? [TicketStatus::Acknowledged->value, TicketStatus::Resolved->value]
            : [TicketStatus::OnHold->value, TicketStatus::Resolved->value];

        $to = $this->input('status');

        return [
            'status' => ['required', Rule::in($allowed)],
            'note' => [Rule::requiredIf($to === TicketStatus::OnHold->value), 'nullable', 'string', 'max:3000'],
            'findings' => [Rule::requiredIf($to === TicketStatus::Resolved->value), 'nullable', 'string', 'max:3000'],
            'solution' => [Rule::requiredIf($to === TicketStatus::Resolved->value), 'nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'That status change is not possible right now.',
            'note.required' => 'Please explain why the ticket is on hold (e.g. which part needs to be bought).',
            'findings.required' => 'Please describe the issue you found.',
            'solution.required' => 'Please describe the solution / what was done.',
        ];
    }

    private function ticket(): Ticket
    {
        return $this->route('ticket');
    }
}
