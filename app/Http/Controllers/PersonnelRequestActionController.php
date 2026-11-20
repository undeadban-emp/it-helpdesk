<?php

namespace App\Http\Controllers;

use App\Models\PersonnelRequest;
use App\Services\PersonnelRequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Approve / decline / assign / complete / cancel / comment on a personnel request. */
class PersonnelRequestActionController extends Controller
{
    public function __construct(private PersonnelRequestWorkflow $workflow) {}

    public function approve(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('decide', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->approve($personnelRequest, $request->user(), $note);

        return back()->with('success', 'Request approved. You can now assign personnel.');
    }

    public function decline(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('decide', $personnelRequest);
        $note = $request->validate(
            ['note' => ['required', 'string', 'max:1000']],
            ['note.required' => 'Please tell the office why the request is declined.'],
        )['note'];
        $this->workflow->decline($personnelRequest, $request->user(), $note);

        return back()->with('success', 'Request declined.');
    }

    public function assign(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('assign', $personnelRequest);
        $ids = $this->validatedPersonnel($request);
        $this->workflow->assign($personnelRequest, $request->user(), $ids);

        return back()->with('success', $ids ? 'Personnel assignment saved.' : 'All personnel removed.');
    }

    public function complete(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('complete', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->complete($personnelRequest, $request->user(), $note);

        return back()->with('success', 'Event marked as completed.');
    }

    public function cancel(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('cancel', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->cancel($personnelRequest, $request->user(), $note);

        return back()->with('success', 'Request cancelled.');
    }

    public function comment(Request $request, PersonnelRequest $personnelRequest): RedirectResponse
    {
        $this->authorize('comment', $personnelRequest);
        $body = $request->validate(['body' => ['required', 'string', 'max:3000']])['body'];
        $this->workflow->comment($personnelRequest, $request->user(), $body);

        return back()->with('success', 'Comment added.');
    }

    /** @return list<int> */
    public static function validatedPersonnel(Request $request): array
    {
        return array_map('intval', $request->validate([
            'personnel' => ['present', 'array', 'max:20'],
            'personnel.*' => ['integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', '!=', 'requester'))],
        ], ['personnel.*.exists' => 'Only IT staff can be assigned.'])['personnel']);
    }
}
