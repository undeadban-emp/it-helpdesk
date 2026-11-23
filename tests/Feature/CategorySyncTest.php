<?php

namespace Tests\Feature;

use App\Models\AccomplishmentCategory;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CategorySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ticket categories come from Accomplishment (ITU-SERVER), categories.is_online = 1. */
class CategorySyncTest extends TestCase
{
    use RefreshDatabase;

    private Category $hardware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hardware = Category::create(['name' => 'Hardware / Computer', 'default_priority' => 'normal']);
    }

    private function sync(): array
    {
        return app(CategorySync::class)->sync();
    }

    public function test_nothing_online_keeps_the_helpdesk_categories(): void
    {
        $this->accomplishmentCategory(1, 'Hardware Repair and Maintenance', null);

        $this->assertSame(0, $this->sync()['online']);
        $this->assertSame(['Hardware / Computer'], Category::active()->forTickets()->pluck('name')->all());
    }

    public function test_online_categories_replace_the_helpdesk_list(): void
    {
        $this->accomplishmentCategory(1, 'Hardware Repair and Maintenance');
        $this->accomplishmentCategory(30027, 'Networking');
        $this->accomplishmentCategory(16, 'Others', null); // not online

        $r = $this->sync();

        $this->assertSame(['online' => 2, 'created' => 2, 'updated' => 0, 'hidden' => 1], $r);
        $this->assertSame(['Hardware Repair and Maintenance', 'Networking'], Category::active()->forTickets()->pluck('name')->all());
        $this->assertSame(30027, Category::where('name', 'Networking')->value('accomplishment_id'));
        $this->assertFalse($this->hardware->fresh()->is_active);
    }

    public function test_renames_and_unmarking_follow_accomplishment_and_old_tickets_keep_their_category(): void
    {
        $this->accomplishmentCategory(1, 'Hardware Repair');
        $this->accomplishmentCategory(2, 'Networking');
        $this->sync();
        $net = Category::where('accomplishment_id', 2)->first();
        $ticket = Ticket::create([
            'requester_id' => User::factory()->create(['office_code' => '10062'])->id,
            'office_code' => '10062', 'category_id' => $net->id, 'subject' => 'x', 'description' => 'x',
            'priority' => 'normal', 'status' => 'submitted', 'due_at' => now()->addDay(),
        ]);

        \DB::connection('accomplishment')->table('categories')->where('id', 1)->update(['description' => 'Hardware Repair and Maintenance']);
        \DB::connection('accomplishment')->table('categories')->where('id', 2)->update(['is_online' => 0]);
        $this->sync();

        $this->assertSame(['Hardware Repair and Maintenance'], Category::active()->forTickets()->pluck('name')->all());
        $this->assertFalse($net->fresh()->is_active);
        $this->assertSame('Networking', $ticket->fresh()->category->name);

        // Nothing online any more: the helpdesk's own list comes back.
        \DB::connection('accomplishment')->table('categories')->update(['is_online' => null]);
        $this->sync();
        $this->assertSame(['Hardware / Computer'], Category::active()->forTickets()->pluck('name')->all());
    }

    public function test_duplicate_names_get_a_number_and_same_name_reuses_the_helpdesk_category(): void
    {
        $this->accomplishmentCategory(20022, 'Office Transaction Track Record');
        $this->accomplishmentCategory(40052, 'Office Transaction Track Record');
        $this->accomplishmentCategory(9, 'Hardware / Computer');

        $this->sync();

        $this->assertSame(
            ['Hardware / Computer', 'Office Transaction Track Record', 'Office Transaction Track Record (2)'],
            Category::active()->forTickets()->pluck('name')->all(),
        );
        $this->assertSame(9, $this->hardware->fresh()->accomplishment_id);
        $this->assertTrue($this->hardware->fresh()->is_active);
    }

    public function test_new_ticket_page_and_app_meta_show_the_online_categories(): void
    {
        $this->accomplishmentCategory(1, 'Hardware Repair and Maintenance');
        $requester = User::factory()->create(['office_code' => '10062']);

        $this->actingAs($requester)->get(route('tickets.create'))
            ->assertInertia(fn (Assert $page) => $page->has('categories', 1)->where('categories.0.name', 'Hardware Repair and Maintenance'));

        Cache::flush();
        Sanctum::actingAs($requester);
        $this->getJson(route('api.mobile.meta'))->assertOk()->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.name', 'Hardware Repair and Maintenance');
    }

    public function test_an_unreachable_accomplishment_server_does_not_break_new_ticket(): void
    {
        config(['database.connections.accomplishment.database' => '/no/such/file.sqlite']);
        \DB::purge('accomplishment');

        $this->actingAs(User::factory()->create(['office_code' => '10062']))->get(route('tickets.create'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('categories.0.name', 'Hardware / Computer'));
    }

    public function test_technicians_with_skills_only_on_hidden_categories_still_see_and_get_new_tickets(): void
    {
        Notification::fake();
        $tech = User::factory()->technician()->create();
        $tech->skills()->attach($this->hardware->id);
        $this->accomplishmentCategory(1, 'Hardware Repair and Maintenance');
        $this->sync();
        $new = Category::where('accomplishment_id', 1)->first();

        $this->actingAs(User::factory()->create(['office_code' => '10062']))->post(route('tickets.store'), [
            'category_id' => $new->id, 'subject' => 'PC', 'description' => 'x', 'priority' => 'normal',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($tech, \App\Notifications\NewTicketSubmitted::class);
        $this->actingAs($tech)->get(route('tech.jobs'))->assertInertia(fn (Assert $page) => $page->has('pool', 1));
    }

    public function test_accomplishment_categories_are_never_deleted(): void
    {
        $this->accomplishmentCategory(1, 'Networking');
        $this->expectException(\LogicException::class);
        AccomplishmentCategory::first()->delete();
    }
}
