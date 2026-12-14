<?php

namespace App\Providers;

use App\Actions\DeletePasskeyUnlessLast;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Actions\DeletePasskey;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DeletePasskey::class, DeletePasskeyUnlessLast::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => (bool) $user->is_admin);

        // One passkey sign-in spends about three requests, so allow several cancelled prompts.
        RateLimiter::for('passkeys', fn (Request $request): Limit => Limit::perMinute(20)->by('passkeys|'.$request->ip()));

        RateLimiter::for('invites', fn (Request $request): Limit => Limit::perMinute(10)->by('invites|'.$request->ip()));

        RateLimiter::for('relay-setup', fn (Request $request): Limit => Limit::perMinute(10)->by('relay-setup|'.$request->ip()));
    }
}
