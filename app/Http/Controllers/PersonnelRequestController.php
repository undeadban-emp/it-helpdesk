<?php

namespace App\Http\Controllers;

use App\Services\CategorySync;
use App\Enums\PersonnelRequestStatus;
use App\Http\Requests\StorePersonnelRequest;
use App\Models\PersonnelRequest;
use App\Services\PersonnelRequestWorkflow;
use App\Support\OfficeDirectory;
use App\Support\PersonnelRequestOptions;
use App\Support\PersonnelRequestPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Personnel requests: offices ask for IT staff to assist at events. */
class PersonnelRequestController extends Controller
{
    public function __construct(private PersonnelRequestPresenter $present, private OfficeDirectory $offices) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tabs = PersonnelRequest::tabsFor($user);
        $tab = in_array($request->string('tab')->value(), $tabs, true) ? $request->string('tab')->value() : PersonnelRequest::defaultTab($user);
        $q = $request->string('q')->trim()->value();

        $requests = PersonnelRequest::query()
            ->inTab($tab, $user)
            ->with(['requester:id,name', 'personnel:id', 'category:id,name'])
            ->when($q, fn ($query) => $query->where(fn ($w) => $w
                ->where('request_no', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhere('venue', 'like', "%{$q}%")))
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PersonnelRequest $r) => $this->present->listItem($r));

        return Inertia::render('personnel/Index', [
            'requests' => $requests,
            'tabs' => $tabs,
            'filters' => ['tab' => $tab, 'q' => $q],
        ]);
    }

    public function create(Request $request, CategorySync $categories): Response
    {
        // Event types come from Accomplishment (is_online = 2); refresh at most every 10 minutes.
        $categories->syncIfStale();

        return Inertia::render('personnel/Create', [
            'offices' => $this->offices->all(),
            'options' => PersonnelRequestOptions::all(),
            'defaults' => [
                'office_code' => $request->user()->office_code,
                'contact_name' => $request->user()->name,
                'contact_phone' => $request->user()->phone,
            ],
            // Office users can only request for their own office.
            'officeLocked' => ! $request->user()->isStaff(),
        ]);
    }

    public function store(StorePersonnelRequest $request, PersonnelRequestWorkflow $workflow): RedirectResponse
    {
        $pr = $workflow->create($request->user(), $request->validated(), $request->file('memo'));

        return to_route('personnel-requests.show', $pr)->with('success', "Request {$pr->request_no} submitted. IT will review it.");
    }

    public function show(Request $request, PersonnelRequest $personnelRequest): Response
    {
        $this->authorize('view', $personnelRequest);

        return Inertia::render('personnel/Show', [
            'request' => $this->present->detail($personnelRequest, $request->user(), 'personnel-requests.memo'),
        ]);
    }

    public function memo(PersonnelRequest $personnelRequest): StreamedResponse
    {
        $this->authorize('view', $personnelRequest);
        abort_unless($personnelRequest->memo_path && Storage::disk('local')->exists($personnelRequest->memo_path), 404);

        return Storage::disk('local')->response($personnelRequest->memo_path, $personnelRequest->memo_original_name);
    }

    /** Month view of events for IT staff. ?month=YYYY-MM */
    public function calendar(Request $request): Response
    {
        $month = rescue(fn () => Carbon::createFromFormat('Y-m', $request->string('month')->value())->startOfMonth(), now()->startOfMonth(), false);
        $gridStart = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $userId = $request->user()->id;

        $events = PersonnelRequest::query()
            ->whereIn('status', [
                PersonnelRequestStatus::Pending->value,
                PersonnelRequestStatus::Approved->value,
                PersonnelRequestStatus::Assigned->value,
                PersonnelRequestStatus::Completed->value,
            ])
            ->overlapping($gridStart, $gridEnd)
            ->with('personnel:id,name')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (PersonnelRequest $r) => [
                'request_no' => $r->request_no,
                'title' => $r->title,
                'venue' => $r->venue,
                'office' => $this->offices->name($r->office_code) ?? $r->office_code,
                'starts_at' => $r->starts_at->toIso8601String(),
                'ends_at' => $r->ends_at->toIso8601String(),
                'status' => ['value' => $r->status->value, 'label' => $r->status->label()],
                'personnel' => $r->personnel->pluck('name'),
                'mine' => $r->personnel->contains('id', $userId),
            ]);

        return Inertia::render('personnel/Calendar', [
            'month' => $month->format('Y-m'),
            'grid_start' => $gridStart->toDateString(),
            'grid_end' => $gridEnd->toDateString(),
            'events' => $events,
        ]);
    }
}
