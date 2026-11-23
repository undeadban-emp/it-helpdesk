<?php

namespace Tests\Feature;

use App\Models\AccomplishmentRecord;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AccomplishmentPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Resolved tickets → Accomplishment.dbo.accomplishments, and linking users to Accomplishment accounts. */
class AccomplishmentPublishTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $tech;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['helpdesk.accomplishment.since' => now()->subDay()->toDateString()]);

        $this->requester = User::factory()->create(['name' => 'Ana Reyes', 'office_code' => '10062']);
        $this->tech = User::factory()->technician()->create(['name' => 'Ben Santos', 'username' => 'bsantos']);
        $this->accomplishmentCategory(30027, 'Networking');
        app(\App\Services\CategorySync::class)->sync();
        $this->category = Category::where('accomplishment_id', 30027)->firstOrFail();
    }

    private function acceptedTicket(array $overrides = []): Ticket
    {
        $t = Ticket::create(array_merge([
            'requester_id' => $this->requester->id,
            'office_code' => '10062',
            'category_id' => $this->category->id,
            'subject' => 'No internet in 2F',
            'description' => 'x',
            'priority' => 'normal',
            'status' => 'submitted',
            'due_at' => now()->addDay(),
        ], $overrides));
        $this->actingAs($this->tech)->post(route('tickets.accept', $t))->assertSessionHasNoErrors();

        return $t->fresh();
    }

    private function resolve(Ticket $t, string $findings = 'Loose cable', string $solution = 'Re-crimped the cable')
    {
        return $this->actingAs($this->tech)->patch(route('tickets.status', $t), [
            'status' => 'resolved', 'findings' => $findings, 'solution' => $solution,
        ]);
    }

    private function link(User $user, ?int $accountId = null): int
    {
        $accountId ??= $this->accomplishmentUser('Ben', 'Santos', 'ben');
        $user->forceFill(['accomplishment_user_id' => $accountId])->save();

        return $accountId;
    }

    public function test_resolving_records_the_ticket_in_accomplishment_with_the_right_fields(): void
    {
        $accountId = $this->link($this->tech);
        $ticket = $this->acceptedTicket();

        $this->resolve($ticket)->assertSessionHasNoErrors();

        $row = AccomplishmentRecord::sole();
        $this->assertSame($accountId, $row->user_id);
        $this->assertSame($ticket->ticket_no, $row->control_no);
        $this->assertSame('COA', $row->office);
        $this->assertSame('Loose cable', $row->problem);
        $this->assertSame('Re-crimped the cable', $row->solution);
        $this->assertSame('Ana Reyes', $row->requested_by);
        $this->assertSame('', $row->approved_by);
        $this->assertSame(30027, $row->category);
        $this->assertNotNull($row->date_acted);

        $ticket->refresh();
        $this->assertSame($row->id, $ticket->accomplishment_id);
        $this->assertNull($ticket->accomplishment_error);

        $log = AuditLog::where('auditable_type', AccomplishmentRecord::class)->sole();
        $this->assertSame('created', $log->action);
        $this->assertSame($this->tech->id, $log->user_id);
        $this->assertSame($ticket->ticket_no, $log->label);

        // Staff see it on the ticket page.
        $this->actingAs($this->tech)->get(route('tickets.show', $ticket))
            ->assertInertia(fn (Assert $p) => $p->where('accomplishment.id', $row->id));
        $this->actingAs($this->requester)->get(route('tickets.show', $ticket))
            ->assertInertia(fn (Assert $p) => $p->where('accomplishment', null));
    }

    public function test_mobile_resolve_records_too(): void
    {
        $this->link($this->tech);
        $ticket = $this->acceptedTicket();

        Sanctum::actingAs($this->tech);
        $this->postJson(route('api.mobile.tickets.status', $ticket), ['status' => 'resolved', 'findings' => 'Bad RAM', 'solution' => 'Replaced RAM'])->assertOk();

        $this->assertSame('Bad RAM', AccomplishmentRecord::sole()->problem);
    }

    public function test_unlinked_technician_waits_and_is_recorded_after_linking(): void
    {
        $ticket = $this->acceptedTicket();
        $this->resolve($ticket)->assertSessionHasNoErrors();

        $this->assertSame(0, AccomplishmentRecord::count());
        $this->assertSame(AccomplishmentPublisher::NOT_LINKED, $ticket->fresh()->accomplishment_error);

        $this->link($this->tech);
        $this->artisan('helpdesk:push-accomplishments')->assertSuccessful();

        $this->assertSame(1, AccomplishmentRecord::count());
        $this->assertNull($ticket->fresh()->accomplishment_error);

        // Running again does not duplicate.
        $this->artisan('helpdesk:push-accomplishments')->assertSuccessful();
        $this->assertSame(1, AccomplishmentRecord::count());
    }

    public function test_existing_row_with_same_control_no_is_reused_not_duplicated(): void
    {
        $accountId = $this->link($this->tech);
        $ticket = $this->acceptedTicket();
        $existingId = DB::connection('accomplishment')->table('accomplishments')->insertGetId([
            'user_id' => $accountId, 'control_no' => $ticket->ticket_no, 'office' => 'COA', 'request_date' => now(),
            'date_acted' => now(), 'date_completed' => now(), 'problem' => 'x', 'solution' => 'x', 'requested_by' => 'x', 'approved_by' => '',
        ]);

        $this->resolve($ticket);

        $this->assertSame(1, AccomplishmentRecord::count());
        $this->assertSame($existingId, $ticket->fresh()->accomplishment_id);
    }

    public function test_tickets_resolved_before_go_live_and_cancelled_tickets_are_skipped(): void
    {
        $this->link($this->tech);
        config(['helpdesk.accomplishment.since' => now()->addDay()->toDateString()]);
        $this->resolve($this->acceptedTicket());

        $cancelled = Ticket::create([
            'requester_id' => $this->requester->id, 'office_code' => '10062', 'category_id' => $this->category->id,
            'subject' => 'x', 'description' => 'x', 'priority' => 'normal', 'status' => 'cancelled', 'due_at' => now(),
        ]);
        $this->assertNull(app(AccomplishmentPublisher::class)->publish($cancelled));

        $this->artisan('helpdesk:push-accomplishments')->assertSuccessful();
        $this->assertSame(0, AccomplishmentRecord::count());
    }

    public function test_unreachable_accomplishment_still_resolves_the_ticket(): void
    {
        $this->link($this->tech);
        $ticket = $this->acceptedTicket();
        DB::connection('accomplishment')->getSchemaBuilder()->drop('accomplishments'); // simulate failure

        $this->resolve($ticket)->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status->value);
        $this->assertNull($ticket->accomplishment_id);
        $this->assertStringContainsString('retried automatically', $ticket->accomplishment_error);
    }

    public function test_long_text_is_cut_to_255_and_unlinked_category_uses_others(): void
    {
        $this->link($this->tech);
        $local = Category::create(['name' => 'Local only', 'default_priority' => 'normal']);
        $ticket = $this->acceptedTicket(['category_id' => $local->id]);

        $this->resolve($ticket, str_repeat('a', 400), str_repeat('b', 400));

        $row = AccomplishmentRecord::sole();
        $this->assertSame(255, mb_strlen($row->problem));
        $this->assertSame(255, mb_strlen($row->solution));
        $this->assertSame(16, $row->category);
    }

    public function test_link_command_matches_by_username_then_name_and_skips_ambiguous(): void
    {
        $this->accomplishmentUser('Benjamin', 'Cruz', 'bsantos'); // username match for Ben Santos
        $carla = User::factory()->technician()->create(['name' => 'Carla M. Diaz', 'username' => 'carla']);
        $this->accomplishmentUser('Carla', 'Diaz', 'cdiaz'); // name match
        $dan = User::factory()->dispatcher()->create(['name' => 'Dan Lim', 'username' => 'dan']);
        $this->accomplishmentUser('Dan', 'Lim', 'dlim1');
        $this->accomplishmentUser('Dan', 'Lim', 'dlim2'); // ambiguous

        $this->artisan('helpdesk:link-accomplishment-users', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($this->tech->fresh()->accomplishment_user_id);

        $this->artisan('helpdesk:link-accomplishment-users')->assertSuccessful();
        $this->assertNotNull($this->tech->fresh()->accomplishment_user_id);
        $this->assertNotNull($carla->fresh()->accomplishment_user_id);
        $this->assertNull($dan->fresh()->accomplishment_user_id);
        $this->assertNull($this->requester->fresh()->accomplishment_user_id); // office staff never linked
    }

    public function test_admin_links_an_account_in_the_user_form_and_it_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $accountId = $this->accomplishmentUser('Ben', 'Santos', 'bsantos');
        $other = $this->accomplishmentUser('Eve', 'Tan', 'etan');
        User::factory()->technician()->create()->forceFill(['accomplishment_user_id' => $other])->save();

        $this->actingAs($admin)->get(route('admin.users.edit', $this->tech))
            ->assertInertia(fn (Assert $p) => $p->where('accomplishmentSuggested', $accountId)->has('accomplishmentUsers', 1));

        $payload = fn (int $id) => [
            'name' => $this->tech->name, 'username' => $this->tech->username, 'role' => 'technician',
            'max_active_tickets' => 3, 'accomplishment_user_id' => $id,
        ];
        $this->actingAs($admin)->put(route('admin.users.update', $this->tech), $payload($other))
            ->assertSessionHasErrors(['accomplishment_user_id' => 'That Accomplishment account is already linked to another helpdesk user.']);
        $this->actingAs($admin)->put(route('admin.users.update', $this->tech), $payload(99999))
            ->assertSessionHasErrors(['accomplishment_user_id' => 'Choose an account from the list.']);

        $this->actingAs($admin)->put(route('admin.users.update', $this->tech), $payload($accountId))->assertSessionHasNoErrors();
        $this->assertSame($accountId, (int) $this->tech->fresh()->accomplishment_user_id);

        $log = AuditLog::where('auditable_type', User::class)->where('auditable_id', (string) $this->tech->id)->latest('id')->first();
        $this->assertSame($accountId, (int) $log->new_values['accomplishment_user_id']);
        $this->assertArrayNotHasKey('password', $log->new_values);

        $this->actingAs($this->tech)->get(route('admin.users.edit', $this->tech))->assertForbidden();
    }
}
