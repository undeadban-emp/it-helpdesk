<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LocationPing;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TicketBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $tech;

    private User $dispatcher;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->requester = User::factory()->create(['office_code' => '10062']);
        $this->tech = User::factory()->technician()->create(['name' => 'Ben Tech']);
        $this->dispatcher = User::factory()->dispatcher()->create(['name' => 'Dina Dispatch']);
        $this->category = Category::create(['name' => 'Hardware']);
    }

    private function ticket(string $subject, string $status = 'submitted', ?User $tech = null, ?string $source = null): Ticket
    {
        $t = Ticket::create([
            'requester_id' => $this->requester->id,
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => $subject,
            'description' => 'x',
            'priority' => 'normal',
            'status' => $status,
            'due_at' => now()->addDay(),
        ]);
        if ($tech) {
            $t->forceFill([
                'assigned_tech_id' => $tech->id,
                'assignment_source' => $source,
                'accepted_at' => now(),
                'resolved_at' => $status === 'resolved' ? now() : null,
            ])->save();
        }

        return $t;
    }

    private function board(array $query = []): array
    {
        $props = [];
        $this->actingAs($this->dispatcher)->get(route('dispatch.board', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('dispatch/TicketBoard');
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    public function test_board_groups_tickets_into_columns_with_who_took_them(): void
    {
        $this->ticket('Printer jam');
        $this->ticket('PC won\'t boot', 'acknowledged', $this->tech, 'pool');
        $hold = $this->ticket('No internet', 'acknowledged', $this->tech, 'dispatcher');
        $hold->changeStatus(\App\Enums\TicketStatus::OnHold, $this->tech, 'Waiting for a new router');
        $this->ticket('Old fix', 'resolved', $this->tech, 'pool');

        $props = $this->board();
        $col = fn (string $k) => collect($props['columns'][$k])->keyBy('subject');

        $this->assertSame(['unassigned' => 1, 'acknowledged' => 1, 'on_hold' => 1, 'resolved_today' => 1], $props['counts']);

        $this->assertNull($col('unassigned')['Printer jam']['taken']);
        $this->assertSame('x', $col('unassigned')['Printer jam']['description']);
        $this->assertNotNull($col('unassigned')['Printer jam']['status_since']);

        $this->assertSame('Ben Tech', $col('acknowledged')['PC won\'t boot']['taken']['by']);
        $this->assertSame('accepted', $col('acknowledged')['PC won\'t boot']['taken']['how']);

        $onHold = $col('on_hold')['No internet'];
        $this->assertSame('assigned', $onHold['taken']['how']);
        $this->assertSame('Waiting for a new router', $onHold['hold_reason']);

        $this->assertArrayHasKey('Old fix', $col('resolved_today')->all());

        $ben = collect($props['technicians'])->firstWhere('name', 'Ben Tech');
        $this->assertSame(1, $ben['acknowledged']);
        $this->assertSame(1, $ben['on_hold']);
        $this->assertSame(1, $ben['resolved_today']);
    }

    public function test_technician_filter_keeps_untaken_tickets_visible(): void
    {
        $other = User::factory()->technician()->create(['name' => 'Cara Tech']);
        $this->ticket('Printer jam');
        $this->ticket('Mine', 'acknowledged', $this->tech, 'pool');
        $this->ticket('Hers', 'acknowledged', $other, 'pool');

        $props = $this->board(['tech' => $other->id]);
        $this->assertSame(['Hers'], collect($props['columns']['acknowledged'])->pluck('subject')->all());
        $this->assertSame(['Printer jam'], collect($props['columns']['unassigned'])->pluck('subject')->all());
        $this->assertSame($other->id, $props['tech']);
    }

    public function test_quick_assign_from_the_board_takes_the_ticket(): void
    {
        $t = $this->ticket('Printer jam');

        $this->actingAs($this->dispatcher)->from(route('dispatch.board'))
            ->post(route('tickets.assign', $t), ['technician_id' => $this->tech->id])
            ->assertRedirect(route('dispatch.board'));

        $props = $this->board();
        $this->assertSame([], $props['columns']['unassigned']);
        $card = collect($props['columns']['acknowledged'])->firstWhere('subject', 'Printer jam');
        $this->assertSame(['id' => $this->tech->id, 'by' => 'Ben Tech', 'how' => 'assigned'], array_intersect_key($card['taken'], array_flip(['id', 'by', 'how'])));
    }

    public function test_board_is_for_dispatchers_only(): void
    {
        $this->actingAs($this->tech)->get(route('dispatch.board'))->assertForbidden();
        $this->actingAs($this->requester)->get(route('dispatch.board'))->assertForbidden();
    }

    public function test_old_live_map_link_redirects_to_the_board(): void
    {
        $this->actingAs($this->dispatcher)->get('/dispatch/map')->assertRedirect('/dispatch/board');
    }

    public function test_duty_and_location_endpoints_are_gone(): void
    {
        $this->assertFalse(\Route::has('tech.duty'));
        $this->assertFalse(\Route::has('tech.location'));
        $this->assertFalse(\Route::has('api.mobile.tech.duty'));
        $this->assertFalse(\Route::has('api.mobile.tech.location'));
    }

    public function test_old_trip_pings_are_pruned(): void
    {
        $ticket = $this->ticket('PC', 'acknowledged', $this->tech, 'pool');
        $trip = $ticket->trips()->create(['technician_id' => $this->tech->id, 'started_at' => now()]);
        $trip->pings()->create(['latitude' => 9, 'longitude' => 126, 'recorded_at' => now()->subDays(31)]);
        $trip->pings()->create(['latitude' => 9, 'longitude' => 126, 'recorded_at' => now()->subDays(2)]);

        $this->artisan('helpdesk:prune-locations')->assertSuccessful();

        $this->assertSame(1, LocationPing::count());
    }
}
