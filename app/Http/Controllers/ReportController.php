<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ReportService;
use App\Support\OfficeDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports, private OfficeDirectory $offices) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $this->filters($request);

        return Inertia::render('reports/Index', [
            'report' => $this->reports->build($user, $filters),
            'filters' => [
                'from' => $filters['from']->toDateString(),
                'to' => $filters['to']->toDateString(),
                'office_code' => $filters['office_code'] ?? '',
                'category_id' => $filters['category_id'] ?? '',
                'technician_id' => $filters['technician_id'] ?? '',
            ],
            'scope' => $user->canDispatch() ? 'all' : 'mine',
            'options' => [
                'offices' => $this->offices->all(),
                'categories' => Category::orderBy('name')->get(['id', 'name']),
                'technicians' => $user->canDispatch() ? User::staff()->orderBy('name')->get(['id', 'name']) : [],
            ],
        ]);
    }

    /** CSV (opens in Excel) of every ticket matching the current filters. */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = $this->reports->query($request->user(), $filters)
            ->with(['category:id,name', 'requester:id,name', 'technician:id,name', 'backjobOf:id,ticket_no'])
            ->orderBy('created_at')
            ->get();

        $filename = sprintf('helpdesk-report_%s_to_%s.csv', $filters['from']->toDateString(), $filters['to']->toDateString());

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ñ etc. correctly
            fputcsv($out, ['Ticket No', 'Filed', 'Office', 'Category', 'Subject', 'Priority', 'Status', 'Requester', 'Technician',
                'Accepted', 'Resolved', 'Due', 'Response (min)', 'Resolution (hrs)', 'Met target', 'Backjob of']);

            foreach ($rows as $t) {
                /** @var Ticket $t */
                fputcsv($out, [
                    $t->ticket_no,
                    $t->created_at?->format('Y-m-d H:i'),
                    $this->offices->name($t->office_code) ?? $t->office_code,
                    $t->category?->name,
                    $t->subject,
                    $t->priority->label(),
                    $t->status->label(),
                    $t->requester?->name,
                    $t->technician?->name,
                    $t->accepted_at?->format('Y-m-d H:i'),
                    $t->resolved_at?->format('Y-m-d H:i'),
                    $t->due_at?->format('Y-m-d H:i'),
                    $t->accepted_at ? (int) round($t->created_at->diffInMinutes($t->accepted_at)) : '',
                    $t->resolved_at ? round($t->created_at->diffInMinutes($t->resolved_at) / 60, 1) : '',
                    $t->resolved_at && $t->due_at ? ($t->resolved_at->lte($t->due_at) ? 'Yes' : 'No') : '',
                    $t->backjobOf?->ticket_no ?? '',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, office_code: ?string, category_id: ?int, technician_id: ?int} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'office_code' => ['nullable', 'string', Rule::in($this->offices->codes())],
            'category_id' => ['nullable', 'integer'],
            'technician_id' => ['nullable', 'integer'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->subDays(29);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        // Keep reports reasonable: at most ~2 years per view.
        if ($from->diffInDays($to) > 731) {
            $from = $to->subDays(731);
        }

        return [
            'from' => $from,
            'to' => $to,
            'office_code' => $data['office_code'] ?? null,
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'technician_id' => isset($data['technician_id']) ? (int) $data['technician_id'] : null,
        ];
    }
}
