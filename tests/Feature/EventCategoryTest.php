<?php

namespace Tests\Feature;

use App\Models\AccomplishmentRecord;
use App\Models\Category;
use App\Models\PersonnelRequest;
use App\Models\User;
use App\Services\CategorySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Personnel request "Type of event" from Accomplishment (is_online = 2) and recording completed requests. */
class EventCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['helpdesk.accomplishment.since' => now()->subDay()->toDateString()]);
        $this->requester = User::factory()->create(['name' => 'Ana Reyes', 'office_code' => '10062']);
        $this->dispatcher = User::factory()->dispatcher()->create(['name' => 'Dina Cruz']);
    }

    private function sync(): void
    {
        app(CategorySync::class)->sync();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'office_code' => '10062',
            'title' => 'Budget Forum',
            'venue' => 'Capitol Hall',
            'starts_at' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(3)->setTime(12, 0)->format('Y-m-d\TH:i'),
            'personnel_count' => 2,
            'roles_needed' => ['sound_system'],
        ], $overrides);
    }

    public function test_without_is_online_2_categories_there_are_no_event_types(): void
    {
        $this->sync();
        $this->actingAs($this->requester)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $p) => $p->where('options.event_types', []));

        // The old built-in types are never accepted again (they only keep old requests' category).
        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => 'seminar']))
            ->assertSessionHasErrors(['event_type' => 'Choose the type of event.']);
        $builtIn = Category::forEvents()->where('code', 'seminar')->firstOrFail();
        $this->assertFalse($builtIn->is_active);
        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => (string) $builtIn->id]))
            ->assertSessionHasErrors('event_type');
    }

    public function test_type_of_event_comes_only_from_is_online_2_and_is_saved_as_that_category(): void
    {
        $id = $this->eventType('Seminar Support', 2);
        $this->actingAs($this->requester)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $p) => $p->has('options.event_types', 1)->where('options.event_types.0.value', $id)
                ->where('options.event_types.0.label', 'Seminar Support'));

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => $id]))->assertSessionHasNoErrors();
        $r = PersonnelRequest::sole();
        $this->assertSame((int) $id, $r->category_id);
        $this->assertSame('Seminar Support', $r->category->name);
        $this->assertSame(2, $r->category->accomplishment_id);
    }

    public function test_an_accomplishment_category_named_like_a_built_in_type_reuses_it_and_shows(): void
    {
        $builtIn = Category::forEvents()->where('code', 'seminar')->firstOrFail(); // hidden "Seminar"
        $this->accomplishmentCategory(40077, 'Seminar', 2);
        $this->accomplishmentCategory(40078, 'Meeting', 1); // same name as a built-in event type, but for tickets

        $this->sync();

        $builtIn->refresh();
        $this->assertSame(40077, $builtIn->accomplishment_id);
        $this->assertTrue($builtIn->is_active);
        $this->assertSame(['Seminar'], Category::active()->forEvents()->pluck('name')->all());
        // The ticket "Meeting" gets its own row with a number, the built-in event "Meeting" stays hidden.
        $this->assertSame(['Meeting (2)'], Category::active()->forTickets()->where('accomplishment_id', 40078)->pluck('name')->all());

        $this->actingAs($this->requester)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $p) => $p->where('options.event_types', [['value' => (string) $builtIn->id, 'label' => 'Seminar']]));
    }

    public function test_event_categories_replace_the_list_and_never_show_in_new_ticket(): void
    {
        $this->accomplishmentCategory(1, 'Networking', 1);
        $this->accomplishmentCategory(2, 'Seminar Support', 2);
        $this->sync();
        $event = Category::where('accomplishment_id', 2)->firstOrFail();
        $this->assertSame('event', $event->kind);

        // Personnel request form: only event categories.
        $this->actingAs($this->requester)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $p) => $p->has('options.event_types', 1)
                ->where('options.event_types.0.value', (string) $event->id)
                ->where('options.event_types.0.label', 'Seminar Support'));

        // New Ticket and app meta: only ticket categories.
        $this->actingAs($this->requester)->get(route('tickets.create'))
            ->assertInertia(fn (Assert $p) => $p->has('categories', 1)->where('categories.0.name', 'Networking'));
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.meta'))->assertJsonCount(1, 'categories')->assertJsonPath('categories.0.name', 'Networking');
        $this->getJson(route('api.mobile.personnel.options'))->assertJsonPath('event_types.0.label', 'Seminar Support');

        // An event category can't be used for a ticket.
        $this->actingAs($this->requester)->post(route('tickets.store'), [
            'category_id' => $event->id, 'subject' => 'x', 'description' => 'x', 'priority' => 'normal',
        ])->assertSessionHasErrors('category_id');
    }

    public function test_requests_store_the_event_category_and_reject_old_keys_or_ticket_categories(): void
    {
        $this->accomplishmentCategory(1, 'Networking', 1);
        $this->accomplishmentCategory(2, 'Seminar Support', 2);
        $this->sync();
        $event = Category::where('accomplishment_id', 2)->firstOrFail();
        $ticketCat = Category::where('accomplishment_id', 1)->firstOrFail();

        foreach (['seminar', (string) $ticketCat->id, '999'] as $bad) {
            $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => $bad]))
                ->assertSessionHasErrors(['event_type' => 'Choose the type of event.']);
        }

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => (string) $event->id]))
            ->assertSessionHasNoErrors();
        $r = PersonnelRequest::sole();
        $this->assertSame($event->id, $r->category_id);
        $this->assertNull($r->event_type);

        $this->actingAs($this->requester)->get(route('personnel-requests.show', $r))
            ->assertInertia(fn (Assert $p) => $p->where('request.event_type.label', 'Seminar Support'));

        // App: same.
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.personnel.store'), $this->payload(['event_type' => (string) $event->id]))->assertCreated()
            ->assertJsonPath('request.event_type.label', 'Seminar Support');
    }

    public function test_completing_a_request_records_one_accomplishment_per_linked_person(): void
    {
        $this->accomplishmentCategory(40080, 'Seminar Support', 2);
        $this->sync();
        $event = Category::where('accomplishment_id', 40080)->firstOrFail();

        $linked = User::factory()->technician()->create(['name' => 'Ben Santos']);
        $linkedAccount = $this->accomplishmentUser('Ben', 'Santos', 'ben');
        $linked->forceFill(['accomplishment_user_id' => $linkedAccount])->save();
        $unlinked = User::factory()->technician()->create(['name' => 'Cara Diaz']);

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => (string) $event->id, 'starts_at' => now()->addHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addHours(3)->format('Y-m-d\TH:i')]));
        $r = PersonnelRequest::sole();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.approve', $r))->assertSessionHasNoErrors();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $r), ['personnel' => [$linked->id, $unlinked->id]])->assertSessionHasNoErrors();
        $this->actingAs($linked)->post(route('personnel-requests.complete', $r))->assertSessionHasNoErrors();

        $row = AccomplishmentRecord::sole();
        $this->assertSame($linkedAccount, $row->user_id);
        $this->assertSame($r->request_no, $row->control_no);
        $this->assertSame('COA', $row->office);
        $this->assertSame('Seminar Support: Budget Forum', $row->problem);
        $this->assertStringStartsWith('Provided IT assistance at Capitol Hall', $row->solution);
        $this->assertSame('Ana Reyes', $row->requested_by);
        $this->assertSame('Dina Cruz', $row->approved_by);
        $this->assertSame(40080, $row->category);

        $pivots = DB::table('personnel_request_assignments')->where('personnel_request_id', $r->id)->get()->keyBy('user_id');
        $this->assertSame($row->id, (int) $pivots[$linked->id]->accomplishment_id);
        $this->assertNull($pivots[$unlinked->id]->accomplishment_id);
        $this->assertNotNull($pivots[$unlinked->id]->accomplishment_error);

        // Staff see per-person status on the request page.
        $this->actingAs($this->dispatcher)->get(route('personnel-requests.show', $r))
            ->assertInertia(fn (Assert $p) => $p->where('request.personnel', fn ($people) => collect($people)->contains(fn ($p) => $p['accomplishment']['id'] === $row->id)));

        // After linking, the retry adds the second person; running again doesn't duplicate.
        $unlinked->forceFill(['accomplishment_user_id' => $this->accomplishmentUser('Cara', 'Diaz', 'cara')])->save();
        $this->artisan('helpdesk:push-accomplishments')->assertSuccessful();
        $this->artisan('helpdesk:push-accomplishments')->assertSuccessful();
        $this->assertSame(2, AccomplishmentRecord::count());
    }

    public function test_cancelled_requests_are_not_recorded_and_an_unreachable_server_does_not_block_completing(): void
    {
        $tech = User::factory()->technician()->create();
        $tech->forceFill(['accomplishment_user_id' => $this->accomplishmentUser('Ben', 'Santos', 'ben')])->save();

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['event_type' => $this->eventType(), 'starts_at' => now()->addHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addHours(3)->format('Y-m-d\TH:i')]));
        $r = PersonnelRequest::sole();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.approve', $r));
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $r), ['personnel' => [$tech->id]]);

        DB::connection('accomplishment')->getSchemaBuilder()->drop('accomplishments');
        $this->actingAs($tech)->post(route('personnel-requests.complete', $r))->assertSessionHasNoErrors();
        $this->assertSame('completed', $r->fresh()->status->value);
        $this->assertStringContainsString('retried', DB::table('personnel_request_assignments')->value('accomplishment_error'));

        $other = PersonnelRequest::create([...$r->only(['requester_id', 'office_code', 'title', 'venue', 'starts_at', 'ends_at', 'personnel_count']), 'event_type' => 'seminar', 'status' => 'cancelled']);
        $this->assertSame(0, app(\App\Services\AccomplishmentPublisher::class)->publishRequest($other));
    }
}
