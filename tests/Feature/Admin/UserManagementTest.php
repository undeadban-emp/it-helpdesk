<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Juan Dela Cruz',
            'username' => 'jdelacruz',
            'email' => '',
            'phone' => '09171234567',
            'role' => 'technician',
            'office_code' => '10044',
            'max_active_tickets' => 4,
            'skills' => [],
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    public function test_admin_can_open_user_pages(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.users.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.users.edit', User::factory()->create()))->assertOk();
    }

    public function test_admin_can_create_a_technician_with_skills(): void
    {
        $cat = Category::create(['name' => 'Network']);

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['username' => 'JDelaCruz', 'skills' => [$cat->id]]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::where('username', 'jdelacruz')->firstOrFail();
        $this->assertSame(Role::Technician, $user->role);
        $this->assertSame(4, $user->max_active_tickets);
        $this->assertNull($user->email);
        $this->assertSame([$cat->id], $user->skills()->pluck('categories.id')->all());
        $this->assertTrue(Auth::validate(['username' => 'jdelacruz', 'password' => 'secret123']));
    }

    public function test_office_staff_require_an_office(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['role' => 'requester', 'office_code' => '']))
            ->assertSessionHasErrors('office_code');
    }

    public function test_usernames_must_be_unique(): void
    {
        User::factory()->create(['username' => 'jdelacruz']);

        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->payload())->assertSessionHasErrors('username');
    }

    public function test_admin_can_edit_details_and_keep_password_when_blank(): void
    {
        $user = User::factory()->create(['username' => 'old']);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), $this->payload(['username' => 'new', 'role' => 'dispatcher', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('new', $user->username);
        $this->assertSame(Role::Dispatcher, $user->role);
        $this->assertTrue(Auth::validate(['username' => 'new', 'password' => 'password'])); // factory password unchanged
    }

    public function test_admin_can_reset_a_password(): void
    {
        $user = User::factory()->create(['username' => 'forgetful']);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), $this->payload(['username' => 'forgetful', 'role' => 'requester', 'password' => 'newpass99', 'password_confirmation' => 'newpass99']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Auth::validate(['username' => 'forgetful', 'password' => 'newpass99']));
    }

    public function test_cannot_demote_a_technician_with_open_tickets(): void
    {
        $tech = User::factory()->technician()->create();
        $ticket = Ticket::create([
            'requester_id' => User::factory()->create()->id, 'office_code' => '10044',
            'category_id' => Category::create(['name' => 'HW'])->id, 'subject' => 's', 'description' => 'd',
            'priority' => 'normal', 'status' => 'acknowledged',
        ]);
        $ticket->forceFill(['assigned_tech_id' => $tech->id])->save();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $tech), $this->payload(['username' => $tech->username, 'role' => 'requester']))
            ->assertSessionHasErrors('role');
    }

    public function test_admin_cannot_remove_own_admin_role_or_delete_self(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), $this->payload(['username' => $this->admin->username, 'role' => 'requester', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('role');

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->admin))->assertSessionHasErrors('delete');
        $this->assertSame(Role::Admin, $this->admin->fresh()->role);
    }

    public function test_admin_can_delete_a_user_without_history(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user))->assertSessionHasNoErrors();

        $this->assertNull($user->fresh());
    }

    public function test_users_with_ticket_history_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        Ticket::create([
            'requester_id' => $user->id, 'office_code' => '10044',
            'category_id' => Category::create(['name' => 'HW'])->id, 'subject' => 's', 'description' => 'd',
            'priority' => 'normal', 'status' => 'resolved',
        ]);

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user))->assertSessionHasErrors('delete');
        $this->assertNotNull($user->fresh());
    }

    public function test_non_admins_cannot_manage_users(): void
    {
        foreach ([Role::Requester, Role::Technician, Role::Dispatcher] as $role) {
            $actor = User::factory()->role($role)->create();
            $this->actingAs($actor)->get(route('admin.users.index'))->assertForbidden();
            $this->actingAs($actor)->post(route('admin.users.store'), $this->payload())->assertForbidden();
            $this->actingAs($actor)->delete(route('admin.users.destroy', $this->admin))->assertForbidden();
        }
    }
}
