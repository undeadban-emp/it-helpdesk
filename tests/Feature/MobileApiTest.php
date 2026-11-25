<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->category = Category::create(['name' => 'Printer / Scanner', 'default_priority' => 'normal']);
        $this->requester = User::factory()->create(['office_code' => '10062', 'username' => 'office1', 'password' => 'secret123']);
    }

    private function fileTicket(): Ticket
    {
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.tickets.store'), [
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'Printer not working',
            'description' => 'Paper jam on the 2F printer.',
            'priority' => 'high',
        ])->assertCreated();

        return Ticket::latest('id')->firstOrFail();
    }

    public function test_login_returns_token_and_role_flags(): void
    {
        $response = $this->postJson(route('api.mobile.login'), ['username' => 'OFFICE1', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.username', 'office1')
            ->assertJsonPath('user.is_staff', false);

        $token = $response->json('token');
        $this->withToken($token)->getJson(route('api.mobile.me'))->assertOk()->assertJsonPath('user.id', $this->requester->id);
    }

    public function test_login_rejects_bad_password(): void
    {
        $this->postJson(route('api.mobile.login'), ['username' => 'office1', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('username');
    }

    public function test_api_requires_token(): void
    {
        $this->getJson(route('api.mobile.tickets.index'))->assertUnauthorized();
    }

    public function test_logout_revokes_token(): void
    {
        $token = $this->postJson(route('api.mobile.login'), ['username' => 'office1', 'password' => 'secret123'])->json('token');
        $this->withToken($token)->postJson(route('api.mobile.logout'))->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_requester_files_ticket_with_photo_and_sees_only_own_tickets(): void
    {
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.tickets.store'), [
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'No internet',
            'description' => 'Cable unplugged?',
            'priority' => 'normal',
            'attachments' => [UploadedFile::fake()->image('cable.jpg')],
        ])->assertCreated()
            ->assertJsonPath('ticket.status.value', 'submitted')
            ->assertJsonPath('ticket.can.cancel', true)
            ->assertJsonCount(1, 'ticket.attachments');

        $other = User::factory()->create(['office_code' => '10062']);
        Ticket::create([
            'office_code' => '10062', 'category_id' => $this->category->id, 'subject' => 'Not mine',
            'description' => 'x', 'priority' => 'low', 'status' => TicketStatus::Submitted, 'requester_id' => $other->id,
        ]);

        $this->getJson(route('api.mobile.tickets.index', ['status' => 'all']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'No internet');
    }

    public function test_requester_cannot_view_someone_elses_ticket(): void
    {
        $ticket = $this->fileTicket();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson(route('api.mobile.tickets.show', $ticket))->assertForbidden();
    }

    public function test_technician_full_flow(): void
    {
        $ticket = $this->fileTicket();
        $tech = User::factory()->technician()->create();
        Sanctum::actingAs($tech);

        $this->getJson(route('api.mobile.tech.jobs'))->assertOk()->assertJsonCount(1, 'pool')->assertJsonCount(0, 'mine');

        $this->postJson(route('api.mobile.tickets.accept', $ticket))
            ->assertOk()
            ->assertJsonPath('ticket.status.value', 'acknowledged')
            ->assertJsonPath('ticket.can.update_status', true);

        // Waiting for parts: on hold needs a reason.
        $this->postJson(route('api.mobile.tickets.status', $ticket), ['status' => 'on_hold'])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(route('api.mobile.tickets.status', $ticket), ['status' => 'on_hold', 'note' => 'Buying a new toner'])
            ->assertOk()
            ->assertJsonPath('ticket.status.value', 'on_hold');

        // Office reports the item arrived.
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.tickets.show', $ticket))->assertJsonPath('ticket.can.item_arrived', true);
        $this->postJson(route('api.mobile.tickets.item-arrived', $ticket), ['note' => 'Toner delivered'])
            ->assertOk()
            ->assertJsonPath('ticket.status.value', 'acknowledged');

        // Resolve with issue + solution (final).
        Sanctum::actingAs($tech);
        $this->postJson(route('api.mobile.tickets.status', $ticket), ['status' => 'resolved'])
            ->assertStatus(422)->assertJsonValidationErrors(['findings', 'solution']);
        $this->postJson(route('api.mobile.tickets.status', $ticket), [
            'status' => 'resolved', 'findings' => 'Empty toner', 'solution' => 'Replaced the toner cartridge',
        ])
            ->assertOk()
            ->assertJsonPath('ticket.status.value', 'resolved')
            ->assertJsonPath('ticket.findings', 'Empty toner')
            ->assertJsonPath('ticket.solution', 'Replaced the toner cartridge')
            ->assertJsonPath('ticket.can.comment', false);
    }

    public function test_second_technician_cannot_accept_taken_ticket(): void
    {
        $ticket = $this->fileTicket();
        Sanctum::actingAs(User::factory()->technician()->create());
        $this->postJson(route('api.mobile.tickets.accept', $ticket))->assertOk();

        Sanctum::actingAs(User::factory()->technician()->create());
        $this->postJson(route('api.mobile.tickets.accept', $ticket))->assertStatus(422)->assertJsonValidationErrors('accept');
    }

    public function test_admins_and_dispatchers_cannot_accept_or_open_my_jobs_in_the_app(): void
    {
        $ticket = $this->fileTicket();
        foreach ([User::factory()->admin()->create(), User::factory()->dispatcher()->create()] as $boss) {
            Sanctum::actingAs($boss);
            $this->getJson(route('api.mobile.tickets.show', $ticket))->assertOk()->assertJsonPath('ticket.can.accept', false);
            $this->postJson(route('api.mobile.tickets.accept', $ticket))->assertForbidden();
            $this->getJson(route('api.mobile.tech.jobs'))->assertForbidden();
        }
    }

    public function test_home_shows_role_based_stats_and_lists(): void
    {
        $ticket = $this->fileTicket();

        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.home'))->assertOk()
            ->assertJsonPath('stats.0.key', 'open')->assertJsonPath('stats.0.value', 1)
            ->assertJsonPath('list_title', 'My recent tickets')
            ->assertJsonPath('tickets.0.ticket_no', $ticket->ticket_no)
            ->assertJsonPath('pool_count', null);

        $tech = User::factory()->technician()->create();
        Sanctum::actingAs($tech);
        $this->getJson(route('api.mobile.home'))->assertOk()
            ->assertJsonPath('stats.1.key', 'pool')->assertJsonPath('stats.1.value', 1)
            ->assertJsonPath('list_title', 'My active jobs')
            ->assertJsonCount(0, 'tickets');

        Sanctum::actingAs(User::factory()->dispatcher()->create());
        $this->getJson(route('api.mobile.home'))->assertOk()
            ->assertJsonPath('stats.0.key', 'pool')
            ->assertJsonPath('list_title', 'Needs a technician')
            ->assertJsonPath('tickets.0.ticket_no', $ticket->ticket_no)
            ->assertJsonStructure(['upcoming']);
    }

    public function test_technician_home_card_filters_show_only_their_own_tickets(): void
    {
        $tech = User::factory()->technician()->create();
        $other = User::factory()->technician()->create();
        $mine = $this->fileTicket();
        $theirs = $this->fileTicket();
        $doneToday = $this->fileTicket();
        $mine->forceFill(['assigned_tech_id' => $tech->id, 'status' => 'acknowledged'])->save();
        $theirs->forceFill(['assigned_tech_id' => $other->id, 'status' => 'acknowledged'])->save();
        $doneToday->forceFill(['assigned_tech_id' => $tech->id, 'status' => 'resolved', 'resolved_at' => now()])->save();

        Sanctum::actingAs($tech);
        $this->getJson(route('api.mobile.tickets.index', ['status' => 'mine']))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ticket_no', $mine->ticket_no);
        $this->getJson(route('api.mobile.tickets.index', ['status' => 'resolved_today']))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ticket_no', $doneToday->ticket_no);
        $this->getJson(route('api.mobile.tickets.index', ['status' => 'on_hold']))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_realtime_settings_and_private_channel_auth(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'app-key', 'secret' => 'app-secret', 'app_id' => '1',
            'options' => ['host' => 'ws.example.test', 'port' => 443, 'scheme' => 'https', 'useTLS' => true],
        ]]);
        app(\Illuminate\Broadcasting\BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php'); // register channel rules on the reverb driver

        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.me'))->assertOk()
            ->assertJsonPath('realtime.key', 'app-key')
            ->assertJsonPath('realtime.host', 'ws.example.test')
            ->assertJsonPath('realtime.port', 443)
            ->assertJsonPath('realtime.scheme', 'https');

        // Own channel: signed; someone else's: refused.
        $this->postJson(route('api.mobile.broadcasting.auth'), ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.'.$this->requester->id])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->postJson(route('api.mobile.broadcasting.auth'), ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.999999'])
            ->assertForbidden();
    }

    public function test_realtime_is_null_when_broadcasting_is_off(): void
    {
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.me'))->assertOk()->assertJsonPath('realtime', null);
    }

    public function test_requester_cannot_use_technician_endpoints(): void
    {
        $ticket = $this->fileTicket();
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.tech.jobs'))->assertForbidden();
        $this->postJson(route('api.mobile.tickets.accept', $ticket))->assertForbidden();
    }

    public function test_comments_and_notifications(): void
    {
        $ticket = $this->fileTicket();
        $tech = User::factory()->technician()->create();
        Sanctum::actingAs($tech);
        $this->postJson(route('api.mobile.tickets.accept', $ticket))->assertOk();
        $this->postJson(route('api.mobile.tickets.comment', $ticket), ['body' => 'On my way after lunch'])
            ->assertOk()
            ->assertJsonPath('ticket.timeline.2.body', 'On my way after lunch');

        // Notifications are faked in setUp, so store two bell items directly.
        foreach (['Ticket accepted', 'New comment'] as $title) {
            $this->requester->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => 'test',
                'data' => ['kind' => 'status', 'title' => $title, 'body' => '', 'ticket_no' => $ticket->ticket_no],
            ]);
        }

        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.notifications.index'))->assertOk()->assertJsonPath('unread', 2);
        $this->postJson(route('api.mobile.notifications.read-all'))->assertOk()->assertJsonPath('unread', 0);
    }

    public function test_meta_lists_form_options(): void
    {
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.meta'))
            ->assertOk()
            ->assertJsonPath('defaults.office_code', '10062')
            ->assertJsonPath('office_locked', true)
            ->assertJsonCount(1, 'categories')
            ->assertJsonCount(4, 'priorities');
    }
}
