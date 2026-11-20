<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackjobTest extends TestCase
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
        Storage::fake('local');
        $this->category = Category::create(['name' => 'Computer', 'default_priority' => 'normal']);
        $this->requester = User::factory()->create(['office_code' => '10062']);
        $this->tech = User::factory()->technician()->create();
        $this->dispatcher = User::factory()->dispatcher()->create();
    }

    /** A ticket repaired by $this->tech and resolved $daysAgo days ago. */
    private function resolvedTicket(int $daysAgo = 1): Ticket
    {
        $ticket = Ticket::create([
            'requester_id' => $this->requester->id,
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'PC won\'t boot',
            'description' => 'Black screen',
            'asset_tag' => 'PC-0042',
            'priority' => 'high',
            'status' => TicketStatus::Resolved,
            'due_at' => now()->subDays($daysAgo + 1),
        ]);
        $ticket->forceFill([
            'assigned_tech_id' => $this->tech->id,
            'resolved_at' => now()->subDays($daysAgo),
        ])->save();

        return $ticket->refresh();
    }

    public function test_requester_files_backjob_as_new_linked_ticket_in_pool(): void
    {
        $original = $this->resolvedTicket();

        $response = $this->actingAs($this->requester)->post(route('tickets.backjob', $original), [
            'reason' => 'It turned off again.',
            'attachments' => [UploadedFile::fake()->image('again.jpg')],
        ]);

        $backjob = Ticket::where('backjob_of_id', $original->id)->firstOrFail();
        $response->assertRedirect(route('tickets.show', $backjob));

        $this->assertSame(TicketStatus::Submitted, $backjob->status);
        $this->assertNull($backjob->assigned_tech_id); // open pool
        $this->assertTrue($backjob->isInPool());
        $this->assertSame('PC-0042', $backjob->asset_tag);
        $this->assertSame('high', $backjob->priority->value);
        $this->assertStringStartsWith('Backjob: ', $backjob->subject);
        $this->assertCount(1, $backjob->attachments);

        // Original stays resolved and records the backjob in its history.
        $original->refresh();
        $this->assertSame(TicketStatus::Resolved, $original->status);
        $this->assertSame('backjob', $original->updates()->latest('id')->value('type'));

        // Dispatchers and the technician who did the original repair are told.
        Notification::assertSentTo([$this->dispatcher, $this->tech], NewTicketSubmitted::class);
        Notification::assertNotSentTo($this->requester, NewTicketSubmitted::class);
    }

    public function test_reason_is_required(): void
    {
        $this->actingAs($this->requester)->post(route('tickets.backjob', $this->resolvedTicket()), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_not_allowed_after_the_backjob_window(): void
    {
        $old = $this->resolvedTicket(daysAgo: config('helpdesk.backjob_days') + 1);
        $this->actingAs($this->requester)->post(route('tickets.backjob', $old), ['reason' => 'Broken'])->assertForbidden();
    }

    public function test_only_for_resolved_tickets_and_only_by_requester_or_dispatcher(): void
    {
        $ticket = $this->resolvedTicket();

        $this->actingAs(User::factory()->create())->post(route('tickets.backjob', $ticket), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->tech)->post(route('tickets.backjob', $ticket), ['reason' => 'x'])->assertForbidden();

        $ticket->forceFill(['status' => TicketStatus::OnHold, 'resolved_at' => null])->save();
        $this->actingAs($this->requester)->post(route('tickets.backjob', $ticket), ['reason' => 'x'])->assertForbidden();
    }

    public function test_dispatcher_can_file_backjob_for_the_office(): void
    {
        $original = $this->resolvedTicket();
        $this->actingAs($this->dispatcher)->post(route('tickets.backjob', $original), ['reason' => 'Office called: broken again'])->assertSessionHasNoErrors();

        $backjob = Ticket::where('backjob_of_id', $original->id)->firstOrFail();
        $this->assertSame($this->requester->id, $backjob->requester_id); // still the office's ticket
    }

    public function test_only_one_open_backjob_at_a_time(): void
    {
        $original = $this->resolvedTicket();
        $this->actingAs($this->requester)->post(route('tickets.backjob', $original), ['reason' => 'Again'])->assertSessionHasNoErrors();
        $this->actingAs($this->requester)->post(route('tickets.backjob', $original), ['reason' => 'Again!'])->assertForbidden();
    }

    public function test_ticket_pages_show_the_links(): void
    {
        $original = $this->resolvedTicket();

        $this->actingAs($this->requester)->get(route('tickets.show', $original))
            ->assertInertia(fn (Assert $page) => $page->where('can.backjob', true)->whereNot('ticket.backjob_until', null));

        $this->actingAs($this->requester)->post(route('tickets.backjob', $original), ['reason' => 'Again']);
        $backjob = Ticket::where('backjob_of_id', $original->id)->firstOrFail();

        $this->actingAs($this->requester)->get(route('tickets.show', $backjob))
            ->assertInertia(fn (Assert $page) => $page
                ->where('ticket.is_backjob', true)
                ->where('ticket.backjob_of.ticket_no', $original->ticket_no)
                ->where('ticket.backjob_of.technician', $this->tech->name));

        $this->actingAs($this->requester)->get(route('tickets.show', $original))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.backjob', false)
                ->where('ticket.backjobs.0.ticket_no', $backjob->ticket_no));

        $this->actingAs($this->dispatcher)->get(route('tickets.index', ['status' => 'backjob']))
            ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.is_backjob', true));
    }

    public function test_reports_count_backjobs_against_the_original_technician(): void
    {
        $original = $this->resolvedTicket();
        $this->actingAs($this->requester)->post(route('tickets.backjob', $original), ['reason' => 'Again']);

        $this->actingAs($this->dispatcher)->get(route('reports.index', ['from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.backjobs', 1)
                ->where('report.technicians', fn ($rows) => collect($rows)->firstWhere('id', $this->tech->id)['backjobs'] === 1));

        // The technician sees their own backjob count in "My Report".
        $this->actingAs($this->tech)->get(route('reports.index', ['from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('report.summary.backjobs', 1));
    }

    public function test_mobile_api_backjob(): void
    {
        $original = $this->resolvedTicket();
        Sanctum::actingAs($this->requester);

        $this->getJson(route('api.mobile.tickets.show', $original))->assertJsonPath('ticket.can.backjob', true);

        $this->postJson(route('api.mobile.tickets.backjob', $original), ['reason' => 'Broken again'])
            ->assertCreated()
            ->assertJsonPath('ticket.is_backjob', true)
            ->assertJsonPath('ticket.backjob_of.ticket_no', $original->ticket_no);

        $this->getJson(route('api.mobile.tickets.index', ['status' => 'backjob']))->assertJsonCount(1, 'data');
    }
}
