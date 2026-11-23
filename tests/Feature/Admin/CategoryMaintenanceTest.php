<?php

namespace Tests\Feature\Admin;

use App\Models\AccomplishmentCategory;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin → Categories (rows in the Accomplishment DB): "Show in" 0/1/2, and the audit log. */
class CategoryMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function categoryLogs()
    {
        return AuditLog::where('auditable_type', AccomplishmentCategory::class)->orderBy('id');
    }

    public function test_only_admins_can_open_or_change_categories(): void
    {
        $this->accomplishmentCategory(1, 'Networking');

        foreach ([User::factory()->create(), User::factory()->technician()->create(), User::factory()->dispatcher()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.categories.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.categories.store'), ['description' => 'X', 'remarks' => 'Discharged', 'show_in' => 1])->assertForbidden();
            $this->actingAs($user)->patch(route('admin.categories.show-in', ['category' => 1]), ['show_in' => 2])->assertForbidden();
            $this->actingAs($user)->get(route('admin.audit-logs.index'))->assertForbidden();
        }
        $this->assertSame(1, AccomplishmentCategory::find(1)->is_online);
    }

    public function test_index_lists_with_search_and_show_in_filter(): void
    {
        $this->accomplishmentCategory(1, 'Networking', 1);
        $this->accomplishmentCategory(2, 'Seminar Support', 2);
        $this->accomplishmentCategory(3, 'Payroll System', null);

        $this->actingAs($this->admin)->get(route('admin.categories.index'))
            ->assertInertia(fn (Assert $p) => $p->component('admin/Categories')
                ->has('categories.data', 3)
                ->where('categories.data.0.show_in', 1)  // New Ticket first,
                ->where('categories.data.1.show_in', 2)  // then personnel request,
                ->where('categories.data.2.show_in', 0)  // then not shown
                ->where('counts', ['total' => 3, 'ticket' => 1, 'event' => 1]));

        foreach (['ticket' => 'Networking', 'event' => 'Seminar Support', 'hidden' => 'Payroll System'] as $status => $name) {
            $this->actingAs($this->admin)->get(route('admin.categories.index', ['status' => $status]))
                ->assertInertia(fn (Assert $p) => $p->has('categories.data', 1)->where('categories.data.0.description', $name));
        }

        $this->actingAs($this->admin)->get(route('admin.categories.index', ['q' => 'pay']))
            ->assertInertia(fn (Assert $p) => $p->has('categories.data', 1));
    }

    public function test_admin_adds_ticket_and_event_categories_they_sync_to_the_right_place_and_are_audited(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), [
            'description' => '  CCTV /  Telephone ', 'remarks' => 'Discharged', 'show_in' => 1,
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.categories.store'), [
            'description' => 'Seminar Support', 'remarks' => 'Discharged', 'show_in' => 2,
        ])->assertSessionHasNoErrors();

        $this->assertSame('CCTV / Telephone', AccomplishmentCategory::where('is_online', 1)->value('description'));
        $this->assertSame(['CCTV / Telephone'], Category::active()->forTickets()->pluck('name')->all());
        $this->assertSame(['Seminar Support'], Category::active()->forEvents()->pluck('name')->all());

        $logs = $this->categoryLogs()->get();
        $this->assertSame(['created', 'created'], $logs->pluck('action')->all());
        $this->assertSame($this->admin->id, $logs[0]->user_id);
        $this->assertSame(2, $logs[1]->new_values['is_online']);
        $this->assertArrayNotHasKey('created_at', $logs[0]->new_values);
    }

    public function test_validation_messages(): void
    {
        $this->accomplishmentCategory(1, 'Networking');

        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['description' => '', 'remarks' => 'Nope', 'show_in' => 5])
            ->assertSessionHasErrors([
                'description' => 'Enter the category name.',
                'remarks' => 'Choose Discharged or Resolved.',
                'show_in' => 'Choose where this category is used.',
            ]);
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['description' => 'Networking', 'remarks' => 'Discharged', 'show_in' => 1])
            ->assertSessionHasErrors(['description' => 'A category with this name already exists.']);
        $this->actingAs($this->admin)->patch(route('admin.categories.show-in', ['category' => 1]), ['show_in' => 9])
            ->assertSessionHasErrors(['show_in' => 'Choose where this category is used.']);
        $this->assertSame(0, $this->categoryLogs()->count());
    }

    public function test_edit_and_show_in_changes_are_audited_and_move_the_category(): void
    {
        $this->accomplishmentCategory(5, 'Network', null);

        $this->actingAs($this->admin)->put(route('admin.categories.update', ['category' => 5]), [
            'description' => 'Networking', 'remarks' => 'Discharged', 'show_in' => 0,
        ])->assertSessionHasNoErrors();

        // Saving again with no changes is allowed (unique ignores itself) and writes no audit row.
        $this->actingAs($this->admin)->put(route('admin.categories.update', ['category' => 5]), [
            'description' => 'Networking', 'remarks' => 'Discharged', 'show_in' => 0,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->patch(route('admin.categories.show-in', ['category' => 5]), ['show_in' => 1])->assertSessionHas('success');
        $this->assertSame(['Networking'], Category::active()->forTickets()->pluck('name')->all());

        // Move it to personnel requests: it leaves New Ticket and becomes an event type.
        $this->actingAs($this->admin)->patch(route('admin.categories.show-in', ['category' => 5]), ['show_in' => 2])->assertSessionHas('success');
        $this->assertSame(2, AccomplishmentCategory::find(5)->is_online);
        $this->assertSame([], Category::active()->forTickets()->where('accomplishment_id', 5)->pluck('name')->all());
        $this->assertSame(['Networking'], Category::active()->forEvents()->pluck('name')->all());

        $logs = $this->categoryLogs()->get();
        $this->assertSame(['updated', 'updated', 'updated'], $logs->pluck('action')->all());
        $this->assertSame('Network', $logs[0]->old_values['description']);
        $this->assertSame(['is_online' => 1], $logs[1]->new_values);
        $this->assertSame(['is_online' => 2], $logs[2]->new_values);

        $this->actingAs($this->admin)->get(route('admin.audit-logs.index', ['action' => 'updated', 'type' => AccomplishmentCategory::class]))
            ->assertInertia(fn (Assert $p) => $p->component('admin/AuditLogs')->has('logs.data', 3)
                ->where('logs.data.0.type', 'Ticket category')->where('logs.data.0.label', 'Networking'));
    }

    public function test_categories_and_audit_rows_cannot_be_deleted_or_edited(): void
    {
        $this->accomplishmentCategory(1, 'Networking');
        $this->assertFalse(Route::has('admin.categories.destroy'));
        $this->assertFalse($this->admin->can('delete', AccomplishmentCategory::find(1)));

        $log = AuditLog::record('created', AccomplishmentCategory::find(1));
        $this->assertFalse($this->admin->can('update', $log));
        $this->assertFalse($this->admin->can('delete', $log));
        foreach (array_keys(Route::getRoutes()->getRoutesByName()) as $name) {
            if (str_starts_with($name, 'admin.audit-logs.')) {
                $this->assertSame('admin.audit-logs.index', $name);
            }
        }

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'deleted']);
    }
}
