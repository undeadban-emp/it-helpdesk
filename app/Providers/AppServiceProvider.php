<?php

namespace App\Providers;

use App\Contracts\OtpSender;
use App\Models\User;
use App\Services\Otp\PreviewOtpSender;
use App\Support\OfficeDirectory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OfficeDirectory::class);

        // Sign-up OTP delivery. Only "preview" exists for now; add an SMS sender here later.
        $this->app->bind(OtpSender::class, fn () => match (config('helpdesk.otp.driver')) {
            default => new PreviewOtpSender,
        });
    }

    public function boot(): void
    {
        Gate::define('manage-users', fn (User $user) => $user->isAdmin());
        Gate::define('staff', fn (User $user) => $user->isStaff());
        Gate::define('dispatch', fn (User $user) => $user->canDispatch());
        Gate::define('technician', fn (User $user) => $user->isTechnician());
    }
}
