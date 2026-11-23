<?php

namespace Tests\Feature;

use App\Enums\PersonnelRequestStatus;
use App\Models\PersonnelRequest;
use App\Models\User;
use App\Notifications\PersonnelAssigned;
use App\Notifications\PersonnelRequestDecided;
use App\Notifications\PersonnelRequestSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonnelRequestTest extends TestCase
{
    use RefreshDatabase;

    private string $eventTypeId;

    private User $requester;

    private User $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->eventTypeId = $this->eventType();
        Notification::fake();
        Storage::fake('local');
        $this->requester = User::factory()->create(['office_code' => '10062']);
        $this->dispatcher = User::factory()->dispatcher()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'office_code' => '10062',
            'title' => 'Data Privacy Seminar',
            'event_type' => $this->eventTypeId,
            'venue' => 'Social Hall',
            'starts_at' => now()->addDays(3)->setTime(8, 0)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(3)->setTime(12, 0)->format('Y-m-d\TH:i'),
            'personnel_count' => 2,
            'roles_needed' => ['sound_system', 'projector'],
            'equipment' => ['projector', 'microphone'],
            'contact_name' => 'Ana',
            'contact_phone' => '09171234567',
        ], $overrides);
    }

    private function submit(array $overrides = []): PersonnelRequest
    {
        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return PersonnelRequest::latest('id')->firstOrFail();
    }

    private function approved(array $overrides = []): PersonnelRequest
    {
        $pr = $this->submit($overrides);
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.approve', $pr))->assertSessionHasNoErrors();

        return $pr->refresh();
    }

    public function test_requester_submits_with_memo_and_dispatchers_are_notified(): void
    {
        $response = $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload([
            'memo' => UploadedFile::fake()->image('memo.jpg'),
        ]));

        $pr = PersonnelRequest::firstOrFail();
        $response->assertRedirect(route('personnel-requests.show', $pr));
        $this->assertMatchesRegularExpression('/^PR-\d{4}-\d{5}$/', $pr->request_no);
        $this->assertSame(PersonnelRequestStatus::Pending, $pr->status);
        $this->assertSame(['projector', 'microphone'], $pr->equipment);
        Storage::disk('local')->assertExists($pr->memo_path);
        Notification::assertSentTo($this->dispatcher, PersonnelRequestSubmitted::class);

        $this->actingAs($this->requester)->get(route('personnel-requests.memo', $pr))->assertOk();
    }

    public function test_office_staff_can_only_request_for_their_own_office(): void
    {
        $this->actingAs($this->requester)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->where('officeLocked', true));

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload(['office_code' => '20019']))
            ->assertSessionHasNoErrors();
        $this->assertSame('10062', PersonnelRequest::latest('id')->first()->office_code);

        $noOffice = User::factory()->create(['office_code' => null]);
        $this->actingAs($noOffice)->post(route('personnel-requests.store'), $this->payload())
            ->assertSessionHasErrors(['office_code' => 'Your account has no office yet. Please ask the IT office to set it.']);
    }

    public function test_it_staff_can_request_for_any_office(): void
    {
        $dispatcher = User::factory()->dispatcher()->create(['office_code' => '10044']);
        $this->actingAs($dispatcher)->get(route('personnel-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->where('officeLocked', false));

        $this->actingAs($dispatcher)->post(route('personnel-requests.store'), $this->payload(['office_code' => '20019']))
            ->assertSessionHasNoErrors();
        $this->assertSame('20019', PersonnelRequest::latest('id')->first()->office_code);
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload([
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors('starts_at');

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload([
            'ends_at' => now()->addDays(3)->setTime(7, 0)->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors('ends_at');

        $this->actingAs($this->requester)->post(route('personnel-requests.store'), $this->payload([
            'equipment' => ['spaceship'],
        ]))->assertSessionHasErrors('equipment.0');

        $this->assertDatabaseCount('personnel_requests', 0);
    }

    public function test_requester_cannot_approve(): void
    {
        $pr = $this->submit();
        $this->actingAs($this->requester)->post(route('personnel-requests.approve', $pr))->assertForbidden();
        $this->assertSame(PersonnelRequestStatus::Pending, $pr->refresh()->status);
    }

    public function test_decline_needs_reason_and_notifies_requester(): void
    {
        $pr = $this->submit();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.decline', $pr))->assertSessionHasErrors('note');
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.decline', $pr), ['note' => 'No staff available'])->assertSessionHasNoErrors();

        $this->assertSame(PersonnelRequestStatus::Declined, $pr->refresh()->status);
        Notification::assertSentTo($this->requester, PersonnelRequestDecided::class);
    }

    public function test_full_flow_approve_assign_complete(): void
    {
        $pr = $this->approved();
        Notification::assertSentTo($this->requester, PersonnelRequestDecided::class);
        $techA = User::factory()->technician()->create();
        $techB = User::factory()->technician()->create();

        $this->actingAs($this->dispatcher)
            ->post(route('personnel-requests.assign', $pr), ['personnel' => [$techA->id, $techB->id]])
            ->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame(PersonnelRequestStatus::Assigned, $pr->status);
        $this->assertCount(2, $pr->personnel);
        Notification::assertSentTo([$techA, $techB], PersonnelAssigned::class);
        Notification::assertSentTo($this->requester, PersonnelAssigned::class);

        // An unrelated technician cannot complete it; an assigned one can.
        $this->actingAs(User::factory()->technician()->create())->post(route('personnel-requests.complete', $pr))->assertForbidden();
        $this->actingAs($techA)->post(route('personnel-requests.complete', $pr), ['note' => 'Went well'])->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame(PersonnelRequestStatus::Completed, $pr->status);
        $this->assertNotNull($pr->completed_at);
        $this->assertSame(['created', 'status', 'assigned', 'status', 'status'], $pr->updates->pluck('type')->all());
    }

    public function test_removing_everyone_returns_to_approved(): void
    {
        $pr = $this->approved();
        $tech = User::factory()->technician()->create();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $pr), ['personnel' => [$tech->id]]);
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $pr), ['personnel' => []])->assertSessionHasNoErrors();

        $this->assertSame(PersonnelRequestStatus::Approved, $pr->refresh()->status);
        $this->assertCount(0, $pr->personnel);
    }

    public function test_only_it_staff_can_be_assigned(): void
    {
        $pr = $this->approved();
        $this->actingAs($this->dispatcher)
            ->post(route('personnel-requests.assign', $pr), ['personnel' => [$this->requester->id]])
            ->assertSessionHasErrors('personnel.0');
    }

    public function test_overlapping_event_shows_conflict_but_assignment_is_allowed(): void
    {
        $tech = User::factory()->technician()->create();
        $first = $this->approved();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $first), ['personnel' => [$tech->id]]);

        // Same morning, overlapping 10:00–14:00.
        $second = $this->approved([
            'title' => 'Budget Forum',
            'starts_at' => now()->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(3)->setTime(14, 0)->format('Y-m-d\TH:i'),
        ]);

        $this->actingAs($this->dispatcher)->get(route('personnel-requests.show', $second))
            ->assertInertia(fn (Assert $page) => $page
                ->component('personnel/Show')
                ->where('request.can.assign', true)
                ->where('request.staff', fn ($staff) => collect($staff)->firstWhere('id', $tech->id)['conflicts'][0]['request_no'] === $first->request_no));

        $this->actingAs($this->dispatcher)->post(route('personnel-requests.assign', $second), ['personnel' => [$tech->id]])->assertSessionHasNoErrors();
        $this->assertSame(PersonnelRequestStatus::Assigned, $second->refresh()->status);
    }

    public function test_requester_can_cancel_before_event_but_not_after_it_starts(): void
    {
        $pr = $this->submit();
        $this->actingAs($this->requester)->post(route('personnel-requests.cancel', $pr), ['note' => 'Postponed'])->assertSessionHasNoErrors();
        $this->assertSame(PersonnelRequestStatus::Cancelled, $pr->refresh()->status);

        $started = $this->approved();
        $started->forceFill(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()])->save();
        $this->actingAs($this->requester)->post(route('personnel-requests.cancel', $started))->assertForbidden();
    }

    public function test_requesters_only_see_their_own_requests(): void
    {
        $pr = $this->submit();
        $other = User::factory()->create(['office_code' => '10062']);

        $this->actingAs($other)->get(route('personnel-requests.show', $pr))->assertForbidden();
        $this->actingAs($other)->get(route('personnel-requests.memo', $pr))->assertForbidden();
        $this->actingAs($other)->get(route('personnel-requests.index', ['tab' => 'all']))
            ->assertInertia(fn (Assert $page) => $page->component('personnel/Index')->has('requests.data', 0));
        $this->actingAs($this->requester)->get(route('personnel-requests.index'))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1));
    }

    public function test_dispatcher_pending_tab_and_badge(): void
    {
        $this->submit();
        $this->actingAs($this->dispatcher)->get(route('personnel-requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'pending')
                ->has('requests.data', 1)
                ->where('personnel_pending_count', 1));
    }

    public function test_calendar_is_for_it_staff_only(): void
    {
        $this->approved();
        $this->actingAs($this->requester)->get(route('personnel-requests.calendar'))->assertForbidden();
        $this->actingAs($this->dispatcher)->get(route('personnel-requests.calendar', ['month' => now()->addDays(3)->format('Y-m')]))
            ->assertInertia(fn (Assert $page) => $page->component('personnel/Calendar')->has('events', 1));
    }

    public function test_comments_are_logged(): void
    {
        $pr = $this->submit();
        $this->actingAs($this->dispatcher)->post(route('personnel-requests.comment', $pr), ['body' => 'How many participants?'])->assertSessionHasNoErrors();
        $this->assertSame('How many participants?', $pr->updates()->where('type', 'comment')->value('body'));
    }
}
