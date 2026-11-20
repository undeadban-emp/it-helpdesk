<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAssigned;
use App\Notifications\TicketStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Hardware', 'default_priority' => 'normal']);
        $this->requester = User::factory()->create(['office_code' => '10062']);
    }

    private function ticket(array $attrs = []): Ticket
    {
        // assigned_tech_id is not mass-assignable (by design), so set it explicitly.
        $tech = $attrs['assigned_tech_id'] ?? null;
        unset($attrs['assigned_tech_id']);

        return tap($this->makeTicket($attrs), fn (Ticket $t) => $tech && $t->forceFill(['assigned_tech_id' => $tech])->save());
    }

    private function makeTicket(array $attrs): Ticket
    {
        return Ticket::create(array_merge([
            'requester_id' => $this->requester->id,
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'PC will not boot',
            'description' => 'Black screen',
            'priority' => 'normal',
            'status' => 'submitted',
            'due_at' => now()->addDay(),
        ], $attrs));
    }

    public function test_only_technicians_can_accept_tickets(): void
    {
        $ticket = $this->ticket();

        foreach ([User::factory()->admin()->create(), User::factory()->dispatcher()->create()] as $boss) {
            $this->actingAs($boss)->post(route('tickets.accept', $ticket))->assertForbidden();
            $this->actingAs($boss)->get(route('tickets.show', $ticket))
                ->assertInertia(fn (Assert $page) => $page->where('can.accept', false)->where('can.assign', true));
        }
        $this->assertNull($ticket->fresh()->assigned_tech_id);

        $this->actingAs(User::factory()->technician()->create())->post(route('tickets.accept', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Acknowledged, $ticket->fresh()->status);
    }

    public function test_tickets_can_only_be_assigned_to_technicians(): void
    {
        $ticket = $this->ticket();
        $dispatcher = User::factory()->dispatcher()->create();
        $admin = User::factory()->admin()->create();
        $tech = User::factory()->technician()->create();

        $this->actingAs($dispatcher)->get(route('tickets.show', $ticket))
            ->assertInertia(fn (Assert $page) => $page->has('technicians', 1)->where('technicians.0.id', $tech->id));

        $this->actingAs($dispatcher)->post(route('tickets.assign', $ticket), ['technician_id' => $admin->id])
            ->assertSessionHasErrors(['technician_id' => 'Choose a technician.']);
        $this->actingAs($dispatcher)->post(route('tickets.assign', $ticket), ['technician_id' => $dispatcher->id])
            ->assertSessionHasErrors('technician_id');
        $this->assertNull($ticket->fresh()->assigned_tech_id);

        $this->actingAs($dispatcher)->post(route('tickets.assign', $ticket), ['technician_id' => $tech->id])->assertSessionHasNoErrors();
        $this->assertSame($tech->id, $ticket->fresh()->assigned_tech_id);
    }

    public function test_my_jobs_is_for_technicians_only(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get(route('tech.jobs'))->assertOk();
        $this->actingAs(User::factory()->dispatcher()->create())->get(route('tech.jobs'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('tech.jobs'))->assertForbidden();
    }

    public function test_technician_can_accept_a_pool_ticket(): void
    {
        Notification::fake();
        $tech = User::factory()->technician()->create();
        $ticket = $this->ticket();

        $this->actingAs($tech)->post(route('tickets.accept', $ticket))
            ->assertRedirect(route('tickets.show', $ticket))
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame($tech->id, $ticket->assigned_tech_id);
        $this->assertSame(TicketStatus::Acknowledged, $ticket->status);
        $this->assertSame('self', $ticket->assignment_source);
        $this->assertNotNull($ticket->accepted_at);
        $this->assertSame('assigned', $ticket->updates()->reorder('id', 'desc')->value('type'));
        Notification::assertSentTo($this->requester, TicketStatusChanged::class);
    }

    public function test_two_technicians_cannot_accept_the_same_ticket(): void
    {
        $first = User::factory()->technician()->create();
        $second = User::factory()->technician()->create();
        $ticket = $this->ticket();

        $this->actingAs($first)->post(route('tickets.accept', $ticket))->assertSessionHasNoErrors();
        $this->actingAs($second)->post(route('tickets.accept', $ticket))->assertSessionHasErrors('accept');

        $this->assertSame($first->id, $ticket->fresh()->assigned_tech_id);
    }

    public function test_atomic_claim_ignores_a_ticket_taken_after_the_page_loaded(): void
    {
        $tech = User::factory()->technician()->create();
        $ticket = $this->ticket();

        // Someone else grabbed it directly in the database a moment earlier.
        $other = User::factory()->technician()->create();
        Ticket::whereKey($ticket->id)->update(['assigned_tech_id' => $other->id, 'status' => 'acknowledged']);

        $this->actingAs($tech)->post(route('tickets.accept', $ticket))->assertSessionHasErrors('accept');
        $this->assertSame($other->id, $ticket->fresh()->assigned_tech_id);
    }

    public function test_active_ticket_limit_is_enforced(): void
    {
        $tech = User::factory()->technician()->create();
        $tech->forceFill(['max_active_tickets' => 2])->save();
        $this->ticket(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged']);
        $this->ticket(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged']);
        $ticket = $this->ticket();

        $this->actingAs($tech)->post(route('tickets.accept', $ticket))->assertSessionHasErrors('accept');
        $this->assertNull($ticket->fresh()->assigned_tech_id);
    }

    public function test_requesters_cannot_accept_tickets(): void
    {
        $this->actingAs($this->requester)->post(route('tickets.accept', $this->ticket()))->assertForbidden();
    }

    public function test_release_requires_reason_and_returns_ticket_to_pool(): void
    {
        $tech = User::factory()->technician()->create();
        $ticket = $this->ticket(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged']);

        $this->actingAs($tech)->post(route('tickets.release', $ticket), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->actingAs($tech)->post(route('tickets.release', $ticket), ['reason' => 'Needs network team'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertNull($ticket->assigned_tech_id);
        $this->assertSame(TicketStatus::Submitted, $ticket->status);
        $this->assertTrue($ticket->isInPool());
        $this->assertSame('Needs network team', $ticket->updates()->where('type', 'released')->value('body'));
    }

    public function test_only_the_assigned_tech_or_dispatcher_can_release(): void
    {
        $tech = User::factory()->technician()->create();
        $ticket = $this->ticket(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged']);

        $this->actingAs(User::factory()->technician()->create())
            ->post(route('tickets.release', $ticket), ['reason' => 'x'])->assertForbidden();

        $this->actingAs(User::factory()->dispatcher()->create())
            ->post(route('tickets.release', $ticket), ['reason' => 'Rebalancing'])->assertSessionHasNoErrors();
    }

    public function test_dispatcher_can_assign_and_reassign(): void
    {
        Notification::fake();
        $dispatcher = User::factory()->dispatcher()->create();
        $a = User::factory()->technician()->create(['name' => 'Ana']);
        $b = User::factory()->technician()->create(['name' => 'Ben']);
        $ticket = $this->ticket();

        $this->actingAs($dispatcher)->post(route('tickets.assign', $ticket), ['technician_id' => $a->id])->assertSessionHasNoErrors();
        $this->assertSame($a->id, $ticket->fresh()->assigned_tech_id);
        $this->assertSame('dispatcher', $ticket->fresh()->assignment_source);
        Notification::assertSentTo($a, TicketAssigned::class);

        $this->actingAs($dispatcher)->post(route('tickets.assign', $ticket), ['technician_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $ticket->fresh()->assigned_tech_id);
        $this->assertStringContainsString('reassigned from Ana to Ben', $ticket->updates()->reorder('id', 'desc')->value('body'));
    }

    public function test_cannot_assign_to_a_requester(): void
    {
        $this->actingAs(User::factory()->dispatcher()->create())
            ->post(route('tickets.assign', $this->ticket()), ['technician_id' => $this->requester->id])
            ->assertSessionHasErrors('technician_id');
    }

    public function test_technicians_cannot_assign(): void
    {
        $tech = User::factory()->technician()->create();

        $this->actingAs($tech)->post(route('tickets.assign', $this->ticket()), ['technician_id' => $tech->id])->assertForbidden();
    }

    public function test_other_technicians_cannot_change_status_of_an_assigned_ticket(): void
    {
        $owner = User::factory()->technician()->create();
        $ticket = $this->ticket(['assigned_tech_id' => $owner->id, 'status' => 'acknowledged']);

        $this->actingAs(User::factory()->technician()->create())
            ->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Waiting for parts'])->assertForbidden();

        $this->actingAs($owner)->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Waiting for parts'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::OnHold, $ticket->refresh()->status);
    }

    public function test_jobs_page_shows_pool_and_my_tickets(): void
    {
        $tech = User::factory()->technician()->create();
        $mine = $this->ticket(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged']);
        $open = $this->ticket(['subject' => 'Printer', 'priority' => 'critical']);
        $this->ticket(['assigned_tech_id' => User::factory()->technician()->create()->id, 'status' => 'acknowledged']);

        $this->actingAs($tech)->get(route('tech.jobs'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('tech/Jobs')
                ->has('pool', 1)
                ->where('pool.0.ticket_no', $open->ticket_no)
                ->has('mine', 1)
                ->where('mine.0.ticket_no', $mine->ticket_no));
    }

    public function test_pool_is_filtered_by_technician_skills(): void
    {
        $network = Category::create(['name' => 'Network', 'default_priority' => 'high']);
        $tech = User::factory()->technician()->create();
        $tech->skills()->attach($network);
        $this->ticket(); // hardware
        $net = $this->ticket(['category_id' => $network->id]);

        $this->actingAs($tech)->get(route('tech.jobs'))
            ->assertInertia(fn (Assert $page) => $page->has('pool', 1)->where('pool.0.ticket_no', $net->ticket_no));
    }

    public function test_requesters_cannot_open_jobs_page(): void
    {
        $this->actingAs($this->requester)->get(route('tech.jobs'))->assertForbidden();
    }
}
