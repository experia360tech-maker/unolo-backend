<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('company-password', fn (Request $request) => Limit::perMinute(5)->by('company-password:'.$request->user()->id));
        RateLimiter::for('platform-password', fn (Request $request) => Limit::perMinute(5)->by('platform-password:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('super-admin-login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('company-registration', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        Gate::define('view-inventory', fn (User $user) => in_array($user->role, ['admin', 'manager'], true));
        Gate::define('manage-directory', fn (User $user) => $user->role === 'admin');
    }
}
