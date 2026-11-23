<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\AccomplishmentCategory as AC;
use App\Models\Category;
use App\Services\CategorySync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin → Categories: maintain categories directly in the Accomplishment database (ITU-SERVER).
 * "Show in" (is_online) decides where each is used: 1 = New Ticket, 2 = personnel request
 * "Type of event", 0 = not shown. Every change is audited and synced right away.
 */
class CategoryController extends Controller
{
    public const FILTERS = ['all', 'ticket', 'event', 'hidden'];

    public function __construct(private CategorySync $sync) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AC::class);

        $q = $request->string('q')->trim()->value();
        $status = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'all';

        // Helpdesk usage per Accomplishment category (via the synced copy).
        $usage = Category::whereNotNull('accomplishment_id')->withCount(['tickets', 'personnelRequests'])->get()->keyBy('accomplishment_id');

        $categories = AC::query()
            ->when($q, fn ($query) => $query->where('description', 'like', "%{$q}%"))
            ->when($status === 'ticket', fn ($query) => $query->where('is_online', AC::SHOW_TICKET))
            ->when($status === 'event', fn ($query) => $query->where('is_online', AC::SHOW_EVENT))
            ->when($status === 'hidden', fn ($query) => $query->where(fn ($w) => $w->whereNull('is_online')->orWhereNotIn('is_online', [AC::SHOW_TICKET, AC::SHOW_EVENT])))
            ->orderByRaw('CASE WHEN is_online = 1 THEN 0 WHEN is_online = 2 THEN 1 ELSE 2 END')
            ->orderBy('description')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AC $c) => [
                'id' => $c->id,
                'description' => $c->description,
                'remarks' => $c->remarks,
                'show_in' => $c->showIn(),
                'tickets' => (int) ($usage[$c->id]->tickets_count ?? 0),
                'requests' => (int) ($usage[$c->id]->personnel_requests_count ?? 0),
                'updated_at' => $c->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/Categories', [
            'categories' => $categories,
            'filters' => ['q' => $q, 'status' => $status],
            'counts' => [
                'total' => AC::count(),
                'ticket' => AC::where('is_online', AC::SHOW_TICKET)->count(),
                'event' => AC::where('is_online', AC::SHOW_EVENT)->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', AC::class);

        return Inertia::render('admin/CategoryForm', ['category' => null, 'remarks' => AC::REMARKS]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $category = AC::create([
            'description' => $data['description'],
            'remarks' => $data['remarks'],
            'is_online' => (int) $data['show_in'],
        ]);
        $this->syncNow();

        return to_route('admin.categories.index')->with('success', "Category \"{$category->description}\" added. ".$this->whereShown($category));
    }

    public function edit(AC $category): Response
    {
        $this->authorize('update', $category);

        return Inertia::render('admin/CategoryForm', [
            'category' => [
                'id' => $category->id,
                'description' => $category->description,
                'remarks' => $category->remarks,
                'show_in' => $category->showIn(),
            ],
            'remarks' => AC::REMARKS,
        ]);
    }

    public function update(UpdateCategoryRequest $request, AC $category): RedirectResponse
    {
        $data = $request->validated();
        $category->update([
            'description' => $data['description'],
            'remarks' => $data['remarks'],
            'is_online' => (int) $data['show_in'],
        ]);
        $this->syncNow();

        return to_route('admin.categories.index')->with('success', "Category \"{$category->description}\" saved. ".$this->whereShown($category));
    }

    /** Quick "Show in" change from the list. */
    public function showIn(Request $request, AC $category): RedirectResponse
    {
        $this->authorize('update', $category);
        $data = $request->validate(
            ['show_in' => ['required', 'integer', Rule::in([AC::SHOW_NONE, AC::SHOW_TICKET, AC::SHOW_EVENT])]],
            ['show_in.*' => 'Choose where this category is used.'],
        );

        $category->update(['is_online' => (int) $data['show_in']]);
        $this->syncNow();

        return back()->with('success', "\"{$category->description}\": ".$this->whereShown($category));
    }

    private function whereShown(AC $category): string
    {
        return match ($category->showIn()) {
            AC::SHOW_TICKET => 'Shown in New Ticket.',
            AC::SHOW_EVENT => 'Shown in personnel requests (Type of event).',
            default => 'Not shown in the helpdesk.',
        };
    }

    /** Refresh the helpdesk copy right away (the change in Accomplishment is already saved). */
    private function syncNow(): void
    {
        try {
            $this->sync->sync();
        } catch (Throwable $e) {
            Log::warning('Category sync after admin change failed: '.$e->getMessage());
        }
    }
}
