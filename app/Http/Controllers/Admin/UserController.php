<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AccomplishmentUser;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketUpdate;
use App\Models\User;
use App\Support\OfficeDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Admin-only user management (create, edit, reset password, delete). */
class UserController extends Controller
{
    public function index(Request $request, OfficeDirectory $offices): Response
    {
        $q = $request->string('q')->trim()->value();
        $role = Role::tryFrom($request->string('role')->value());

        $users = User::query()
            ->when($q, fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('username', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")))
            ->when($role, fn ($query) => $query->where('role', $role->value))
            ->withCount(['assignedTickets as open_tickets_count' => fn ($q) => $q->open()])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => ['value' => $u->role->value, 'label' => $u->role->label()],
                'office' => $offices->name($u->office_code),
                'open_tickets' => $u->open_tickets_count,
                'accomplishment_linked' => $u->accomplishment_user_id !== null,
            ]);

        return Inertia::render('admin/Users', [
            'users' => $users,
            'roles' => Role::options(),
            'filters' => ['q' => $q, 'role' => $role?->value ?? ''],
        ]);
    }

    public function create(OfficeDirectory $offices): Response
    {
        return Inertia::render('admin/UserForm', $this->formProps($offices, null));
    }

    public function store(Request $request, OfficeDirectory $offices): RedirectResponse
    {
        $data = $this->validated($request, $offices, null);

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $this->fill($user, $data);
            $user->email_verified_at = now();
            $user->save();
            $user->skills()->sync($user->isStaff() ? $data['skills'] ?? [] : []);

            return $user;
        });

        return to_route('admin.users.index')->with('success', "Account @{$user->username} created.");
    }

    public function edit(User $user, OfficeDirectory $offices): Response
    {
        return Inertia::render('admin/UserForm', $this->formProps($offices, $user));
    }

    public function update(Request $request, User $user, OfficeDirectory $offices): RedirectResponse
    {
        $data = $this->validated($request, $offices, $user);
        $newRole = Role::from($data['role']);

        if ($user->is($request->user()) && $newRole !== Role::Admin) {
            return back()->withErrors(['role' => 'You cannot remove your own admin role.']);
        }
        if (! $newRole->isStaff() && $user->isStaff() && $user->activeTicketCount() > 0) {
            return back()->withErrors(['role' => "{$user->name} still has open tickets. Reassign or release them first."]);
        }

        DB::transaction(function () use ($user, $data) {
            $this->fill($user, $data);
            $user->save();
            $user->skills()->sync($user->isStaff() ? $data['skills'] ?? [] : []);
        });

        $msg = "{$user->name} updated.".(! empty($data['password']) ? ' New password set.' : '');

        return to_route('admin.users.index')->with('success', $msg);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['delete' => 'You cannot delete your own account.']);
        }

        // Keep the ticket history intact: accounts that took part in tickets can't be deleted.
        $hasHistory = Ticket::where('requester_id', $user->id)->orWhere('assigned_tech_id', $user->id)->exists()
            || TicketUpdate::where('user_id', $user->id)->exists()
            || $user->trips()->exists();

        if ($hasHistory) {
            return back()->withErrors(['delete' => "{$user->name} has ticket history and can't be deleted. Change their password or role instead."]);
        }

        $name = $user->name;
        $user->skills()->detach();
        $user->delete();

        return back()->with('success', "{$name} deleted.");
    }

    // ------------------------------------------------------------------------

    private function formProps(OfficeDirectory $offices, ?User $user): array
    {
        return [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role->value,
                'office_code' => $user->office_code,
                'max_active_tickets' => $user->max_active_tickets,
                'skills' => $user->skills()->pluck('categories.id'),
                'accomplishment_user_id' => $user->accomplishment_user_id,
                'is_self' => $user->is(request()->user()),
            ] : null,
            'roles' => Role::options(),
            'offices' => $offices->all(),
            'categories' => Category::active()->forTickets()->get(['id', 'name']),
            ...$this->accomplishmentAccounts($user),
        ];
    }

    /**
     * Accomplishment accounts for the "Accomplishment account" dropdown, plus a suggested match
     * (same username, or same first + last name). Empty if ITU-SERVER can't be reached.
     */
    private function accomplishmentAccounts(?User $user): array
    {
        try {
            $options = AccomplishmentUser::options();
        } catch (Throwable) {
            return ['accomplishmentUsers' => [], 'accomplishmentSuggested' => null, 'accomplishmentOffline' => true];
        }

        $taken = User::whereNotNull('accomplishment_user_id')->when($user, fn ($q) => $q->whereKeyNot($user->id))
            ->pluck('accomplishment_user_id')->map(fn ($id) => (int) $id)->all();
        $options = array_values(array_filter($options, fn ($o) => ! in_array($o['value'], $taken, true)));

        $suggested = null;
        if ($user && ! $user->accomplishment_user_id) {
            $norm = fn (string $v) => mb_strtolower(trim($v));
            $match = collect($options)->first(fn ($o) => $norm($o['username']) === $norm($user->username))
                ?? collect($options)->first(function ($o) use ($user, $norm) {
                    $parts = explode(' ', $norm($user->name));

                    return str_starts_with($norm($o['label']), $parts[0] ?? '') && str_contains($norm($o['label']), end($parts) ?: '');
                });
            $suggested = $match['value'] ?? null;
        }

        return ['accomplishmentUsers' => $options, 'accomplishmentSuggested' => $suggested, 'accomplishmentOffline' => false];
    }

    private function validated(Request $request, OfficeDirectory $offices, ?User $user): array
    {
        $request->merge([
            'username' => strtolower(trim((string) $request->input('username'))),
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
            'office_code' => $request->filled('office_code') ? $request->input('office_code') : null,
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::enum(Role::class)],
            // Office staff must belong to an office; IT staff may leave it empty.
            'office_code' => [Rule::requiredIf($request->input('role') === Role::Requester->value), 'nullable', Rule::in($offices->codes())],
            'max_active_tickets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'skills' => ['nullable', 'array'],
            'skills.*' => ['integer', Rule::exists('categories', 'id')->where('kind', 'ticket')],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            // Accomplishment account (ITU-SERVER). One helpdesk account per Accomplishment user.
            'accomplishment_user_id' => [
                'nullable', 'integer',
                Rule::unique('users', 'accomplishment_user_id')->ignore($user?->id),
                function (string $attr, mixed $value, \Closure $fail) use ($user) {
                    if ($value === null || (int) $value === (int) $user?->accomplishment_user_id) {
                        return;
                    }
                    try {
                        if (! AccomplishmentUser::query()->whereKey($value)->exists()) {
                            $fail('Choose an account from the list.');
                        }
                    } catch (Throwable) {
                        $fail('The Accomplishment database can\'t be reached right now. Try again later.');
                    }
                },
            ],
        ], [
            'accomplishment_user_id.unique' => 'That Accomplishment account is already linked to another helpdesk user.',
            'username.regex' => 'Use only lowercase letters, numbers, dot, dash or underscore (no spaces).',
            'username.unique' => 'That username is already taken.',
            'office_code.required' => 'Office staff must have an office.',
            'office_code.in' => 'Choose an office from the list.',
        ]);
    }

    private function fill(User $user, array $data): void
    {
        $user->fill([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'office_code' => $data['office_code'],
        ]);
        $user->role = Role::from($data['role']);
        // Only IT staff do work that is recorded in Accomplishment.
        $user->accomplishment_user_id = $user->role->isStaff() && ! empty($data['accomplishment_user_id']) ? (int) $data['accomplishment_user_id'] : null;
        $user->max_active_tickets = $data['max_active_tickets'] ?? $user->max_active_tickets ?? 3;
        if (! empty($data['password'])) {
            $user->password = $data['password']; // hashed by the model cast
        }
    }
}
