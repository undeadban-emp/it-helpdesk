<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\CategorySync;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PersonnelRequestActionController;
use App\Http\Requests\StorePersonnelRequest;
use App\Models\PersonnelRequest;
use App\Services\PersonnelRequestWorkflow;
use App\Support\OfficeDirectory;
use App\Support\PersonnelRequestOptions;
use App\Support\PersonnelRequestPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Personnel requests for the Android app. Every action returns {message, request}. */
class PersonnelRequestController extends Controller
{
    public function __construct(private PersonnelRequestPresenter $present, private PersonnelRequestWorkflow $workflow) {}

    /** ?tab=active|pending|assigned|upcoming|past|all&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tabs = PersonnelRequest::tabsFor($user);
        $tab = in_array($request->string('tab')->value(), $tabs, true) ? $request->string('tab')->value() : PersonnelRequest::defaultTab($user);
        $q = $request->string('q')->trim()->value();

        $page = PersonnelRequest::query()
            ->inTab($tab, $user)
            ->with(['requester:id,name', 'personnel:id', 'category:id,name'])
            ->when($q, fn ($query) => $query->where(fn ($w) => $w
                ->where('request_no', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhere('venue', 'like', "%{$q}%")))
            ->paginate(20);

        return response()->json([
            'tab' => $tab,
            'tabs' => $tabs,
            'data' => $page->getCollection()->map(fn (PersonnelRequest $r) => $this->present->listItem($r))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function options(Request $request, OfficeDirectory $offices, CategorySync $categories): JsonResponse
    {
        $user = $request->user();
        // Event types come from Accomplishment (is_online = 2); refresh at most every 10 minutes.
        $categories->syncIfStale();

        return response()->json([
            ...PersonnelRequestOptions::all(),
            'offices' => $offices->all(),
            'defaults' => ['office_code' => $user->office_code, 'contact_name' => $user->name, 'contact_phone' => $user->phone],
            'office_locked' => ! $user->isStaff(),
        ]);
    }

    public function store(StorePersonnelRequest $request): JsonResponse
    {
        $pr = $this->workflow->create($request->user(), $request->validated(), $request->file('memo'));

        return $this->respond($request, $pr, "Request {$pr->request_no} submitted. IT will review it.", 201);
    }

    public function show(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('view', $personnelRequest);

        return response()->json(['request' => $this->present->detail($personnelRequest, $request->user(), 'api.mobile.personnel.memo')]);
    }

    public function memo(PersonnelRequest $personnelRequest): StreamedResponse
    {
        $this->authorize('view', $personnelRequest);
        abort_unless($personnelRequest->memo_path && Storage::disk('local')->exists($personnelRequest->memo_path), 404);

        return Storage::disk('local')->response($personnelRequest->memo_path, $personnelRequest->memo_original_name);
    }

    // ---- Actions -------------------------------------------------------------------

    public function approve(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('decide', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->approve($personnelRequest, $request->user(), $note);

        return $this->respond($request, $personnelRequest, 'Request approved. You can now assign personnel.');
    }

    public function decline(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('decide', $personnelRequest);
        $note = $request->validate(
            ['note' => ['required', 'string', 'max:1000']],
            ['note.required' => 'Please tell the office why the request is declined.'],
        )['note'];
        $this->workflow->decline($personnelRequest, $request->user(), $note);

        return $this->respond($request, $personnelRequest, 'Request declined.');
    }

    public function assign(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('assign', $personnelRequest);
        $ids = PersonnelRequestActionController::validatedPersonnel($request);
        $this->workflow->assign($personnelRequest, $request->user(), $ids);

        return $this->respond($request, $personnelRequest, $ids ? 'Personnel assignment saved.' : 'All personnel removed.');
    }

    public function complete(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('complete', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->complete($personnelRequest, $request->user(), $note);

        return $this->respond($request, $personnelRequest, 'Event marked as completed.');
    }

    public function cancel(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('cancel', $personnelRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->cancel($personnelRequest, $request->user(), $note);

        return $this->respond($request, $personnelRequest, 'Request cancelled.');
    }

    public function comment(Request $request, PersonnelRequest $personnelRequest): JsonResponse
    {
        $this->authorize('comment', $personnelRequest);
        $body = $request->validate(['body' => ['required', 'string', 'max:3000']])['body'];
        $this->workflow->comment($personnelRequest, $request->user(), $body);

        return $this->respond($request, $personnelRequest, 'Comment added.');
    }

    private function respond(Request $request, PersonnelRequest $pr, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'request' => $this->present->detail($pr->refresh(), $request->user(), 'api.mobile.personnel.memo'),
        ], $status);
    }
}
