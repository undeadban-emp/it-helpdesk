<?php

use App\Enums\Role;
use App\Models\LocationPing;
use App\Models\User;
use App\Models\AccomplishmentUser;
use App\Models\PersonnelRequest;
use App\Models\Ticket;
use App\Services\AccomplishmentPublisher;
use App\Services\CategorySync;
use Illuminate\Support\Facades\Schedule;
use App\Support\OfficeDirectory;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('helpdesk:make-admin {username}', function (string $username) {
    $user = User::where('username', strtolower($username))->first();
    if (! $user) {
        $this->error("No user with username {$username}. Register the account first.");

        return 1;
    }

    $user->role = Role::Admin;
    $user->save();
    $this->info("{$user->name} is now an Administrator.");

    return 0;
})->purpose('Promote a registered user to Administrator');

Artisan::command('helpdesk:refresh-offices', function (OfficeDirectory $offices) {
    $offices->flush();
    $this->info(count($offices->all()).' offices reloaded from DTRPayroll.');
})->purpose('Clear the cached DTRPayroll office list');

Artisan::command('helpdesk:prune-locations', function () {
    $days = config('helpdesk.tracking.keep_pings_days');
    $deleted = LocationPing::where('recorded_at', '<', now()->subDays($days))->delete();
    $this->info("Deleted {$deleted} trip location points older than {$days} days.");
})->purpose('Delete old trip location history (Data Privacy Act)');

// Requires the Laravel scheduler (Windows Task Scheduler running `php artisan schedule:run` every minute).
Schedule::command('helpdesk:prune-locations')->dailyAt('01:00');

Artisan::command('helpdesk:sync-categories', function (CategorySync $sync) {
    $r = $sync->sync();
    $this->info("Accomplishment: {$r['online']} online categories. Created {$r['created']}, updated {$r['updated']}, hidden {$r['hidden']}.");
    if ($r['online'] === 0) {
        $this->warn('No Accomplishment category has is_online = 1, so the helpdesk keeps its own categories.');
    }
})->purpose('Copy ticket categories (is_online = 1) from the Accomplishment database');

Schedule::command('helpdesk:sync-categories')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('helpdesk:push-accomplishments', function (AccomplishmentPublisher $publisher) {
    $tickets = Ticket::query()
        ->where('status', 'resolved')
        ->whereNull('accomplishment_id')
        ->where('resolved_at', '>=', $publisher->since())
        ->orderBy('resolved_at')
        ->get();

    $done = $tickets->filter(fn (Ticket $t) => $publisher->publish($t) !== null)->count();
    $waiting = $tickets->count() - $done;
    $this->info("Recorded {$done} resolved ticket(s) in Accomplishment.".($waiting ? " {$waiting} still waiting (see the ticket page for the reason)." : ''));

    // Completed personnel requests with assigned people not yet recorded.
    $requests = PersonnelRequest::query()
        ->where('status', 'completed')
        ->where('completed_at', '>=', $publisher->since())
        ->whereHas('personnel', fn ($q) => $q->whereNull('personnel_request_assignments.accomplishment_id'))
        ->get();
    $rows = $requests->sum(fn (PersonnelRequest $r) => $publisher->publishRequest($r));
    $this->info("Recorded {$rows} personnel assignment(s) from {$requests->count()} completed request(s).");
})->purpose('Record resolved tickets and completed personnel requests in the Accomplishment database (retries failed/unlinked ones)');

Schedule::command('helpdesk:push-accomplishments')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('helpdesk:link-accomplishment-users {--dry-run : Only show what would be linked}', function () {
    $norm = fn (?string $v) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $v)));
    $accounts = AccomplishmentUser::query()->safe()->get();
    $taken = User::whereNotNull('accomplishment_user_id')->pluck('accomplishment_user_id')->map(fn ($id) => (int) $id)->all();

    $linked = $skipped = 0;
    foreach (User::staff()->whereNull('accomplishment_user_id')->orderBy('name')->get() as $user) {
        $free = $accounts->reject(fn ($a) => in_array($a->id, $taken, true));
        // 1) exact username, 2) first + last name equal to the helpdesk name (ignoring the middle part)
        $matches = $free->filter(fn ($a) => $norm($a->username) === $norm($user->username));
        if ($matches->isEmpty()) {
            $parts = explode(' ', $norm($user->name));
            $first = $parts[0] ?? '';
            $last = end($parts) ?: '';
            $matches = $free->filter(fn ($a) => $norm($a->firstname) === $first && $norm($a->lastname) === $last);
        }

        if ($matches->count() !== 1) {
            $this->line(sprintf('  skip  %-28s %s', $user->name, $matches->isEmpty() ? 'no match' : 'more than one match'));
            $skipped++;

            continue;
        }

        $account = $matches->first();
        $this->line(sprintf('  link  %-28s → #%d %s', $user->name, $account->id, $account->fullName()));
        if (! $this->option('dry-run')) {
            $user->update(['accomplishment_user_id' => $account->id]);
        }
        $taken[] = $account->id;
        $linked++;
    }

    $this->info(($this->option('dry-run') ? 'Would link' : 'Linked')." {$linked} account(s); {$skipped} need linking in Admin → Users.");
})->purpose('Link IT staff to their Accomplishment accounts by username or name');
