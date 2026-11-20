<?php

use App\Enums\Role;
use App\Models\LocationPing;
use App\Models\User;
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
