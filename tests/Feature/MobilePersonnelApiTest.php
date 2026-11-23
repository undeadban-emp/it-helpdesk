<?php

namespace Tests\Feature;

use App\Models\PersonnelRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobilePersonnelApiTest extends TestCase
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

    private function submit(array $overrides = []): PersonnelRequest
    {
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.personnel.store'), array_merge([
            'office_code' => '10062',
            'title' => 'Training on eNGAS',
            'event_type' => $this->eventTypeId,
            'venue' => 'ICT Lab',
            'starts_at' => now()->addDays(2)->setTime(9, 0)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(2)->setTime(16, 0)->format('Y-m-d\TH:i'),
            'personnel_count' => 1,
            'equipment' => ['laptop'],
        ], $overrides))->assertCreated();

        return PersonnelRequest::latest('id')->firstOrFail();
    }

    public function test_options_list_form_choices(): void
    {
        Sanctum::actingAs($this->requester);
        $this->getJson(route('api.mobile.personnel.options'))
            ->assertOk()
            ->assertJsonPath('defaults.office_code', '10062')
            ->assertJsonPath('office_locked', true)
            ->assertJsonStructure(['event_types', 'roles', 'equipment', 'offices']);
    }

    public function test_submit_with_memo_returns_request_detail(): void
    {
        Sanctum::actingAs($this->requester);
        $this->post(route('api.mobile.personnel.store'), [
            'office_code' => '10062',
            'title' => 'Seminar',
            'event_type' => $this->eventTypeId,
            'venue' => 'Hall',
            'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(2)->addHours(2)->format('Y-m-d\TH:i'),
            'personnel_count' => 2,
            'memo' => UploadedFile::fake()->image('memo.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('request.status.value', 'pending')
            ->assertJsonPath('request.can.cancel', true)
            ->assertJsonPath('request.can.decide', false)
            ->assertJsonPath('request.staff', []);

        $pr = PersonnelRequest::firstOrFail();
        $this->get(route('api.mobile.personnel.memo', $pr))->assertOk();
    }

    public function test_validation_errors_are_json(): void
    {
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.personnel.store'), ['title' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'venue', 'starts_at'])
            ->assertJsonMissingValidationErrors('office_code'); // filled from the account
    }

    public function test_dispatcher_approves_and_assigns_with_conflict_info(): void
    {
        $tech = User::factory()->technician()->create();
        $first = $this->submit();
        $second = $this->submit(['title' => 'Overlapping meeting']);

        Sanctum::actingAs($this->dispatcher);
        $this->getJson(route('api.mobile.personnel.index'))->assertOk()->assertJsonPath('tab', 'pending')->assertJsonCount(2, 'data');

        $this->postJson(route('api.mobile.personnel.approve', $first))->assertOk()->assertJsonPath('request.status.value', 'approved');
        $this->postJson(route('api.mobile.personnel.assign', $first), ['personnel' => [$tech->id]])
            ->assertOk()
            ->assertJsonPath('request.status.value', 'assigned')
            ->assertJsonPath('request.personnel.0.id', $tech->id);

        $this->postJson(route('api.mobile.personnel.approve', $second))->assertOk();
        $staff = collect($this->getJson(route('api.mobile.personnel.show', $second))->json('request.staff'));
        $this->assertSame($first->request_no, $staff->firstWhere('id', $tech->id)['conflicts'][0]['request_no']);

        Sanctum::actingAs($tech);
        $this->getJson(route('api.mobile.personnel.index'))->assertJsonPath('tab', 'assigned')->assertJsonCount(1, 'data');
        $this->postJson(route('api.mobile.personnel.complete', $first))->assertOk()->assertJsonPath('request.status.value', 'completed');
    }

    public function test_requester_cannot_decide_or_see_others(): void
    {
        $pr = $this->submit();
        Sanctum::actingAs($this->requester);
        $this->postJson(route('api.mobile.personnel.approve', $pr))->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson(route('api.mobile.personnel.show', $pr))->assertForbidden();
    }

    public function test_notifications_carry_request_no(): void
    {
        $pr = $this->submit();
        $this->dispatcher->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'test',
            'data' => ['kind' => 'new', 'title' => 'New personnel request', 'body' => '', 'request_no' => $pr->request_no],
        ]);

        Sanctum::actingAs($this->dispatcher);
        $this->getJson(route('api.mobile.notifications.index'))->assertJsonPath('items.0.request_no', $pr->request_no);
    }
}
