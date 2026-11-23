<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** In-app (database) notifications for office staff, technicians and admins. */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $office;

    private User $tech;

    private User $admin;

    private Category $printer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->office = User::factory()->create(['office_code' => '10062', 'email' => null]);
        $this->tech = User::factory()->technician()->create(['email' => null]);
        $this->admin = User::factory()->admin()->create(['email' => null]);
        $this->printer = Category::create(['name' => 'Printer']);
    }

    private function file(): Ticket
    {
        $this->actingAs($this->office)->post(route('tickets.store'), [
            'office_code' => '10062',
            'category_id' => $this->printer->id,
            'subject' => 'Printer jam',
            'description' => 'Paper stuck',
            'priority' => 'high',
        ])->assertSessionHasNoErrors();

        return Ticket::latest('id')->firstOrFail();
    }

    private function titles(User $user): array
    {
        return $user->fresh()->notifications()->get()->pluck('data.title')->all();
    }

    public function test_new_ticket_notifies_admin_and_technicians_but_not_the_requester(): void
    {
        $this->file();

        $this->assertSame(['New High ticket'], $this->titles($this->admin));
        $this->assertSame(['New High ticket'], $this->titles($this->tech));
        $this->assertSame([], $this->titles($this->office));
    }

    public function test_technicians_only_get_new_tickets_for_their_skills(): void
    {
        $networkTech = User::factory()->technician()->create();
        $networkTech->skills()->attach(Category::create(['name' => 'Network']));

        $this->file();

        $this->assertSame([], $this->titles($networkTech));
    }

    public function test_office_is_notified_when_tech_accepts(): void
    {
        $ticket = $this->file();

        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket));

        $this->assertSame(['Technician is coming'], $this->titles($this->office));
    }

    public function test_comments_notify_the_other_side(): void
    {
        $ticket = $this->file();
        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket));

        $this->actingAs($this->office)->post(route('tickets.comment', $ticket), ['body' => 'Any update?']);
        $this->assertContains("New comment from {$this->office->name}", $this->titles($this->tech));

        $this->actingAs($this->tech)->post(route('tickets.comment', $ticket), ['body' => 'Coming at 2pm']);
        $this->assertContains("New comment from {$this->tech->name}", $this->titles($this->office));
    }

    public function test_comment_on_unassigned_ticket_goes_to_dispatchers(): void
    {
        $ticket = $this->file();
        $this->admin->notifications()->delete();

        $this->actingAs($this->office)->post(route('tickets.comment', $ticket), ['body' => 'Hello?']);

        $this->assertSame(["New comment from {$this->office->name}"], $this->titles($this->admin));
    }

    public function test_on_hold_and_item_arrived_notify_the_other_side(): void
    {
        $ticket = $this->file();
        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket));

        $this->actingAs($this->tech)->patch(route('tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Buying a new power supply']);
        $this->assertContains('Ticket on hold', $this->titles($this->office));

        $this->actingAs($this->office)->post(route('tickets.item-arrived', $ticket));
        $this->assertContains('Ticket back in progress', $this->titles($this->tech));
    }

    public function test_resolving_notifies_the_office(): void
    {
        $ticket = $this->file();
        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket));
        $this->actingAs($this->tech)->patch(route('tickets.status', $ticket), [
            'status' => 'resolved', 'findings' => 'Paper jam', 'solution' => 'Removed jammed paper',
        ]);

        $this->assertContains('Ticket resolved', $this->titles($this->office));
    }

    public function test_release_notifies_dispatchers(): void
    {
        $ticket = $this->file();
        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket));

        $this->actingAs($this->tech)->post(route('tickets.release', $ticket), ['reason' => 'Need parts']);

        $this->assertContains('Ticket back in the pool', $this->titles($this->admin));
    }

    public function test_feed_open_and_mark_all_read(): void
    {
        $ticket = $this->file();

        $feed = $this->actingAs($this->tech)->getJson(route('notifications.feed'))->assertOk()->json();
        $this->assertSame(1, $feed['unread']);
        $this->assertSame($ticket->ticket_no, $feed['items'][0]['ticket_no']);

        $this->actingAs($this->tech)->get(route('notifications.open', $feed['items'][0]['id']))
            ->assertRedirect(route('tickets.show', $ticket, false));
        $this->assertSame(0, $this->tech->fresh()->unreadNotifications()->count());

        $this->file();
        $this->actingAs($this->tech)->postJson(route('notifications.read-all'))->assertJson(['unread' => 0]);
        $this->assertSame(0, $this->tech->fresh()->unreadNotifications()->count());
    }

    public function test_feed_version_changes_when_tickets_change_so_pages_refresh(): void
    {
        $version = fn (User $u) => $this->actingAs($u)->getJson(route('notifications.feed'))->json('version');

        $techBefore = $version($this->tech);
        $officeBefore = $version($this->office);

        $ticket = $this->file();                       // new ticket → tech/admin tables refresh
        $this->assertNotSame($techBefore, $techAfterNew = $version($this->tech));
        $officeAfterNew = $version($this->office);

        $this->travel(2)->seconds();
        $this->actingAs($this->tech)->post(route('tickets.accept', $ticket)); // accept → office ticket page refreshes
        $this->assertNotSame($officeAfterNew, $version($this->office));
        $this->assertNotSame($techAfterNew, $version($this->tech));
        $this->assertNotSame($officeBefore, $officeAfterNew);
    }

    public function test_office_version_ignores_other_offices_tickets(): void
    {
        $before = $this->actingAs($this->office)->getJson(route('notifications.feed'))->json('version');

        $other = User::factory()->create(['office_code' => '20019']);
        $this->actingAs($other)->post(route('tickets.store'), [
            'office_code' => '20019', 'category_id' => $this->printer->id,
            'subject' => 'x', 'description' => 'x', 'priority' => 'low',
        ]);

        $this->assertSame($before, $this->actingAs($this->office)->getJson(route('notifications.feed'))->json('version'));
    }

    public function test_users_cannot_open_someone_elses_notification(): void
    {
        $this->file();
        $id = $this->tech->notifications()->value('id');

        $this->actingAs($this->office)->get(route('notifications.open', $id))->assertNotFound();
    }

    public function test_email_is_sent_only_to_people_with_an_address(): void
    {
        $withEmail = User::factory()->admin()->create(['email' => 'boss@example.com']);
        $ticket = $this->file();

        $ws = \App\Notifications\Channels\SafeBroadcastChannel::class;
        $this->assertSame(['database', 'mail', $ws], (new \App\Notifications\NewTicketSubmitted($ticket))->via($withEmail));
        $this->assertSame(['database', $ws], (new \App\Notifications\NewTicketSubmitted($ticket))->via($this->admin));
    }

    public function test_realtime_message_carries_the_bell_data_and_is_sent_immediately(): void
    {
        $ticket = $this->file();
        $n = new \App\Notifications\NewTicketSubmitted($ticket);
        $n->id = 'abc-123';

        $msg = $n->toBroadcast($this->admin);

        $this->assertSame('abc-123', $msg->data['id']);
        $this->assertSame($ticket->ticket_no, $msg->data['ticket_no']);
        $this->assertArrayHasKey('title', $msg->data);
        $this->assertSame('sync', $msg->connection); // no queue worker needed
    }

    public function test_a_reverb_outage_never_breaks_filing_a_ticket(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ]]);
        \Illuminate\Support\Facades\Notification::swap(app(\Illuminate\Notifications\ChannelManager::class));

        $ticket = $this->file(); // dispatchers are notified; the WebSocket call fails quietly

        $this->assertNotNull($ticket->id);
        $this->assertGreaterThan(0, \Illuminate\Support\Facades\DB::table('notifications')->count());
    }
}
