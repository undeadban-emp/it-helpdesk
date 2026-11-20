<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $tech;

    private User $other;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tech = User::factory()->technician()->create(['name' => 'Ana Tech']);
        $this->other = User::factory()->technician()->create(['name' => 'Ben Tech']);
        $this->category = Category::create(['name' => 'Printer / Scanner']);

        $this->travelTo(now()->setTime(10, 0));
        $requester = User::factory()->create();

        // Ana: one resolved within target (2 h), one open
        $this->makeTicket($requester, $this->tech, created: now()->subHours(3), accepted: now()->subHours(2)->subMinutes(30), resolved: now()->subHour(), due: now());
        $this->makeTicket($requester, $this->tech, created: now()->subHour(), status: 'acknowledged');
        // Ben: resolved late
        $this->makeTicket($requester, $this->other, created: now()->subHours(10), resolved: now()->subHour(), due: now()->subHours(6), office: '20019');
    }

    private function makeTicket(User $requester, User $tech, $created, $accepted = null, $resolved = null, $due = null, string $status = 'resolved', string $office = '10062'): Ticket
    {
        $t = Ticket::create([
            'requester_id' => $requester->id, 'office_code' => $office, 'category_id' => $this->category->id,
            'subject' => 'x', 'description' => 'x', 'priority' => 'normal', 'status' => $status, 'due_at' => $due,
        ]);
        $t->forceFill([
            'assigned_tech_id' => $tech->id, 'created_at' => $created,
            'accepted_at' => $accepted, 'resolved_at' => $resolved,
        ])->save();

        return $t;
    }

    public function test_admin_sees_all_tickets_and_technician_table(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('reports.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/Index')
                ->where('scope', 'all')
                ->where('report.summary.total', 3)
                ->where('report.summary.resolved', 2)
                ->where('report.summary.open', 1)
                ->where('report.summary.sla_percent', 50)
                ->where('report.summary.avg_response_minutes', 30)
                ->where('report.summary.avg_resolution_minutes', 330) // (2 h + 9 h) / 2
                ->has('report.technicians', 2)
                ->where('report.byOffice.0.label', 'COMMISSION ON AUDIT')
                ->where('report.byOffice.0.value', 2));
    }

    public function test_technician_sees_only_own_tickets(): void
    {
        $this->actingAs($this->tech)->get(route('reports.index', ['technician_id' => $this->other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope', 'mine')
                ->where('report.summary.total', 2)
                ->where('report.summary.sla_percent', 100)
                ->has('report.technicians', 0));
    }

    public function test_filters_by_office_and_technician(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('reports.index', ['office_code' => '20019']))
            ->assertInertia(fn (Assert $page) => $page->where('report.summary.total', 1));

        $this->actingAs($admin)->get(route('reports.index', ['technician_id' => $this->tech->id]))
            ->assertInertia(fn (Assert $page) => $page->where('report.summary.total', 2));
    }

    public function test_date_range_excludes_older_tickets(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.index', ['from' => now()->subDays(40)->toDateString(), 'to' => now()->subDays(35)->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('report.summary.total', 0)->has('report.trend.points', 6));
    }

    public function test_csv_export(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('reports.export'));

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('"Ticket No",Filed,Office', $csv);
        $this->assertSame(4, substr_count(trim($csv), "\n") + 1); // header + 3 tickets
        $this->assertStringContainsString('COMMISSION ON AUDIT', $csv);
    }

    public function test_technician_export_contains_only_own_tickets(): void
    {
        $csv = $this->actingAs($this->tech)->get(route('reports.export'))->streamedContent();

        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
        $this->assertStringNotContainsString('Ben Tech', $csv);
    }

    public function test_requesters_cannot_see_reports(): void
    {
        $requester = User::factory()->create();

        $this->actingAs($requester)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($requester)->get(route('reports.export'))->assertForbidden();
    }
}
