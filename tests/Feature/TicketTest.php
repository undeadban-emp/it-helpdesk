<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Office;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketSubmitted;
use App\Notifications\TicketStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Printer / Scanner', 'default_priority' => 'normal']);
        $this->requester = User::factory()->create(['office_code' => '10062']);
    }

    private function fileTicket(User $user, array $overrides = []): Ticket
    {
        $this->actingAs($user)->post(route('tickets.store'), array_merge([
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'Printer not working',
            'description' => 'Paper jam on the 2F printer.',
            'priority' => 'high',
        ], $overrides))->assertSessionHasNoErrors();

        return Ticket::latest('id')->firstOrFail();
    }

    private function technician(): User
    {
        return User::factory()->technician()->create();
    }

    public function test_requester_can_file_a_ticket_and_dispatchers_are_notified(): void
    {
        Notification::fake();
        Storage::fake('local');
        $dispatcher = User::factory()->dispatcher()->create();

        $response = $this->actingAs($this->requester)->post(route('tickets.store'), [
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'Printer not working',
            'description' => 'Paper jam on the 2F printer.',
            'priority' => 'high',
            'attachments' => [UploadedFile::fake()->image('jam.jpg')],
        ]);

        $ticket = Ticket::firstOrFail();
        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame(sprintf('IT-%s-%05d', now()->year, $ticket->id), $ticket->ticket_no);
        $this->assertSame(TicketStatus::Submitted, $ticket->status);
        $this->assertEqualsWithDelta(4, $ticket->created_at->diffInHours($ticket->due_at), 0.01);
        $this->assertCount(1, $ticket->attachments);
        $this->assertSame('created', $ticket->updates()->first()->type);
        Storage::disk('local')->assertExists($ticket->attachments->first()->path);
        Notification::assertSentTo($dispatcher, NewTicketSubmitted::class);
    }

    public function test_office_must_exist_in_dtr_payroll(): void
    {
        // IT staff choose the office, so it is validated against DTRPayroll.
        $this->actingAs($this->technician())->post(route('tickets.store'), [
            'office_code' => 'XXXXX',
            'category_id' => $this->category->id,
            'subject' => 'x',
            'description' => 'x',
            'priority' => 'normal',
        ])->assertSessionHasErrors('office_code');

        $this->assertSame(0, Ticket::count());
    }

    public function test_office_staff_can_only_file_for_their_own_office(): void
    {
        $this->actingAs($this->requester)->get(route('tickets.create'))
            ->assertInertia(fn (Assert $page) => $page->where('officeLocked', true)->where('defaults.office_code', '10062'));

        // Sending another office (or none) is ignored: the ticket uses the account's office.
        $this->assertSame('10062', $this->fileTicket($this->requester, ['office_code' => '20019'])->office_code);
        $this->assertSame('10062', $this->fileTicket($this->requester, ['office_code' => ''])->office_code);
    }

    public function test_office_staff_without_an_office_are_told_to_contact_it(): void
    {
        $noOffice = User::factory()->create(['office_code' => null]);

        $this->actingAs($noOffice)->post(route('tickets.store'), [
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'x',
            'description' => 'x',
            'priority' => 'normal',
        ])->assertSessionHasErrors(['office_code' => 'Your account has no office yet. Please ask the IT office to set it.']);
    }

    public function test_it_staff_can_file_for_any_office(): void
    {
        $tech = $this->technician();
        $this->actingAs($tech)->get(route('tickets.create'))->assertInertia(fn (Assert $page) => $page->where('officeLocked', false));

        $this->assertSame('20019', $this->fileTicket($tech, ['office_code' => '20019'])->office_code);
    }

    public function test_ticket_page_shows_office_name_from_dtr_payroll(): void
    {
        $ticket = $this->fileTicket($this->requester);

        $this->get(route('tickets.show', $ticket))
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/Show')
                ->where('ticket.office', 'COMMISSION ON AUDIT')
                ->where('can.updateStatus', false));
    }

    public function test_requesters_only_see_their_own_tickets(): void
    {
        $mine = $this->fileTicket($this->requester);
        $theirs = $this->fileTicket(User::factory()->create(['office_code' => '20019']), ['subject' => 'Not yours']);

        $this->actingAs($this->requester)->get(route('tickets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tickets.data', 1)
                ->where('tickets.data.0.ticket_no', $mine->ticket_no));

        $this->get(route('tickets.show', $theirs))->assertForbidden();
    }

    public function test_it_staff_see_every_ticket(): void
    {
        $this->fileTicket($this->requester);
        $this->fileTicket(User::factory()->create(['office_code' => '20019']));

        $this->actingAs($this->technician())->get(route('tickets.index'))
            ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 2));
    }

    /** File a ticket and have a technician accept it (→ Acknowledged). */
    private function acknowledged(): array
    {
        $ticket = $this->fileTicket($this->requester);
        $tech = $this->technician();
        $this->actingAs($tech)->post(route('tickets.accept', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Acknowledged, $ticket->fresh()->status);

        return [$ticket, $tech];
    }

    public function test_technician_must_accept_before_changing_status(): void
    {
        $ticket = $this->fileTicket($this->requester);

        $this->actingAs($this->technician())
            ->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'x'])
            ->assertForbidden();
    }

    public function test_on_hold_requires_a_reason_and_notifies_the_requester(): void
    {
        Notification::fake();
        [$ticket, $tech] = $this->acknowledged();

        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'on_hold'])->assertSessionHasErrors('note');

        $this->actingAs($tech)
            ->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Need to buy a new power supply'])
            ->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::OnHold, $ticket->fresh()->status);
        Notification::assertSentTo($this->requester, TicketStatusChanged::class);
    }

    public function test_requester_reports_item_arrived_and_work_resumes(): void
    {
        [$ticket, $tech] = $this->acknowledged();

        // Not on hold yet → nothing to report.
        $this->actingAs($this->requester)->post(route('tickets.item-arrived', $ticket))->assertForbidden();

        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Waiting for RAM']);
        $this->actingAs($this->requester)->post(route('tickets.item-arrived', $ticket), ['note' => 'Delivered this morning'])->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Acknowledged, $ticket->fresh()->status);
        $this->assertStringContainsString('Delivered this morning', $ticket->updates()->where('type', 'status')->reorder('id', 'desc')->value('body'));
    }

    public function test_technician_can_resume_from_on_hold(): void
    {
        [$ticket, $tech] = $this->acknowledged();
        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Waiting']);

        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'acknowledged'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Acknowledged, $ticket->fresh()->status);

        // Can't "resume" a ticket that isn't on hold.
        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'acknowledged'])->assertSessionHasErrors('status');
    }

    public function test_resolving_requires_issue_and_solution_and_is_final(): void
    {
        [$ticket, $tech] = $this->acknowledged();

        $this->actingAs($tech)
            ->patch(route('tickets.status', $ticket), ['status' => 'resolved'])
            ->assertSessionHasErrors(['findings', 'solution']);

        $this->actingAs($tech)->patch(route('tickets.status', $ticket), [
            'status' => 'resolved',
            'findings' => 'Paper jam in tray 2',
            'solution' => 'Removed the jammed paper and cleaned the roller',
        ])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertSame('Paper jam in tray 2', $ticket->findings);
        $this->assertSame('Removed the jammed paper and cleaned the roller', $ticket->solution);

        // Final: no more status changes or comments.
        $this->actingAs($tech)->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->requester)->post(route('tickets.comment', $ticket), ['body' => 'Thanks'])->assertForbidden();

        $this->actingAs($this->requester)->get(route('tickets.show', $ticket))
            ->assertInertia(fn (Assert $page) => $page
                ->where('ticket.findings', 'Paper jam in tray 2')
                ->where('ticket.solution', 'Removed the jammed paper and cleaned the roller'));
    }

    public function test_requesters_cannot_change_status(): void
    {
        [$ticket] = $this->acknowledged();

        $this->actingAs($this->requester)
            ->patch(route('tickets.status', $ticket), ['status' => 'resolved', 'findings' => 'x', 'solution' => 'y'])
            ->assertForbidden();
    }

    public function test_requester_can_cancel_only_while_submitted(): void
    {
        $ticket = $this->fileTicket($this->requester);
        $this->actingAs($this->requester)->post(route('tickets.cancel', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Cancelled, $ticket->fresh()->status);

        [$second] = $this->acknowledged();
        $this->actingAs($this->requester)->post(route('tickets.cancel', $second))->assertForbidden();
    }

    public function test_comments_are_recorded_on_the_timeline(): void
    {
        $ticket = $this->fileTicket($this->requester);

        $this->actingAs($this->requester)->post(route('tickets.comment', $ticket), ['body' => 'Any update?'])->assertSessionHasNoErrors();

        $this->assertSame('Any update?', $ticket->updates()->where('type', 'comment')->value('body'));
    }

    public function test_attachments_are_only_streamed_to_people_who_can_view_the_ticket(): void
    {
        Storage::fake('local');
        $ticket = $this->fileTicket($this->requester, ['attachments' => [UploadedFile::fake()->image('a.jpg')]]);
        $attachment = $ticket->attachments()->firstOrFail();

        $this->actingAs($this->requester)->get(route('tickets.attachments.show', [$ticket, $attachment]))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('tickets.attachments.show', [$ticket, $attachment]))->assertForbidden();
    }

    public function test_overdue_filter(): void
    {
        $late = $this->fileTicket($this->requester);
        $late->forceFill(['due_at' => now()->subHour()])->save();
        $this->fileTicket($this->requester, ['subject' => 'On time']);

        $this->actingAs($this->requester)->get(route('tickets.index', ['status' => 'overdue']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tickets.data', 1)
                ->where('tickets.data.0.ticket_no', $late->ticket_no));
    }

    /** SQL Server's driver can return INT columns as strings; ownership checks must still work. */
    public function test_requester_can_view_own_ticket_when_ids_come_back_as_strings(): void
    {
        $ticket = $this->fileTicket($this->requester);
        $raw = $ticket->getAttributes();
        $raw['requester_id'] = (string) $raw['requester_id'];
        $ticket->setRawAttributes($raw, true);

        $this->assertSame($this->requester->id, $ticket->requester_id);
        $this->assertTrue($this->requester->can('view', $ticket));
    }

    public function test_dtr_payroll_offices_are_read_only(): void
    {
        $office = Office::findOrFail('10044');
        $office->Description = 'Changed';

        $this->expectException(LogicException::class);
        $office->save();
    }
}
